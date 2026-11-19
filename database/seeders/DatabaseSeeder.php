<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            LocationSeeder::class,
            ShiftCodeSeeder::class,
            StaffingRuleSeeder::class,
            HolidaySeeder::class,
        ]);

        if (app()->runningUnitTests()) {
            // Tests use a fixed fictional team (stable names and percentages).
            $this->call(UserAndEmployeeSeeder::class);

            return;
        }

        // Local development: the real team + rosters filled by the planner.
        $this->call([StaffSeeder::class, PlannedRosterSeeder::class]);
    }
}
