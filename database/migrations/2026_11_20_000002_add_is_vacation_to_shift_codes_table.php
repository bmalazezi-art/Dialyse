<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift_codes', function (Blueprint $table) {
            // Days with this code are deducted from the remaining vacation (Resturlaub).
            $table->boolean('is_vacation')->default(false)->after('counts_as_work');
        });
    }

    public function down(): void
    {
        Schema::table('shift_codes', function (Blueprint $table) {
            $table->dropColumn('is_vacation');
        });
    }
};
