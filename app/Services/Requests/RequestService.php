<?php

namespace App\Services\Requests;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\RosterStatus;
use App\Enums\ShiftGroup;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Location;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\StaffingRule;
use App\Models\StaffRequest;
use App\Models\User;
use App\Services\Roster\RosterEditor;
use App\Services\Roster\ShiftLeads;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Approving / rejecting staff requests and the warnings shown to the admin.
 *
 * Approval writes locked cells into the roster (creating draft rosters for months that do not exist yet):
 *  - vacation:  U on Mon–Fri (not holidays), F on Sat/Sun; plus (config, both on by default):
 *               a weekend directly before / after the vacation is F (nobody works it),
 *               and the last working day before that free block is an early shift (Früh)
 *  - wish_off:  F
 *  - wish_work: the requested shift code
 *  - swap:      exchanges both people's shifts on that day
 */
class RequestService
{
    public function __construct(private RosterEditor $editor) {}

    public function approve(StaffRequest $request, User $admin, ?string $comment): void
    {
        DB::transaction(function () use ($request, $admin, $comment) {
            $employee = $request->employee;
            $this->editor->because('request_'.$request->type->value, array_filter(['comment' => $comment]));

            if ($request->type === RequestType::Swap) {
                $date = $request->start_date;
                $this->editor->swap($this->rosterFor($date), $date, $employee, $request->swapWith, $admin, lock: true);
            } else {
                $holidays = $this->holidays($request->start_date, $request->end_date);
                $codes = ShiftCode::whereIn('code', ['U', 'F'])->pluck('id', 'code');

                foreach ($this->dates($request) as $date) {
                    $codeId = match ($request->type) {
                        RequestType::Vacation => $date->isWeekday() && ! isset($holidays[$date->toDateString()]) ? $codes['U'] : $codes['F'],
                        RequestType::WishOff => $codes['F'],
                        RequestType::WishWork => $request->shift_code_id,
                    };

                    $this->editor->updateCell($this->rosterFor($date), $employee, $date, [
                        'shift_code_id' => $codeId,
                        'location_id' => null,
                        'extra_hours' => 0,
                        'locked' => true,
                    ], $admin);
                }

                if ($request->type === RequestType::Vacation) {
                    $this->surroundVacation($request, $employee, $admin, $codes['F']);
                }
            }

            $this->editor->because(null);
            // touched days keep exactly one Schichtleitung per shift
            $period = CarbonPeriod::create($request->start_date->copy()->subDays(3), $request->end_date->copy()->addDays(3));
            foreach ($period as $day) {
                $day = CarbonImmutable::instance($day);
                if ($roster = Roster::where(['year' => $day->year, 'month' => $day->month])->first()) {
                    app(ShiftLeads::class)->assign($roster, $day);
                }
            }
            $this->decide($request, $admin, RequestStatus::Approved, $comment);
        });
    }

    public function reject(StaffRequest $request, User $admin, ?string $comment): void
    {
        $this->decide($request, $admin, RequestStatus::Rejected, $comment);
    }

    /**
     * Hints for the admin before deciding, e.g. "Early 28.11. afterwards 3/4".
     *
     * @return list<array<string, mixed>>
     */
    public function warnings(StaffRequest $request): array
    {
        $warnings = [];
        $employee = $request->employee;

        if (in_array($request->type, [RequestType::Vacation, RequestType::WishOff], true)) {
            foreach ($this->dates($request) as $date) {
                $own = RosterEntry::with('shiftCode')->where(['employee_id' => $employee->id, 'date' => $date->toDateString()])->first();
                $group = $own?->shiftCode->group;
                if (! in_array($group, [ShiftGroup::Early, ShiftGroup::Late], true)) {
                    continue;
                }
                [$have, $need] = $this->coverage($date, $group);
                if ($have - 1 < $need) {
                    $warnings[] = ['type' => 'understaffed', 'date' => $date->toDateString(), 'group' => $group->value, 'have' => $have - 1, 'need' => $need];
                }
            }
        }

        if ($request->type === RequestType::Vacation) {
            $requested = $this->vacationDays($request);
            $used = RosterEntry::query()
                ->join('shift_codes', 'shift_codes.id', '=', 'roster_entries.shift_code_id')
                ->where('shift_codes.is_vacation', true)
                ->where('roster_entries.employee_id', $employee->id)
                ->whereBetween('roster_entries.date', [$request->start_date->startOfYear()->toDateString(), $request->start_date->endOfYear()->toDateString()])
                ->whereNotBetween('roster_entries.date', [$request->start_date->toDateString(), $request->end_date->toDateString()])
                ->count();
            $left = (float) $employee->vacation_days_per_year - $used;
            if ($requested > $left) {
                $warnings[] = ['type' => 'vacation_exceeded', 'requested' => $requested, 'left' => $left];
            }
        }

        if ($request->type === RequestType::Swap) {
            $date = $request->start_date->toDateString();
            $found = RosterEntry::whereIn('employee_id', [$employee->id, $request->swap_with_employee_id])->where('date', $date)->count();
            if ($found < 2) {
                $warnings[] = ['type' => 'swap_missing', 'date' => $date];
            }
        }

        return $warnings;
    }

    /** Working days (Mon–Fri, not holidays) in a vacation request. */
    public function vacationDays(StaffRequest $request): int
    {
        $holidays = $this->holidays($request->start_date, $request->end_date);

        return collect($this->dates($request))
            ->filter(fn (CarbonImmutable $d) => $d->isWeekday() && ! isset($holidays[$d->toDateString()]))
            ->count();
    }

