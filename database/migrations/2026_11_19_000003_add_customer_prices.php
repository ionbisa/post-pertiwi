<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('member_price', 15, 2)->default(0);
            $table->decimal('reseller_price', 15, 2)->default(0);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->string('customer_tier', 20)->nullable();
        });

        DB::table('products')->whereIn('category', ['Pajamas', 'One Set'])
            ->update(['member_price' => 125000, 'reseller_price' => 140000, 'selling_price' => 185000]);
        DB::table('products')->where('category', 'Daster')
            ->update(['member_price' => 62000, 'reseller_price' => 71000, 'selling_price' => 86000]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['member_price', 'reseller_price']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('customer_tier');
        });
    }
};
