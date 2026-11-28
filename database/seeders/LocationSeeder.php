<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        Location::updateOrCreate(['code' => 'MAIN'], ['name' => 'Station (OG)']);
        Location::updateOrCreate(['code' => 'EGE'], ['name' => 'EG (Erdgeschoss)']);
        Location::updateOrCreate(['code' => 'SLK'], ['name' => 'SLK']);
    }
}
