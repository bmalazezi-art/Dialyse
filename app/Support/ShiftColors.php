<?php

namespace App\Support;

/**
 * Weekday colours for early / late shifts, like the paper roster:
 * Mon / Wed / Fri: early blue, late red – Tue / Thu / Sat: early green, late yellow.
 * Only for the ward and EG shift codes (V1–V3, VEG, S1–S3, SEG); SLK and absence codes keep their own colour.
 * Configured in config/dialyse.php (weekday_shift_colors), can be switched off.
 */
class ShiftColors
{
    /** @return array{background: string, text: string} */
    public static function for(string $code, string $group, string $defaultColor, int $isoWeekday): array
    {
        $config = (array) config('dialyse.weekday_shift_colors', []);
        $set = $config['days'][$isoWeekday] ?? null;
        if (! ($config['enabled'] ?? false) || $set === null || ! in_array($group, ['early', 'late'], true) || in_array($code, (array) ($config['except'] ?? []), true)) {
            return ['background' => $defaultColor, 'text' => '#FFFFFF'];
        }
        [$background, $text] = $config['sets'][$set][$group] ?? [$defaultColor, '#FFFFFF'];

        return ['background' => $background, 'text' => $text];
    }

    /** The configuration for the browser (same rule in React). */
    public static function forFrontend(): array
    {
        $config = (array) config('dialyse.weekday_shift_colors', []);

        return [
            'enabled' => (bool) ($config['enabled'] ?? false),
            'days' => $config['days'] ?? [],
            'sets' => $config['sets'] ?? [],
            'except' => $config['except'] ?? [],
        ];
    }
}
