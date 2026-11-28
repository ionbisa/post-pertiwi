<?php

namespace Database\Seeders;

use App\Models\Member;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new \RuntimeException('Demo hanya boleh dijalankan di lingkungan local.');
        }
        if (! User::exists()) {
            throw new \RuntimeException('Buat akun owner terlebih dahulu.');
        }
        $this->call(DatabaseSeeder::class);
        foreach ([['PF-PJ-02-M001-HJA-AS', 'Pajamas Floral Blue', 'Biru', 'All Size'], ['PF-PJ-02-M001-HJA-BS', 'Pajamas Floral Blue', 'Biru', 'Big Size'], ['PF-PJ-02-M001-CRM-AS', 'Pajamas Floral Cream', 'Cream', 'All Size']] as [$sku,$name,$color,$size]) {
            Product::firstOrCreate(['sku' => $sku], ['name' => $name, 'category' => 'Pajamas', 'supplier' => 'Citra', 'color' => $color, 'size' => $size, 'selling_price' => 185000]);
        }
        $m = Member::firstOrCreate(['name' => 'Member Contoh'], ['notes' => 'DATA DEMO — bukan data operasional asli']);
        StockLocation::firstOrCreate(['member_id' => $m->id], ['name' => 'Titipan Member Contoh', 'type' => 'consignment']);
    }
}
