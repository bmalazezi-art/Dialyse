<?php

use App\Support\GermanHolidays;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Nationwide holidays with their German names, and the next years filled in. */
return new class extends Migration
{
    public function up(): void
    {
        $german = [
            'New Year' => 'Neujahr', 'Good Friday' => 'Karfreitag', 'Easter Monday' => 'Ostermontag',
            'Labour Day' => 'Tag der Arbeit', 'Ascension Day' => 'Christi Himmelfahrt', 'Whit Monday' => 'Pfingstmontag',
            'German Unity Day' => 'Tag der Deutschen Einheit', 'Christmas Day' => '1. Weihnachtstag', 'Boxing Day' => '2. Weihnachtstag',
        ];
        foreach ($german as $english => $name) {
            DB::table('holidays')->where('name', $english)->update(['name' => $name]);
        }

        // existing installations: nationwide holidays from last year to four years ahead
        if (DB::table('locations')->exists()) {
            $year = (int) now()->year;
            foreach (range($year - 1, $year + 4) as $y) {
                GermanHolidays::ensure($y);
            }
        }
    }

    public function down(): void
    {
        // names stay German; nothing to undo
    }
};
