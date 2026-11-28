<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The ground floor is called "EG" on the ward (the internal code stays EGE). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('locations')->where('code', 'EGE')->update(['name' => 'EG (Erdgeschoss)']);
        DB::table('locations')->where('code', 'MAIN')->update(['name' => 'Station (OG)']);
    }

    public function down(): void
    {
        DB::table('locations')->where('code', 'EGE')->update(['name' => 'EGE (Erdgeschoss)']);
        DB::table('locations')->where('code', 'MAIN')->update(['name' => 'Station']);
    }
};
