<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('cashier_shift', 20)->nullable()->index();
        });

        Schema::table('reseller_payments', function (Blueprint $table) {
            $table->string('cashier_shift', 20)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('reseller_payments', function (Blueprint $table) {
            $table->dropColumn('cashier_shift');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('cashier_shift');
        });
    }
};
