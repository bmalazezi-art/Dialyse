<?php

namespace App\Services\Roster;

use App\Enums\ShiftGroup;
use App\Models\Employee;
use App\Models\ShiftCode;
use Carbon\CarbonImmutable;

/**
 * Working-time rules. Assumptions to confirm with the unit (see README):
 *  - SOLL = fixed monthly hours of a 100 % position (config dialyse.full_time_monthly_hours, 168 h) × employment %;
 *    if that is 0: Mon–Fri working days of the month (without public holidays) × daily hours.
 *  - Daily hours = full-time weekly hours / 5 × employment %.
 *  - Absence codes that count as working time but have 0 h (vacation, sick) are credited with the daily hours.
 *  - Unpaid absence (absence code that does NOT count as working time, e.g. UA) lowers SOLL by the daily hours
 *    on Mon–Fri working days.
 *  - Paid-out overtime ("davon bezahlt") is subtracted from the new balance.
 */
class WorkTime
{
    public static function dailyHours(Employee $employee): float
    {
        return config('dialyse.full_time_weekly_hours') / 5 * $employee->employment_pct / 100;
    }

    /** @param array<string, true> $holidays set of 'Y-m-d' */
    public static function workingDays(int $year, int $month, array $holidays): int
    {
        $day = CarbonImmutable::create($year, $month, 1);
        $count = 0;
        for (; $day->month === $month; $day = $day->addDay()) {
            if ($day->isWeekday() && ! isset($holidays[$day->toDateString()])) {
                $count++;
            }
        }

        return $count;
    }

    /** @param array<string, true> $holidays */
    public static function targetHours(Employee $employee, int $year, int $month, array $holidays): float
    {
        $monthly = (float) config('dialyse.full_time_monthly_hours');
        if ($monthly > 0) {
            return round($monthly * $employee->employment_pct / 100, 2);
        }

        return round(self::workingDays($year, $month, $holidays) * self::dailyHours($employee), 2);
    }

    public static function reducesTarget(ShiftCode $code): bool
    {
        return $code->group === ShiftGroup::Absence && ! $code->counts_as_work;
    }

    /** Hours credited for one roster entry (shift hours or daily credit, plus +/- extra hours). */
    public static function creditedHours(ShiftCode $code, float $extraHours, Employee $employee): float
    {
        $base = 0.0;
        if ($code->counts_as_work) {
            $base = (float) $code->hours > 0
                ? (float) $code->hours
                : ($code->group === ShiftGroup::Absence ? self::dailyHours($employee) : 0.0);
        }

        return $base + $extraHours;
    }
}
