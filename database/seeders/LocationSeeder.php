<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        Location::updateOrCreate(['code' => 'MAIN'], ['name' => 'Main unit']);
        Location::updateOrCreate(['code' => 'EGE'], ['name' => 'EGE (ground floor)']);
    }
}
