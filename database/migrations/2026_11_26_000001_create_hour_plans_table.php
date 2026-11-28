<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hour plans ("Stunden abbauen"): for N months starting with a month, a person either works
 * a fixed number of hours less (mode "reduce") or only a fixed number of hours (mode "limit").
 * The planner uses it when generating; SOLL stays the same, so the balance goes down.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hour_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('start_year');
            $table->unsignedTinyInteger('start_month');
            $table->unsignedTinyInteger('months');
            $table->string('mode', 10); // reduce | limit
            $table->decimal('hours', 6, 2); // reduce: hours less per month; limit: hours per month
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'start_year', 'start_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hour_plans');
    }
};
