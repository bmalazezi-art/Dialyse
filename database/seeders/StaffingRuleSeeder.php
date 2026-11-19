<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\StaffingRule;
use Illuminate\Database\Seeder;

/**
 * Default coverage, editable by the admin later (M2).
 *
 * EGE (confirmed): always 2 people.
 *   Mon / Wed / Fri → 2 early + 2 late
 *   Tue / Thu / Sat → 2 early only
 * MAIN (assumption, to confirm): 2 early + 2 late Mon–Sat, so totals are "early 4 / late 4" on Mon/Wed/Fri.
 * Sunday: closed (no rules).
 */
class StaffingRuleSeeder extends Seeder
{
    public function run(): void
    {
        $main = Location::where('code', 'MAIN')->firstOrFail();
        $ege = Location::where('code', 'EGE')->firstOrFail();

        $rules = [];
        foreach (range(1, 6) as $weekday) {
            $rules[] = [$main->id, $weekday, 'early', 2];
            $rules[] = [$main->id, $weekday, 'late', 2];
        }
        foreach ([1, 3, 5] as $weekday) {
            $rules[] = [$ege->id, $weekday, 'early', 2];
            $rules[] = [$ege->id, $weekday, 'late', 2];
        }
        foreach ([2, 4, 6] as $weekday) {
            $rules[] = [$ege->id, $weekday, 'early', 2];
        }

        foreach ($rules as [$locationId, $weekday, $group, $required]) {
            StaffingRule::updateOrCreate(
                ['location_id' => $locationId, 'weekday' => $weekday, 'shift_group' => $group],
                ['required' => $required],
            );
        }
    }
}
