<?php

namespace App\Support;

/** Hours shown as signed h:mm, e.g. -0.333333 → "−0:20", 1.25 → "+1:15" (exact minutes, rounded only for display). */
class Minutes
{
    public static function hm(float $hours): string
    {
        $total = (int) round($hours * 60);
        $sign = $total < 0 ? '−' : '+';
        $abs = abs($total);

        return sprintf('%s%d:%02d', $sign, intdiv($abs, 60), $abs % 60);
    }
}
