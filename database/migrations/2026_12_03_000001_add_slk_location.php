<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SLK: a second dialysis at another location – early shift only, Mon–Sat, 2 people
 * (3 on Plasmapherese days). Two regular staff work there ("Immer in SLK"); a few others
 * who know the place can stand in ("Kann in SLK arbeiten").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('can_work_slk')->default(false)->after('can_do_pd');
            $table->boolean('slk_only')->default(false)->after('can_work_slk');
        });

        Schema::create('day_flags', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->boolean('plasmapheresis')->default(false); // SLK needs a 3rd person that day
            $table->timestamps();
        });

        // existing installations get SLK here; a fresh install gets it from the seeders
        if (! DB::table('locations')->where('code', 'MAIN')->exists()) {
            return;
        }

        $now = now();
        $slk = DB::table('locations')->where('code', 'SLK')->value('id')
            ?? DB::table('locations')->insertGetId(['code' => 'SLK', 'name' => 'SLK', 'created_at' => $now, 'updated_at' => $now]);

        if (! DB::table('shift_codes')->where('code', 'SLK')->exists()) {
            $sort = (int) DB::table('shift_codes')->where('code', 'SEG')->value('sort');
            DB::table('shift_codes')->where('sort', '>', $sort)->increment('sort');
            DB::table('shift_codes')->insert([
                'code' => 'SLK', 'label' => 'Früh – SLK', 'color' => '#155E75', 'group' => 'early', 'location_id' => $slk,
                'starts_at' => '06:00', 'ends_at' => '14:20', 'hours' => 8, 'counts_as_work' => true, 'is_vacation' => false,
                'confidential' => false, 'active' => true, 'sort' => $sort + 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        foreach (range(1, 6) as $weekday) {
            DB::table('staffing_rules')->updateOrInsert(
                ['location_id' => $slk, 'weekday' => $weekday, 'shift_group' => 'early'],
                ['required' => 2, 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        $slk = DB::table('locations')->where('code', 'SLK')->value('id');
        if ($slk) {
            DB::table('staffing_rules')->where('location_id', $slk)->delete();
            DB::table('shift_codes')->where('code', 'SLK')->delete();
            DB::table('locations')->where('id', $slk)->delete();
        }
        Schema::dropIfExists('day_flags');
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['can_work_slk', 'slk_only']);
        });
    }
};
