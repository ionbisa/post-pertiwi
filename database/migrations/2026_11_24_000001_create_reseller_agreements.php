<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reseller_agreements', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->date('pickup_date');
            $table->date('return_due_date');
            $table->string('payment_schedule_type', 20)->default('none');
            $table->json('payment_days')->nullable();
            $table->json('payment_dates')->nullable();
            $table->unsignedTinyInteger('payment_day_of_month')->nullable();
            $table->string('payment_method', 30)->nullable();
            $table->string('return_value_handling', 20)->default('agreement');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
        });

        Schema::create('reseller_agreement_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_agreement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 15, 2);
            $table->timestamps();
            $table->unique(['reseller_agreement_id', 'product_id']);
        });

        Schema::create('reseller_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_agreement_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->date('paid_at');
            $table->decimal('amount', 15, 2);
            $table->string('method', 30);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('reseller_agreement_id')->nullable()->after('member_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reseller_agreement_id');
        });
        Schema::dropIfExists('reseller_payments');
        Schema::dropIfExists('reseller_agreement_items');
        Schema::dropIfExists('reseller_agreements');
    }
};
