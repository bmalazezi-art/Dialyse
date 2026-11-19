<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rosters', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 20)->default('draft'); // draft | published
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['year', 'month']);
        });

        Schema::create('roster_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('roster_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('shift_code_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('extra_hours', 5, 2)->default(0); // +/- hours on top of the shift
            $table->string('extra_reason')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('swapped_with_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->boolean('locked')->default(false); // fixed by an approved request
            $table->boolean('changed_after_publish')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
            $table->index(['roster_id', 'date']);
        });

        Schema::create('monthly_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('target_hours', 6, 2)->default(0);  // SOLL
            $table->decimal('actual_hours', 6, 2)->default(0);  // IST
            $table->decimal('balance_prev', 6, 2)->default(0);  // Saldo alt
            $table->decimal('balance_new', 6, 2)->default(0);   // Saldo neu
            $table->decimal('vacation_left', 4, 1)->default(0); // Resturlaub (days)
            $table->timestamps();
            $table->unique(['employee_id', 'year', 'month']);
        });

        Schema::create('staff_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // wish_work | wish_off | vacation | swap
            $table->date('start_date');
            $table->date('end_date');
            $table->foreignId('shift_code_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('swap_with_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->text('message')->nullable();
            $table->string('status', 20)->default('open'); // open | approved | rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('admin_comment')->nullable();
            $table->timestamps();
            $table->index(['status', 'start_date']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 50);
            $table->nullableMorphs('auditable');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('description')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('staff_requests');
        Schema::dropIfExists('monthly_balances');
        Schema::dropIfExists('roster_entries');
        Schema::dropIfExists('rosters');
    }
};
