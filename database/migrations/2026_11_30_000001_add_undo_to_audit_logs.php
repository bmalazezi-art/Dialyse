<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Undo in the roster: cell changes made in one step (e.g. a swap = 2 cells) share a batch id,
 * and undone changes are marked so the next undo goes one step further back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('batch', 36)->nullable()->index();
            $table->timestamp('undone_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['batch']);
            $table->dropColumn(['batch', 'undone_at']);
        });
    }
};
