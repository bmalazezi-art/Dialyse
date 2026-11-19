<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Overtime balance (hours) carried in from the paper roster, used as "Saldo alt" of the first month.
            $table->decimal('opening_balance', 6, 2)->default(0)->after('vacation_days_per_year');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('opening_balance');
        });
    }
};
