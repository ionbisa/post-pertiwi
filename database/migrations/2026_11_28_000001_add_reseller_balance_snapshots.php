<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->decimal('reseller_total_due_snapshot', 15, 2)->nullable();
            $table->decimal('reseller_total_paid_snapshot', 15, 2)->nullable();
            $table->decimal('reseller_balance_snapshot', 15, 2)->nullable();
            $table->boolean('reseller_fully_settled_snapshot')->nullable();
        });

        Schema::table('reseller_payments', function (Blueprint $table) {
            $table->decimal('total_due_snapshot', 15, 2)->nullable();
            $table->decimal('total_paid_snapshot', 15, 2)->nullable();
            $table->decimal('balance_snapshot', 15, 2)->nullable();
            $table->boolean('fully_settled_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reseller_payments', function (Blueprint $table) {
            $table->dropColumn(['total_due_snapshot', 'total_paid_snapshot', 'balance_snapshot', 'fully_settled_snapshot']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['reseller_total_due_snapshot', 'reseller_total_paid_snapshot', 'reseller_balance_snapshot', 'reseller_fully_settled_snapshot']);
        });
    }
};
