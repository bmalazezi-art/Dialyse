<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            // whom / which day the change is about, and why (translation key + parameters)
            $table->foreignId('employee_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->date('subject_date')->nullable()->after('employee_id');
            $table->string('reason', 40)->nullable()->after('description');
            $table->json('reason_params')->nullable()->after('reason');
            $table->index('subject_date');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['subject_date']);
            $table->dropConstrainedForeignId('employee_id');
            $table->dropColumn(['subject_date', 'reason', 'reason_params']);
        });
    }
};
