<?php

namespace Database\Seeders;

use App\Models\Holiday;
use Illuminate\Database\Seeder;

/**
 * German nationwide public holidays. State-specific ones are added by the admin (M2).
 */
class HolidaySeeder extends Seeder
{
    public function run(): void
    {
        $holidays = [
            '2026-01-01' => 'New Year', '2026-04-03' => 'Good Friday', '2026-04-06' => 'Easter Monday',
            '2026-05-01' => 'Labour Day', '2026-05-14' => 'Ascension Day', '2026-05-25' => 'Whit Monday',
            '2026-10-03' => 'German Unity Day', '2026-12-25' => 'Christmas Day', '2026-12-26' => 'Boxing Day',
            '2027-01-01' => 'New Year', '2027-03-26' => 'Good Friday', '2027-03-29' => 'Easter Monday',
            '2027-05-01' => 'Labour Day', '2027-05-06' => 'Ascension Day', '2027-05-17' => 'Whit Monday',
            '2027-10-03' => 'German Unity Day', '2027-12-25' => 'Christmas Day', '2027-12-26' => 'Boxing Day',
        ];

        foreach ($holidays as $date => $name) {
            Holiday::updateOrCreate(['date' => $date], ['name' => $name]);
        }
    }
}
