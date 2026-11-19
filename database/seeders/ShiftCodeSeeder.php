<?php

namespace Database\Seeders;

use App\Models\ShiftCode;
use Illuminate\Database\Seeder;

/**
 * Times taken from the Figma design. Hours are placeholders until the client confirms them.
 */
class ShiftCodeSeeder extends Seeder
{
    public function run(): void
    {
        $codes = [
            ['V1', 'Early shift 1', '#4D8FD5', 'early', '06:00', '14:15', 8, true],
            ['V2', 'Early shift 2', '#3479BF', 'early', '06:30', '14:45', 8, true],
            ['V3', 'Early shift 3', '#1E5AA8', 'early', '07:00', '15:15', 8, true],
            ['S1', 'Late shift 1', '#E58A42', 'late', '13:45', '22:00', 8, true],
            ['S2', 'Late shift 2', '#C66D27', 'late', '14:00', '22:15', 8, true],
            ['S3', 'Late shift 3', '#A85A1E', 'late', '14:30', '22:45', 8, true],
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
                'sort' => $i,
            ]);
        }
    }
}
