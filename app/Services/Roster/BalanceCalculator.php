<?php

namespace App\Services\Roster;

use App\Models\BalanceAdjustment;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\MonthlyBalance;
use App\Models\OvertimePayout;
use App\Models\Roster;
use App\Models\RosterEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * IST / SOLL / Saldo alt / Saldo neu / Resturlaub per employee for one month.
 *
 * Saldo alt is carried forward month by month starting from the employee's opening balance.
 * A stored monthly_balances row (written when a month is published, M4) wins over the live calculation.
 * SOLL and Saldo alt can be set by hand per month ("Stundenkonto", balance_adjustments).
 * Months without a roster leave the balance unchanged.
 */
class BalanceCalculator
{
    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array{actual: float, target: float, target_auto: float, target_days: int, daily_hours: float, actual_days: int, paid: float, balance_prev: float, balance_prev_auto: float, balance_new: float, vacation_left: float, adjustment_note: ?string}>
     */
    public function forMonth(int $year, int $month, Collection $employees): array
    {
        $target = CarbonImmutable::create($year, $month, 1);
        $ids = $employees->pluck('id')->all();
        $key = fn (int $y, int $m) => sprintf('%04d-%02d', $y, $m);

        // SOLL / Saldo alt set by hand ("Stundenkonto"), per month
        $adjustments = BalanceAdjustment::whereIn('employee_id', $ids)
            ->where(fn ($q) => $q->where('year', '<', $year)->orWhere(fn ($q) => $q->where('year', $year)->where('month', '<=', $month)))
            ->get()->groupBy(fn (BalanceAdjustment $a) => $key($a->year, $a->month))
            ->map(fn ($rows) => $rows->keyBy('employee_id'));

        $carry = $employees->mapWithKeys(fn (Employee $e) => [$e->id => (float) $e->opening_balance])->all();

        // Walk the earlier months that have a roster or a hand-set value, oldest first.
        $earlier = Roster::query()
            ->where(fn ($q) => $q->where('year', '<', $year)->orWhere(fn ($q) => $q->where('year', $year)->where('month', '<', $month)))
            ->get()->mapWithKeys(fn (Roster $r) => [$key($r->year, $r->month) => true]);
        foreach ($adjustments->keys() as $k) {
            if ($k < $key($year, $month)) {
                $earlier[$k] ??= false; // month without a roster: only a hand-set Saldo alt counts
            }
        }
        $earlier = $earlier->sortKeys();

        foreach ($earlier as $k => $hasRoster) {
            [$y, $m] = array_map('intval', explode('-', $k));
            $adjusted = $adjustments->get($k, collect());
            foreach ($employees as $employee) {
                if (($prev = $adjusted->get($employee->id)?->balance_prev) !== null) {
                    $carry[$employee->id] = (float) $prev;
                }
            }
            if (! $hasRoster) {
                continue;
            }
            $stored = MonthlyBalance::where(['year' => $y, 'month' => $m])
                ->whereIn('employee_id', $ids)->pluck('balance_new', 'employee_id');
            $live = $this->monthTotals($y, $m, $employees, $adjusted);

            foreach ($employees as $employee) {
                $carry[$employee->id] = isset($stored[$employee->id])
                    ? (float) $stored[$employee->id]
                    : $carry[$employee->id] + $live[$employee->id]['actual'] - $live[$employee->id]['target'] - $live[$employee->id]['paid'];
            }
        }

        $thisMonth = $adjustments->get($key($year, $month), collect());
        $current = $this->monthTotals($year, $month, $employees, $thisMonth);
        $vacationUsed = $this->vacationDaysUsed($target->startOfYear(), $target->endOfMonth(), $ids);

        $result = [];
        foreach ($employees as $employee) {
            $actual = round($current[$employee->id]['actual'], 4); // 4 decimals: minutes are not lost
            $targetHours = $current[$employee->id]['target'];
            $paid = $current[$employee->id]['paid'];
            $prevAuto = round($carry[$employee->id], 4);
            $manualPrev = $thisMonth->get($employee->id)?->balance_prev;
            $prev = $manualPrev !== null ? round((float) $manualPrev, 4) : $prevAuto;

            $result[$employee->id] = [
                'actual' => $actual,
                'target' => $targetHours,
                // what SOLL / Saldo alt would be without the hand-set value
                'target_auto' => $current[$employee->id]['target_auto'],
                // for the explanation "22 working days × 8 h = 176 h"
                'target_days' => $current[$employee->id]['target_days'],
                'daily_hours' => round(WorkTime::dailyHours($employee), 2),
                'actual_days' => $current[$employee->id]['actual_days'],
                'paid' => $paid,
                'balance_prev' => $prev,
                'balance_prev_auto' => $prevAuto,
                'balance_new' => round($prev + $actual - $targetHours - $paid, 4),
                'vacation_left' => round((float) $employee->vacation_days_per_year - ($vacationUsed[$employee->id] ?? 0), 1),
                'adjustment_note' => $thisMonth->get($employee->id)?->note,
            ];
        }

        return $result;
    }

