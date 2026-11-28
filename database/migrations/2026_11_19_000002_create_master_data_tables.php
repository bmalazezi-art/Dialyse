<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique(); // MAIN, EGE
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('role', 20)->default('nurse'); // nurse | trainee
            $table->unsignedTinyInteger('employment_pct')->default(100);
            $table->boolean('is_core')->default(false); // one of the key experienced staff
            $table->boolean('can_work_ege')->default(false);
            $table->decimal('vacation_days_per_year', 4, 1)->default(30);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('shift_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 5)->unique();
            $table->string('label');
            $table->string('color', 7); // #RRGGBB
            $table->string('group', 20); // early | late | off | absence | training | office
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            $table->decimal('hours', 4, 2)->default(0);
            $table->boolean('counts_as_work')->default(true);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('staffing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // ISO 1 = Monday … 7 = Sunday
            $table->string('shift_group', 20); // early | late
            $table->unsignedTinyInteger('required');
            $table->timestamps();
            $table->unique(['location_id', 'weekday', 'shift_group']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('staffing_rules');
        Schema::dropIfExists('shift_codes');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('locations');
    }
};
