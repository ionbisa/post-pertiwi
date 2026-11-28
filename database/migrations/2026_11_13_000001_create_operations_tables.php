<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone', 30)->nullable();
            $t->text('address')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('sku', 100)->unique();
            $t->string('category', 30);
            $t->string('supplier', 100);
            $t->string('name', 150);
            $t->string('color', 60);
            $t->string('size', 30);
            $t->decimal('selling_price', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('stock_locations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('type', 30);
            $t->foreignId('member_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('stock_balances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('stock_location_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('quantity')->default(0);
            $t->unique(['product_id', 'stock_location_id']);
        });
        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->uuid('request_key')->unique();
            $t->string('number')->unique();
            $t->string('type', 30)->index();
            $t->date('occurred_at')->index();
            $t->string('channel', 30)->nullable();
            $t->foreignId('member_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('customer', 150)->nullable();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('document_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('document_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('stock_location_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('quantity');
            $t->decimal('unit_price', 15, 2)->default(0);
            $t->foreignId('original_item_id')->nullable()->constrained('document_items')->restrictOnDelete();
            $t->string('condition', 30)->nullable();
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('document_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('stock_location_id')->constrained()->restrictOnDelete();
            $t->integer('quantity');
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['stock_movements', 'document_items', 'documents', 'stock_balances', 'stock_locations', 'products', 'members'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
