<?php

namespace App\Support;

use App\Models\Holiday;
use Carbon\CarbonImmutable;

/**
 * The nine nationwide German public holidays (gesetzliche Feiertage, bundesweit) for any year.
 * State-specific holidays (e.g. Fronleichnam, Allerheiligen) are added by hand on the Dienstcodes page.
 */
class GermanHolidays
{
    /** @return array<string, string> 'Y-m-d' => German name */
    public static function national(int $year): array
    {
        $easter = self::easterSunday($year);

        $days = [
            CarbonImmutable::create($year, 1, 1)->toDateString() => 'Neujahr',
            $easter->subDays(2)->toDateString() => 'Karfreitag',
            $easter->addDay()->toDateString() => 'Ostermontag',
            CarbonImmutable::create($year, 5, 1)->toDateString() => 'Tag der Arbeit',
            $easter->addDays(39)->toDateString() => 'Christi Himmelfahrt',
            $easter->addDays(50)->toDateString() => 'Pfingstmontag',
            CarbonImmutable::create($year, 10, 3)->toDateString() => 'Tag der Deutschen Einheit',
            CarbonImmutable::create($year, 12, 25)->toDateString() => '1. Weihnachtstag',
            CarbonImmutable::create($year, 12, 26)->toDateString() => '2. Weihnachtstag',
        ];
        ksort($days);

        return $days;
    }

    /** Adds the nationwide holidays of a year that are missing. Returns how many were added. */
    public static function ensure(int $year): int
    {
        $added = 0;
        foreach (self::national($year) as $date => $name) {
            if (! Holiday::whereDate('date', $date)->exists()) {
                Holiday::create(['date' => $date, 'name' => $name]);
                $added++;
            }
        }

        return $added;
    }

    /** Easter Sunday (Gregorian calendar, anonymous Gregorian algorithm). */
    public static function easterSunday(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day);
    }
}
