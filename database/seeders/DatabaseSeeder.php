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
            UserAndEmployeeSeeder::class,
        ]);

        // Demo rosters for local development (tests create their own data).
        if (! app()->runningUnitTests()) {
            $this->call(DemoRosterSeeder::class);
        }
    }
}
