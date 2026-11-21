<?php

namespace App\Services\Roster;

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
 * Months without a roster leave the balance unchanged.
 */
class BalanceCalculator
{
    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array{actual: float, target: float, target_days: int, daily_hours: float, actual_days: int, paid: float, balance_prev: float, balance_new: float, vacation_left: float}>
     */
    public function forMonth(int $year, int $month, Collection $employees): array
    {
        $target = CarbonImmutable::create($year, $month, 1);
        $ids = $employees->pluck('id')->all();

        $carry = $employees->mapWithKeys(fn (Employee $e) => [$e->id => (float) $e->opening_balance])->all();

        // Walk the earlier months that have a roster, oldest first.
        $earlier = Roster::query()
            ->where(fn ($q) => $q->where('year', '<', $year)->orWhere(fn ($q) => $q->where('year', $year)->where('month', '<', $month)))
            ->orderBy('year')->orderBy('month')->get();

        foreach ($earlier as $roster) {
            $stored = MonthlyBalance::where(['year' => $roster->year, 'month' => $roster->month])
                ->whereIn('employee_id', $ids)->pluck('balance_new', 'employee_id');
            $live = $this->monthTotals($roster->year, $roster->month, $employees);

            foreach ($employees as $employee) {
                $carry[$employee->id] = isset($stored[$employee->id])
                    ? (float) $stored[$employee->id]
                    : $carry[$employee->id] + $live[$employee->id]['actual'] - $live[$employee->id]['target'] - $live[$employee->id]['paid'];
            }
        }

        $current = $this->monthTotals($year, $month, $employees);
        $vacationUsed = $this->vacationDaysUsed($target->startOfYear(), $target->endOfMonth(), $ids);

        $result = [];
        foreach ($employees as $employee) {
            $actual = round($current[$employee->id]['actual'], 2);
            $targetHours = $current[$employee->id]['target'];
            $paid = $current[$employee->id]['paid'];
            $prev = round($carry[$employee->id], 2);

            $result[$employee->id] = [
                'actual' => $actual,
                'target' => $targetHours,
                // for the explanation "22 working days × 8 h = 176 h"
                'target_days' => $current[$employee->id]['target_days'],
                'daily_hours' => round(WorkTime::dailyHours($employee), 2),
                'actual_days' => $current[$employee->id]['actual_days'],
                'paid' => $paid,
                'balance_prev' => $prev,
                'balance_new' => round($prev + $actual - $targetHours - $paid, 2),
                'vacation_left' => round((float) $employee->vacation_days_per_year - ($vacationUsed[$employee->id] ?? 0), 1),
            ];
        }

        return $result;
    }

    /** @return array<int, array{actual: float, actual_days: int, target: float, target_days: int, paid: float}> */
    private function monthTotals(int $year, int $month, Collection $employees): array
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
            $totals[$employee->id] = [
                'actual' => $actual,
                'actual_days' => $actualDays,
                'target_days' => max(0, WorkTime::workingDays($year, $month, $holidays) - $unpaidDays),
                'target' => round(max(0, WorkTime::targetHours($employee, $year, $month, $holidays) - $unpaidDays * WorkTime::dailyHours($employee)), 2),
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
