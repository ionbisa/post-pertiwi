<?php

namespace Database\Seeders;

use App\Models\StockLocation;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        StockLocation::firstOrCreate(['type' => 'warehouse'], ['name' => 'Gudang Utama']);
        StockLocation::firstOrCreate(['type' => 'quarantine'], ['name' => 'Karantina Retur']);
    }
}
