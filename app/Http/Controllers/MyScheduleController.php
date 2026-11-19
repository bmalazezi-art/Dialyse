<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\ShiftGroup;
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

            $entries = RosterEntry::with(['shiftCode', 'location', 'employee'])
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
                        'color' => $own->shiftCode->color,
                        'group' => $group->value,
                        'starts_at' => $own->shiftCode->starts_at ? substr($own->shiftCode->starts_at, 0, 5) : null,
                        'ends_at' => $own->shiftCode->ends_at ? substr($own->shiftCode->ends_at, 0, 5) : null,
                        'location' => $own->location?->code,
                        'extra_hours' => (float) $own->extra_hours,
                        'note' => $own->note,
                        'locked' => $own->locked,
                    ] : null,
                    // colleagues in the same shift group that day
                    'coworkers' => in_array($group, [ShiftGroup::Early, ShiftGroup::Late], true)
                        ? $dayEntries->filter(fn ($e) => $e->employee_id !== $employee->id && $e->shiftCode->group === $group)
                            ->map(fn ($e) => ['name' => "{$e->employee->first_name} {$e->employee->last_name}", 'code' => $e->shiftCode->code, 'location' => $e->location?->code])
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
}
