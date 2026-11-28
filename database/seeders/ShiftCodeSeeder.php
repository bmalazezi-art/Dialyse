<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\ShiftCode;
use Illuminate\Database\Seeder;

/**
 * Shift codes of the dialysis unit – same letters and German labels as the paper roster ("Monats-Dienstplan").
 *
 * Confirmed by the unit: early 06:00–14:20, late 11:00–19:20; V1–V3 / S1–S3 = room 1–3 in the main unit,
 * VEG / SEG = early / late in EGE (ground floor). Paid hours per shift (8.0) still to be confirmed.
 *
 * Legend of the paper form: U = Urlaub, A = Arbeitsbefreiung, K = Krankheit, M = Mutterschutz,
 * UA = unbezahlte Abwesenheit, FA = Freizeitausgleich, Sch = Berufsschule. B = Büro (office day, counts as work, not ward staffing).
 */
class ShiftCodeSeeder extends Seeder
{
    public function run(): void
    {
        $ege = Location::where('code', 'EGE')->value('id');
        $slk = Location::where('code', 'SLK')->value('id');

        // code, label, colour, group, start, end, hours, counts as work, vacation, confidential, location
        $codes = [
            ['V1', 'Früh – Saal 1', '#4D8FD5', 'early', '06:00', '14:20', 8, true, false, false, null],
            ['V2', 'Früh – Saal 2', '#3479BF', 'early', '06:00', '14:20', 8, true, false, false, null],
            ['V3', 'Früh – Saal 3', '#1E5AA8', 'early', '06:00', '14:20', 8, true, false, false, null],
            ['VEG', 'Früh – EG', '#0284C7', 'early', '06:00', '14:20', 8, true, false, false, $ege],
            ['S1', 'Spät – Saal 1', '#E58A42', 'late', '11:00', '19:20', 8, true, false, false, null],
            ['S2', 'Spät – Saal 2', '#C66D27', 'late', '11:00', '19:20', 8, true, false, false, null],
            ['S3', 'Spät – Saal 3', '#A85A1E', 'late', '11:00', '19:20', 8, true, false, false, null],
            ['SEG', 'Spät – EG', '#B45309', 'late', '11:00', '19:20', 8, true, false, false, $ege],
            ['SLK', 'Früh – SLK', '#155E75', 'early', '06:00', '14:20', 8, true, false, false, $slk],
            ['B', 'Büro', '#854D0E', 'office', '08:00', '16:15', 8, true, false, false, null],
            ['F', 'Frei', '#9CA3AF', 'off', null, null, 0, false, false, false, null],
            ['FA', 'Freizeitausgleich', '#65A30D', 'off', null, null, 0, false, false, false, null],
            ['U', 'Urlaub', '#55A77A', 'absence', null, null, 0, true, true, false, null],
            ['A', 'Arbeitsbefreiung', '#64748B', 'absence', null, null, 0, true, false, false, null],
            ['K', 'Krank', '#D95B67', 'absence', null, null, 0, true, false, true, null],
            ['M', 'Mutterschutz', '#DB2777', 'absence', null, null, 0, true, false, true, null],
            ['UA', 'Unbezahlte Abwesenheit', '#78716C', 'absence', null, null, 0, false, false, false, null],
            ['FB', 'Fortbildung', '#8B68B4', 'training', '08:00', '16:15', 8, true, false, false, null],
            ['Sch', 'Berufsschule', '#2A9D9A', 'training', '08:00', '15:00', 8, true, false, false, null],
        ];

        foreach ($codes as $i => [$code, $label, $color, $group, $start, $end, $hours, $countsAsWork, $vacation, $confidential, $location]) {
            ShiftCode::updateOrCreate(['code' => $code], [
                'label' => $label,
                'color' => $color,
                'group' => $group,
                'location_id' => $location,
                'starts_at' => $start,
                'ends_at' => $end,
                'hours' => $hours,
                'counts_as_work' => $countsAsWork,
                'is_vacation' => $vacation,
                'confidential' => $confidential,
                'sort' => $i,
            ]);
        }
    }
}