    /**
     * @param  Collection<int, BalanceAdjustment>|null  $adjusted  hand-set values of this month by employee id
     * @return array<int, array{actual: float, actual_days: int, target: float, target_auto: float, target_days: int, paid: float}>
     */
    private function monthTotals(int $year, int $month, Collection $employees, ?Collection $adjusted = null): array
    {
        $start = CarbonImmutable::create($year, $month, 1);
        $holidays = $this->holidaySet($start, $start->endOfMonth());

        $entries = RosterEntry::with('shiftCode')
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->whereIn('employee_id', $employees->pluck('id'))
            ->get()->groupBy('employee_id');

        $paid = OvertimePayout::where(['year' => $year, 'month' => $month])
            ->whereIn('employee_id', $employees->pluck('id'))->pluck('hours', 'employee_id');

        $totals = [];
        foreach ($employees as $employee) {
            $actual = 0.0;
            $actualDays = 0; // days with credited hours (shifts, vacation, sick …)
            $unpaidDays = 0;
            foreach ($entries->get($employee->id, collect()) as $entry) {
                $hours = WorkTime::creditedHours($entry->shiftCode, (float) $entry->extra_hours, $employee);
                $actual += $hours;
                $actualDays += $hours > 0 ? 1 : 0;
                if (WorkTime::reducesTarget($entry->shiftCode) && $entry->date->isWeekday() && ! isset($holidays[$entry->date->toDateString()])) {
                    $unpaidDays++;
                }
            }
            $auto = round(max(0, WorkTime::targetHours($employee, $year, $month, $holidays) - $unpaidDays * WorkTime::dailyHours($employee)), 2);
            $manual = $adjusted?->get($employee->id)?->target;
            $totals[$employee->id] = [
                'actual' => $actual,
                'actual_days' => $actualDays,
                'target_days' => max(0, WorkTime::workingDays($year, $month, $holidays) - $unpaidDays),
                'target' => $manual !== null ? round((float) $manual, 4) : $auto,
                'target_auto' => $auto,
                'paid' => (float) ($paid[$employee->id] ?? 0),
            ];
        }

        return $totals;
    }

    /** @return array<int, int> employee_id => days */
    private function vacationDaysUsed(CarbonImmutable $from, CarbonImmutable $to, array $employeeIds): array
    {
        return RosterEntry::query()
            ->join('shift_codes', 'shift_codes.id', '=', 'roster_entries.shift_code_id')
            ->where('shift_codes.is_vacation', true)
            ->whereIn('roster_entries.employee_id', $employeeIds)
            ->whereBetween('roster_entries.date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('roster_entries.employee_id, count(*) as days')
            ->groupBy('roster_entries.employee_id')
            ->pluck('days', 'roster_entries.employee_id')
            ->map(fn ($days) => (int) $days)->all();
    }

    /** @return array<string, true> */
    public function holidaySet(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Holiday::whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()
            ->mapWithKeys(fn (Holiday $h) => [$h->date->toDateString() => true])->all();
    }
}
