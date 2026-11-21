<?php

namespace App\Services\Roster;

use App\Enums\ShiftGroup;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Location;
use App\Models\OvertimePayout;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\StaffingRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Builds everything the roster grid needs for one month.
 */
class RosterMonthView
{
    public function __construct(private BalanceCalculator $balances) {}

    public function build(int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, $month, 1);
        $end = $start->endOfMonth();
        $roster = Roster::where(['year' => $year, 'month' => $month])->first();

        $holidays = Holiday::whereBetween('date', [$start->toDateString(), $end->toDateString()])->get()
            ->mapWithKeys(fn (Holiday $h) => [$h->date->toDateString() => $h->name]);

        $days = [];
        for ($d = $start; $d <= $end; $d = $d->addDay()) {
            $days[] = [
                'date' => $d->toDateString(),
                'day' => $d->day,
                'weekday' => $d->isoWeekday(),
                'holiday' => $holidays[$d->toDateString()] ?? null,
            ];
        }

        $base = [
            'month' => $start->format('Y-m'),
            'prevMonth' => $start->subMonth()->format('Y-m'),
            'nextMonth' => $start->addMonth()->format('Y-m'),
            'days' => $days,
            'roster' => null,
            'employees' => [],
            'coverage' => [],
            'codes' => [],
            'showBalances' => true,
        ];

        if (! $roster) {
            return $base;
        }

        $entries = RosterEntry::with(['shiftCode', 'swappedWith', 'location'])
            ->where('roster_id', $roster->id)->get();

        $employees = Employee::query()
            ->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $entries->pluck('employee_id')->unique()))
            ->rosterOrder()->get();

        $balances = $this->balances->forMonth($year, $month, $employees);
        $payoutNotes = OvertimePayout::where(['year' => $year, 'month' => $month])->pluck('note', 'employee_id');
        $byEmployee = $entries->groupBy('employee_id');
        $codes = ShiftCode::orderBy('sort')->get();

        return [
            ...$base,
            'roster' => [
                'id' => $roster->id,
                'status' => $roster->status->value,
                'published_at' => $roster->published_at?->toIso8601String(),
                'changes_after_publish' => $entries->where('changed_after_publish', true)->count(),
            ],
            'codes' => $codes->map(fn (ShiftCode $c) => [
                'id' => $c->id, 'code' => $c->code, 'label' => $c->label, 'color' => $c->color, 'group' => $c->group->value, 'active' => $c->active,
            ])->values(),
            'employees' => $employees->map(fn (Employee $e) => [
                'id' => $e->id,
                'name' => "{$e->first_name} {$e->last_name}",
                'role' => $e->role->value,
                'employment_pct' => $e->employment_pct,
                'is_core' => $e->is_core,
                ...$balances[$e->id],
                'paid_note' => $payoutNotes[$e->id] ?? null,
                // one slot per day of the month (index 0 = 1st), null = no entry
                'entries' => $this->entriesFor($byEmployee->get($e->id, collect()), $days),
            ])->values(),
            'coverage' => $this->coverage($entries, $days),
        ];
    }

    /**
     * Privacy for read-only viewers (doctors): confidential codes (e.g. sick) become a neutral "absent",
     * cell notes / hour reasons are removed and personal balances are not sent at all.
     */
    public function redactForReadOnly(array $view): array
    {
        $view['showBalances'] = false;
        if ($view['roster'] === null) {
            return $view;
        }

        $confidential = ShiftCode::where('confidential', true)->pluck('id')->flip();
        $masked = false;

        $view['employees'] = collect($view['employees'])->map(function (array $employee) use ($confidential, &$masked) {
            $employee['paid_note'] = null;
            foreach (['actual', 'target', 'target_days', 'daily_hours', 'actual_days', 'paid', 'balance_prev', 'balance_new', 'vacation_left'] as $metric) {
                $employee[$metric] = null;
            }
            $employee['entries'] = array_map(function (?array $cell) use ($confidential, &$masked) {
                if ($cell === null) {
                    return null;
                }
                if (isset($confidential[$cell['code_id']])) {
                    $cell['code_id'] = self::MASKED_CODE_ID;
                    $masked = true;
                }

                return [...$cell, 'note' => null, 'extra_reason' => null, 'extra_hours' => 0.0];
            }, $employee['entries']);

            return $employee;
        })->values();

        $view['codes'] = collect($view['codes'])->reject(fn ($c) => isset($confidential[$c['id']]))->values();
        if ($masked) {
            $view['codes']->push(self::maskedCode());
        }

        return $view;
    }

    public const MASKED_CODE_ID = 0;

    /** @return array{id: int, code: string, label: string, color: string, group: string, active: bool} */
    public static function maskedCode(): array
    {
        return ['id' => self::MASKED_CODE_ID, 'code' => 'AB', 'label' => __('roster.masked'), 'color' => '#9CA3AF', 'group' => 'absence', 'active' => true];
    }

    private function entriesFor(Collection $entries, array $days): array
    {
        $byDate = $entries->keyBy(fn (RosterEntry $e) => $e->date->toDateString());

        return array_map(function (array $day) use ($byDate) {
            /** @var RosterEntry|null $entry */
            $entry = $byDate[$day['date']] ?? null;
            if (! $entry) {
                return null;
            }

            return [
                'id' => $entry->id,
                'code_id' => $entry->shift_code_id,
                'location' => $entry->location?->code,
                'extra_hours' => (float) $entry->extra_hours,
                'extra_reason' => $entry->extra_reason,
                'note' => $entry->note,
                'swapped_with' => $entry->swappedWith ? "{$entry->swappedWith->first_name} {$entry->swappedWith->last_name}" : null,
                'changed' => $entry->changed_after_publish,
                'locked' => $entry->locked,
            ];
        }, $days);
    }

    /**
     * Per day: staffed vs required for early and late, in total and per location.
     * Entries without a location count for the main unit.
     */
    private function coverage(Collection $entries, array $days): array
    {
        $locations = Location::orderBy('id')->get();
        $mainId = $locations->firstWhere('code', 'MAIN')?->id;
        $rules = StaffingRule::all()->groupBy('weekday');

        $working = $entries->filter(fn (RosterEntry $e) => in_array($e->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true))
            ->groupBy(fn (RosterEntry $e) => $e->date->toDateString());

        return array_map(function (array $day) use ($locations, $mainId, $rules, $working) {
            $dayRules = $rules->get($day['weekday'], collect());
            $dayEntries = $working->get($day['date'], collect());

            $perLocation = $locations->map(function (Location $location) use ($dayRules, $dayEntries, $mainId) {
                $cell = ['location' => $location->code];
                foreach (['early', 'late'] as $group) {
                    $cell[$group] = [
                        'have' => $dayEntries->filter(fn ($e) => $e->shiftCode->group->value === $group && ($e->location_id ?? $mainId) === $location->id)->count(),
                        'need' => (int) $dayRules->where('location_id', $location->id)->first(fn ($r) => $r->shift_group->value === $group)?->required,
                    ];
                }

                return $cell;
            })->values();

            $total = fn (string $group) => [
                'have' => $perLocation->sum(fn ($c) => $c[$group]['have']),
                'need' => $perLocation->sum(fn ($c) => $c[$group]['need']),
            ];

            return [
                'early' => $total('early'),
                'late' => $total('late'),
                'locations' => $perLocation->all(),
            ];
        }, $days);
    }
}
