<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Stundenkonto": SOLL and Saldo alt can be set by hand per person and month (null = calculated).
 * "Link für Mitarbeiter": a secret link that shows the published plan read-only, without logging in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('balance_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('target', 10, 4)->nullable();       // SOLL by hand
            $table->decimal('balance_prev', 10, 4)->nullable(); // Saldo alt by hand
            $table->string('note', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'year', 'month']);
        });

        Schema::create('roster_share_links', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roster_share_links');
        Schema::dropIfExists('balance_adjustments');
    }
};
