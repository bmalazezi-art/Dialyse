<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Fixed office days every week ("feste Bürotage"), ISO weekdays: 1 = Monday … 7 = Sunday.
            $table->json('office_weekdays')->nullable()->after('free_weekdays');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('office_weekdays');
        });
    }
};
