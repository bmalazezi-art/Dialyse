<?php

namespace Database\Seeders;

use App\Models\ShiftCode;
use Illuminate\Database\Seeder;

/**
 * Shift codes of the dialysis unit.
 */
class ShiftCodeSeeder extends Seeder
{
    public function run(): void
    {
        // Confirmed by the unit: early 06:00–14:20, late 11:00–19:20; the number is the room (Saal 1–3).
        // Paid hours per shift (8.0) still to be confirmed (8 h 20 min incl. break).
        $codes = [
            ['V1', 'Early – room 1', '#4D8FD5', 'early', '06:00', '14:20', 8, true],
            ['V2', 'Early – room 2', '#3479BF', 'early', '06:00', '14:20', 8, true],
            ['V3', 'Early – room 3', '#1E5AA8', 'early', '06:00', '14:20', 8, true],
            ['S1', 'Late – room 1', '#E58A42', 'late', '11:00', '19:20', 8, true],
            ['S2', 'Late – room 2', '#C66D27', 'late', '11:00', '19:20', 8, true],
            ['S3', 'Late – room 3', '#A85A1E', 'late', '11:00', '19:20', 8, true],
            ['F', 'Day off', '#9CA3AF', 'off', null, null, 0, false],
            ['U', 'Vacation', '#55A77A', 'absence', null, null, 0, true],
            ['K', 'Sick', '#D95B67', 'absence', null, null, 0, true],
            ['FB', 'Further training', '#8B68B4', 'training', '08:00', '16:15', 8, true],
            ['B', 'Vocational school', '#2A9D9A', 'training', '08:00', '15:00', 8, true],
        ];

        foreach ($codes as $i => [$code, $label, $color, $group, $start, $end, $hours, $countsAsWork]) {
            ShiftCode::updateOrCreate(['code' => $code], [
                'label' => $label,
                'color' => $color,
                'group' => $group,
                'starts_at' => $start,
                'ends_at' => $end,
                'hours' => $hours,
                'counts_as_work' => $countsAsWork,
                'is_vacation' => $code === 'U',
                'confidential' => $code === 'K',
                'sort' => $i,
            ]);
        }
    }
}
