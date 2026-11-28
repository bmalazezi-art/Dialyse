<?php

namespace App\Services\Planner;

use App\Models\ShiftCode;

/**
 * Rules shared by the planner and the checker.
 */
class Rules
{
    /** Hours between the end of $previous (day d) and the start of $next (day d+1); null if a code has no times. */
    public static function restHours(ShiftCode $previous, ShiftCode $next): ?float
    {
        if (! $previous->ends_at || ! $next->starts_at) {
            return null;
        }

        return 24 + self::hours($next->starts_at) - self::hours($previous->ends_at);
    }

    /** Enough rest between the two shifts? Always true when the rule is off (min_rest_hours = 0). */
    public static function restOk(ShiftCode $previous, ShiftCode $next): bool
    {
        $min = (float) config('dialyse.min_rest_hours', 0);
        if ($min <= 0) {
            return true;
        }
        $rest = self::restHours($previous, $next);

        return $rest === null || $rest >= $min;
    }

    /** Max working shifts in one calendar week for an employment percentage (100 % → 5, 80 % → 4, 50 % → 3, 30 % → 2). */
    public static function weeklyCap(int $employmentPct): int
    {
        return max(1, (int) ceil(5 * $employmentPct / 100));
    }

    private static function hours(string $time): float
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h + $m / 60;
    }
}
