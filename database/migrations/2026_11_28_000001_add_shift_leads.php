<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Schichtleitung (shift lead): every early / late shift has exactly one lead.
 * employees.can_lead – may be chosen as lead (starts as "all core nurses");
 * roster_entries.is_lead – this person leads the shift; lead_manual – chosen by the admin, kept when re-planning.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('can_lead')->default(false)->after('is_core');
        });
        DB::table('employees')->where('is_core', true)->where('role', 'nurse')->update(['can_lead' => true]);

        Schema::table('roster_entries', function (Blueprint $table) {
            $table->boolean('is_lead')->default(false)->after('locked');
            $table->boolean('lead_manual')->default(false)->after('is_lead');
        });
    }

    public function down(): void
    {
        Schema::table('roster_entries', function (Blueprint $table) {
            $table->dropColumn(['is_lead', 'lead_manual']);
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('can_lead');
        });
    }
};
