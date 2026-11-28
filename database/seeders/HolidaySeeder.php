<?php

namespace Database\Seeders;

use App\Models\Holiday;
use Illuminate\Database\Seeder;

/**
 * German nationwide public holidays (calculated per year, Easter-based ones included).
 * State-specific ones are added by the admin on the Dienstcodes page.
 */
class HolidaySeeder extends Seeder
{
    public function run(): void
    {
        // the tests use 2026/2027; real installations get last year up to four years ahead
        $years = app()->runningUnitTests() ? [2026, 2027] : range((int) now()->year - 1, (int) now()->year + 4);
        foreach ($years as $year) {
            \App\Support\GermanHolidays::ensure($year);
        }
    }
}
