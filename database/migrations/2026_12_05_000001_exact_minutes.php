<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Minutes must not get lost: 20 minutes are 0.333… h. Extra hours are stored with 6 decimals
 * (about 1/100 second), saved balances with 4 – so late arrivals / longer stays add up exactly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roster_entries', function (Blueprint $table) {
            $table->decimal('extra_hours', 9, 6)->default(0)->change();
        });
        Schema::table('monthly_balances', function (Blueprint $table) {
            $table->decimal('actual_hours', 10, 4)->default(0)->change();
            $table->decimal('balance_prev', 10, 4)->default(0)->change();
            $table->decimal('balance_new', 10, 4)->default(0)->change();
            $table->decimal('paid_hours', 10, 4)->default(0)->change();
        });
        Schema::table('overtime_payouts', function (Blueprint $table) {
            $table->decimal('hours', 10, 4)->change();
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->decimal('opening_balance', 10, 4)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('roster_entries', function (Blueprint $table) {
            $table->decimal('extra_hours', 5, 2)->default(0)->change();
        });
    }
};
