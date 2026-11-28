<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Fixed days off every week ("feste freie Tage"), ISO weekdays: 1 = Monday … 7 = Sunday.
            $table->json('free_weekdays')->nullable()->after('can_do_pd');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('free_weekdays');
        });
    }
};
