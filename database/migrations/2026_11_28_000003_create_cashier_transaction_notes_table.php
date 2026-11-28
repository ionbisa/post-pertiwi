<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_transaction_notes', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_type', 30);
            $table->unsignedBigInteger('transaction_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('cashier_shift', 20)->nullable();
            $table->text('note');
            $table->timestamps();
            $table->index(['transaction_type', 'transaction_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_transaction_notes');
    }
};