    /** @return list<CarbonImmutable> */
    private function dates(StaffRequest $request): array
    {
        return array_map(
            fn ($d) => CarbonImmutable::instance($d)->startOfDay(),
            CarbonPeriod::create($request->start_date, $request->end_date)->toArray(),
        );
    }

    /**
     * Around a vacation: the weekend directly before and after it becomes F, and the last working day
     * before that free block gets an early shift (e.g. vacation Mon 28.12.: Fri 25.12. Früh, Sat/Sun free;
     * vacation until Fri 08.01.: Sat/Sun 09./10.01. free). All locked, so the planner keeps them.
     * Cells that are already locked (approved requests) or absences / training / office are never overwritten.
     */
    private function surroundVacation(StaffRequest $request, Employee $employee, User $admin, int $offCodeId): void
    {
        $start = CarbonImmutable::instance($request->start_date)->startOfDay();
        $end = CarbonImmutable::instance($request->end_date)->startOfDay();

        $freeBefore = [];
        for ($d = $start->subDay(); $d->isWeekend(); $d = $d->subDay()) {
            $freeBefore[] = $d;
        }
        $freeAfter = [];
        for ($d = $end->addDay(); $d->isWeekend(); $d = $d->addDay()) {
            $freeAfter[] = $d;
        }

        $weekendBeforeFree = true;
        if (config('dialyse.vacation_free_weekends', true)) {
            foreach ([...$freeBefore, ...$freeAfter] as $date) {
                if ($this->mayOverwrite($employee, $date)) {
                    $this->editor->updateCell($this->rosterFor($date), $employee, $date,
                        ['shift_code_id' => $offCodeId, 'location_id' => null, 'extra_hours' => 0, 'locked' => true], $admin);
                } elseif (in_array($date, $freeBefore, false)) {
                    $weekendBeforeFree = false; // e.g. an approved work wish on that Saturday stays
                }
            }
        }

        // only when the person really goes into a free block (not if they still work that weekend)
        if (config('dialyse.vacation_early_before', true) && $weekendBeforeFree) {
            // the day before the free block (Friday before a Monday start)
            $date = ($freeBefore === [] ? $start : end($freeBefore))->subDay();
            $codeId = $this->earlyCodeFor($employee, $date);
            if ($codeId !== null && $this->mayOverwrite($employee, $date)) {
                $this->editor->updateCell($this->rosterFor($date), $employee, $date,
                    ['shift_code_id' => $codeId, 'location_id' => null, 'extra_hours' => 0, 'locked' => true], $admin);
            }
        }
    }

    /** Only empty cells and unlocked early / late / off cells may be changed automatically. */
    private function mayOverwrite(Employee $employee, CarbonImmutable $date): bool
    {
        $entry = RosterEntry::with('shiftCode')->where(['employee_id' => $employee->id, 'date' => $date->toDateString()])->first();

        return $entry === null
            || (! $entry->locked && in_array($entry->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late, ShiftGroup::Off], true));
    }

    /** V1 in the main unit (VEG for "always EGE" staff) – only if that day has an early shift there. */
    private function earlyCodeFor(Employee $employee, CarbonImmutable $date): ?int
    {
        $code = ShiftCode::where('code', $employee->slk_only ? 'SLK' : ($employee->ege_only ? 'VEG' : 'V1'))->where('active', true)->first();
        if (! $code) {
            return null;
        }
        $hasShift = StaffingRule::where('weekday', $date->isoWeekday())
            ->where('shift_group', ShiftGroup::Early->value)
            ->where('location_id', $code->location_id ?? Location::where('code', 'MAIN')->value('id'))
            ->where('required', '>', 0)->exists();

        return $hasShift ? $code->id : null;
    }

    /** @return array{0: int, 1: int} staffed and required (all locations) for one group on one day */
    private function coverage(CarbonImmutable $date, ShiftGroup $group): array
    {
        $have = RosterEntry::query()
            ->join('shift_codes', 'shift_codes.id', '=', 'roster_entries.shift_code_id')
            ->where('roster_entries.date', $date->toDateString())
            ->where('shift_codes.group', $group->value)
            ->count();
        $need = (int) StaffingRule::where(['weekday' => $date->isoWeekday(), 'shift_group' => $group->value])->sum('required');

        return [$have, $need];
    }

    private function rosterFor(CarbonImmutable $date): Roster
    {
        return Roster::firstOrCreate(['year' => $date->year, 'month' => $date->month], ['status' => RosterStatus::Draft]);
    }

    /** @return array<string, true> */
    private function holidays(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Holiday::whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()
            ->mapWithKeys(fn (Holiday $h) => [$h->date->toDateString() => true])->all();
    }

    private function decide(StaffRequest $request, User $admin, RequestStatus $status, ?string $comment): void
    {
        $request->update(['status' => $status, 'decided_by' => $admin->id, 'decided_at' => now(), 'admin_comment' => $comment]);

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'StaffRequest.'.$status->value,
            'auditable_type' => $request->getMorphClass(),
            'auditable_id' => $request->id,
            'new_values' => ['status' => $status->value, 'comment' => $comment],
            'employee_id' => $request->employee_id,
            'subject_date' => $request->start_date->toDateString(),
            'reason' => 'request_'.$status->value,
            'reason_params' => array_filter(['type' => $request->type->value, 'to' => $request->end_date->toDateString(), 'comment' => $comment]),
            'description' => sprintf('%s request of %s %s–%s %s',
                ucfirst(str_replace('_', ' ', $request->type->value)),
                $request->employee->first_name.' '.$request->employee->last_name,
                $request->start_date->toDateString(), $request->end_date->toDateString(), $status->value),
        ]);
    }
}
