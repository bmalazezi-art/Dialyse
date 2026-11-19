<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift_codes', function (Blueprint $table) {
            // Codes bound to a location, e.g. VEG / SEG = early / late in EGE (ground floor).
            $table->foreignId('location_id')->nullable()->after('group')->constrained()->nullOnDelete();
        });

        // "davon bezahlt": overtime hours paid out for a month; reduces the new balance.
        Schema::create('overtime_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('hours', 6, 2);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'year', 'month']);
        });

        Schema::table('monthly_balances', function (Blueprint $table) {
            $table->decimal('paid_hours', 6, 2)->default(0)->after('actual_hours');
        });
    }

    public function down(): void
    {
        Schema::table('monthly_balances', fn (Blueprint $table) => $table->dropColumn('paid_hours'));
        Schema::dropIfExists('overtime_payouts');
        Schema::table('shift_codes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('location_id');
        });
    }
};
