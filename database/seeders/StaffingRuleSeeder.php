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
 * MAIN (confirmed): 5 early + 5 late Mon–Sat (rooms: 2 in room 1, 1 in room 2, 2 in room 3).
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
            $rules[] = [$main->id, $weekday, 'early', config('dialyse.main_staffing')];
            $rules[] = [$main->id, $weekday, 'late', config('dialyse.main_staffing')];
        }
        foreach ([1, 3, 5] as $weekday) {
            $rules[] = [$ege->id, $weekday, 'early', 2];
            $rules[] = [$ege->id, $weekday, 'late', 2];
        }
        foreach ([2, 4, 6] as $weekday) {
            $rules[] = [$ege->id, $weekday, 'early', 2];
        }
        // SLK (other location): early shift only, Mon–Sat, 2 people (3 on Plasmapherese days, see day_flags).
        // Not for the fixed test team, which has no SLK staff (SLK has its own test).
        if (! app()->runningUnitTests() && $slk = Location::where('code', 'SLK')->first()) {
            foreach (range(1, 6) as $weekday) {
                $rules[] = [$slk->id, $weekday, 'early', 2];
            }
        }

        foreach ($rules as [$locationId, $weekday, $group, $required]) {
            StaffingRule::updateOrCreate(
                ['location_id' => $locationId, 'weekday' => $weekday, 'shift_group' => $group],
                ['required' => $required],
            );
        }
    }
}
