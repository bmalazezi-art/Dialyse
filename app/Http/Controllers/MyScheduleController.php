<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeRole;
use App\Enums\RequestStatus;
use App\Enums\RosterStatus;
use App\Enums\ShiftGroup;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\StaffRequest;
use App\Services\Roster\BalanceCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff view of their own month. Only published rosters are shown – drafts are the admin's work in progress.
 */
class MyScheduleController extends Controller
{
    public function index(Request $request, BalanceCalculator $balances): Response
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403);

        $value = $request->query('month');
        $start = is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)
            ? CarbonImmutable::createFromFormat('!Y-m', $value)
            : CarbonImmutable::now()->startOfMonth();
        $end = $start->endOfMonth();

        $roster = Roster::where(['year' => $start->year, 'month' => $start->month])->first();
        $published = $roster?->isPublished() ?? false;

        $days = [];
        $summary = null;

        if ($published) {
            $holidays = Holiday::whereBetween('date', [$start->toDateString(), $end->toDateString()])->pluck('name', 'date')
                ->mapWithKeys(fn ($name, $date) => [substr($date, 0, 10) => $name]);

            $entries = RosterEntry::with(['shiftCode.location', 'location', 'employee'])
                ->where('roster_id', $roster->id)->get()
                ->groupBy(fn (RosterEntry $e) => $e->date->toDateString());

            for ($d = $start; $d <= $end; $d = $d->addDay()) {
                $dayEntries = $entries->get($d->toDateString(), collect());
                $own = $dayEntries->firstWhere('employee_id', $employee->id);
                $group = $own?->shiftCode->group;

                $days[] = [
                    'date' => $d->toDateString(),
                    'day' => $d->day,
                    'weekday' => $d->isoWeekday(),
                    'holiday' => $holidays[$d->toDateString()] ?? null,
                    'entry' => $own ? [
                        'code' => $own->shiftCode->code,
                        'label' => $own->shiftCode->label,
                        // weekday colours (Mo/Mi/Fr blue/red, Di/Do/Sa green/yellow)
                        'color' => \App\Support\ShiftColors::for($own->shiftCode->code, $group->value, $own->shiftCode->color, $d->isoWeekday())['background'],
                        'text' => \App\Support\ShiftColors::for($own->shiftCode->code, $group->value, $own->shiftCode->color, $d->isoWeekday())['text'],
                        'group' => $group->value,
                        'starts_at' => $own->shiftCode->starts_at ? substr($own->shiftCode->starts_at, 0, 5) : null,
                        'ends_at' => $own->shiftCode->ends_at ? substr($own->shiftCode->ends_at, 0, 5) : null,
                        'location' => $own->location?->code ?? $own->shiftCode->location?->code,
                        'room' => self::room($own->shiftCode->code),
                        'extra_hours' => (float) $own->extra_hours,
                        'note' => $own->note,
                        'locked' => $own->locked,
                    ] : null,
                    // colleagues in the same shift group that day
                    'coworkers' => in_array($group, [ShiftGroup::Early, ShiftGroup::Late], true)
                        ? $dayEntries->filter(fn ($e) => $e->employee_id !== $employee->id && $e->shiftCode->group === $group)
                            ->map(fn ($e) => [
                                'name' => "{$e->employee->first_name} {$e->employee->last_name}",
                                'code' => $e->shiftCode->code,
                                'location' => $e->location?->code ?? $e->shiftCode->location?->code,
                                'room' => self::room($e->shiftCode->code),
                                'core' => $e->employee->is_core,
                                'trainee' => $e->employee->role === EmployeeRole::Trainee,
                            ])
                            ->values()->all()
                        : [],
                ];
            }

            $summary = $balances->forMonth($start->year, $start->month, collect([$employee]))[$employee->id];
        }

        return Inertia::render('schedule/mine', [
            'month' => $start->format('Y-m'),
            'prevMonth' => $start->subMonth()->format('Y-m'),
            'nextMonth' => $start->addMonth()->format('Y-m'),
            'firstWeekday' => $start->isoWeekday(),
            'published' => $published,
            'days' => $days,
            'summary' => $summary,
            'firstName' => $employee->first_name,
            'vacationTotal' => (float) $employee->vacation_days_per_year,
            'next' => $this->nextShift($employee),
            'requests' => StaffRequest::where('employee_id', $employee->id)
                ->where(fn ($q) => $q->where('status', RequestStatus::Open)->orWhere('updated_at', '>=', now()->subDays(30)))
                ->latest()->limit(6)->get()
                ->map(fn (StaffRequest $r) => [
                    'id' => $r->id, 'type' => $r->type->value, 'status' => $r->status->value,
                    'start_date' => $r->start_date->toDateString(), 'end_date' => $r->end_date->toDateString(),
                ]),
            ...StaffRequestController::formOptions($employee),
        ]);
    }

    /** The next early/late shift from today on (published rosters only), with the colleagues of that shift. */
    private function nextShift(Employee $employee): ?array
    {
        $entry = RosterEntry::with(['shiftCode.location', 'location'])
            ->where('employee_id', $employee->id)
            ->where('date', '>=', now()->toDateString())
            ->whereHas('roster', fn ($q) => $q->where('status', RosterStatus::Published))
            ->whereHas('shiftCode', fn ($q) => $q->whereIn('group', [ShiftGroup::Early->value, ShiftGroup::Late->value]))
            ->orderBy('date')->first();

        if (! $entry) {
            return null;
        }

        $colleagues = RosterEntry::with(['employee', 'shiftCode.location', 'location'])
            ->where('date', $entry->date->toDateString())
            ->where('employee_id', '!=', $employee->id)
            ->whereHas('shiftCode', fn ($q) => $q->where('group', $entry->shiftCode->group->value))
            ->get();

        return [
            'date' => $entry->date->toDateString(),
            'code' => $entry->shiftCode->code,
            'label' => $entry->shiftCode->label,
            'color' => \App\Support\ShiftColors::for($entry->shiftCode->code, $entry->shiftCode->group->value, $entry->shiftCode->color, $entry->date->isoWeekday())['background'],
            'text' => \App\Support\ShiftColors::for($entry->shiftCode->code, $entry->shiftCode->group->value, $entry->shiftCode->color, $entry->date->isoWeekday())['text'],
            'group' => $entry->shiftCode->group->value,
            'starts_at' => $entry->shiftCode->starts_at ? substr($entry->shiftCode->starts_at, 0, 5) : null,
            'ends_at' => $entry->shiftCode->ends_at ? substr($entry->shiftCode->ends_at, 0, 5) : null,
            'location' => $entry->location?->code ?? $entry->shiftCode->location?->code,
            'room' => self::room($entry->shiftCode->code),
            'coworkers' => $colleagues->map(fn ($e) => [
                'name' => "{$e->employee->first_name} {$e->employee->last_name}",
                'core' => $e->employee->is_core,
            ])->values(),
        ];
    }

    /** Room number of a main-unit code (V2 → 2), null otherwise. */
    private static function room(string $code): ?int
    {
        return preg_match('/^[A-Z]+(\d)$/', $code, $m) ? (int) $m[1] : null;
    }
}
