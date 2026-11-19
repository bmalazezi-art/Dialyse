<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift_codes', function (Blueprint $table) {
            // Health-related codes (e.g. K = sick): only the admin sees them; everyone else sees "absent".
            $table->boolean('confidential')->default(false)->after('is_vacation');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('invited_at')->nullable()->after('locale');
            // set when the person chose their own password via the invitation / reset link
            $table->timestamp('activated_at')->nullable()->after('invited_at');
        });
    }

    public function down(): void
    {
        Schema::table('shift_codes', fn (Blueprint $table) => $table->dropColumn('confidential'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['invited_at', 'activated_at']));
    }
};
