<?php

namespace App\Http\Controllers;

use App\Enums\ShiftGroup;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\RosterEntry;
use App\Services\Roster\BalanceCalculator;
use App\Services\Roster\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Statistik": per person for one month – shifts, early/late, weekends and holidays, EG, Schichtleitung,
 * sick and vacation days, hours – plus the sick-leave overview of that year (admin only: health data).
 */
class StatisticsController extends Controller
{
    public function index(Request $request, BalanceCalculator $balances): Response
    {
        $value = $request->query('month');
        $month = is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)
            ? CarbonImmutable::createFromFormat('!Y-m', $value)
            : CarbonImmutable::now()->startOfMonth();
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();
        $special = (array) config('dialyse.special_days', ['12-24', '12-31']);

        $employees = Employee::where('active', true)->orderByDesc('is_core')->orderByDesc('employment_pct')->orderBy('sort')->orderBy('last_name')->get();
        $holidays = Holiday::whereBetween('date', [$start->subYear()->toDateString(), $end->toDateString()])->get()
            ->mapWithKeys(fn (Holiday $h) => [$h->date->toDateString() => true])->all();
        $isHoliday = fn (CarbonImmutable $d) => isset($holidays[$d->toDateString()]) || in_array($d->format('m-d'), $special, true);
        $isShift = fn (RosterEntry $e) => in_array($e->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true);

        $entries = RosterEntry::with('shiftCode')->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get()->groupBy('employee_id');
        $totals = $balances->forMonth($month->year, $month->month, $employees);

        // holiday shifts in the 12 months up to and including this month (holiday fairness)
        $holidayShifts = RosterEntry::with('shiftCode')->whereBetween('date', [$start->subYear()->addMonth()->toDateString(), $end->toDateString()])->get()
            ->filter(fn ($e) => $isShift($e) && $isHoliday(CarbonImmutable::instance($e->date)))
            ->countBy('employee_id');

        $egeId = \App\Models\Location::where('code', 'EGE')->value('id');
        $slkId = \App\Models\Location::where('code', 'SLK')->value('id');
        $rows = $employees->map(function (Employee $e) use ($entries, $totals, $isShift, $isHoliday, $holidayShifts, $employees, $egeId, $slkId) {
            $mine = $entries->get($e->id, collect());
            $shifts = $mine->filter($isShift);
            $code = fn (string $c) => $mine->filter(fn ($x) => $x->shiftCode->code === $c)->count();

            return [
                'id' => $e->id,
                'name' => $e->first_name.' '.$e->last_name,
                'role' => $e->role->value,
                'employment_pct' => $e->employment_pct,
                'shifts' => $shifts->count(),
                'early' => $shifts->filter(fn ($x) => $x->shiftCode->group === ShiftGroup::Early)->count(),
                'late' => $shifts->filter(fn ($x) => $x->shiftCode->group === ShiftGroup::Late)->count(),
                'ege' => $shifts->filter(fn ($x) => ($x->location_id ?? $x->shiftCode->location_id) === $egeId)->count(),
                'slk' => $shifts->filter(fn ($x) => ($x->location_id ?? $x->shiftCode->location_id) === $slkId)->count(),
                'saturdays' => $shifts->filter(fn ($x) => $x->date->isSaturday())->count(),
                'sundays_holidays' => $shifts->filter(fn ($x) => $x->date->isSunday() || $isHoliday(CarbonImmutable::instance($x->date)))->count(),
                'holidays_12m' => $holidayShifts->get($e->id, 0),
                'leads' => $shifts->where('is_lead', true)->count(),
                // "Arbeitet zusammen mit": shifts in the same shift as the partner
                'partner' => $e->work_with_id ? optional($employees->firstWhere('id', $e->work_with_id), fn ($p) => $p->first_name.' '.$p->last_name) : null,
                'together' => $e->work_with_id ? $shifts->filter(fn ($x) => $entries->get($e->work_with_id, collect())
                    ->contains(fn ($y) => $y->date->isSameDay($x->date) && $y->shiftCode->group === $x->shiftCode->group))->count() : 0,
                'office' => $mine->filter(fn ($x) => $x->shiftCode->group === ShiftGroup::Office)->count(),
                'sick' => $code('K'),
                'vacation' => $mine->filter(fn ($x) => $x->shiftCode->is_vacation)->count(),
                'extra_hours' => round((float) $mine->sum('extra_hours'), 2),
                'actual' => $totals[$e->id]['actual'],
                'target' => $totals[$e->id]['target'],
                'balance_new' => $totals[$e->id]['balance_new'],
            ];
        })->values();

        // sick-leave overview of the year: sick days and people per month, sick days per person
        $yearStart = $month->startOfYear();
        $sickYear = RosterEntry::query()
            ->join('shift_codes', 'shift_codes.id', '=', 'roster_entries.shift_code_id')
            ->where('shift_codes.code', 'K')
            ->whereBetween('roster_entries.date', [$yearStart->toDateString(), $yearStart->endOfYear()->toDateString()])
            ->get(['roster_entries.employee_id', 'roster_entries.date']);
        $sickMonths = collect(range(1, 12))->map(function (int $m) use ($sickYear, $month) {
            $inMonth = $sickYear->filter(fn ($r) => CarbonImmutable::parse($r->date)->month === $m);

            return ['month' => sprintf('%04d-%02d', $month->year, $m), 'days' => $inMonth->count(), 'people' => $inMonth->pluck('employee_id')->unique()->count()];
        })->values();
        $sickPeople = $sickYear->countBy('employee_id')->sortDesc()
            ->map(fn ($days, $id) => ['id' => $id, 'name' => ($p = $employees->firstWhere('id', $id)) ? $p->first_name.' '.$p->last_name : '–', 'days' => $days])
            ->values()->take(10);

        return Inertia::render('statistics/index', [
            'month' => $month->format('Y-m'),
            'prevMonth' => $month->subMonth()->format('Y-m'),
            'nextMonth' => $month->addMonth()->format('Y-m'),
            'rows' => $rows,
            'sick' => ['year' => $month->year, 'months' => $sickMonths, 'people' => $sickPeople, 'total' => $sickYear->count()],
        ]);
    }
}
