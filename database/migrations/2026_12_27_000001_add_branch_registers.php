<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['users', 'members', 'stock_locations', 'documents', 'reseller_agreements', 'reseller_payments'];

    public function up(): void
    {
        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100)->unique();
        });
        DB::table('branches')->insert(['id' => 1, 'name' => 'Cabang Utama']);
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->foreignId('branch_id')->default(1)->constrained('branches'));
        }
        Schema::create('register_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('operator');
            $t->string('shift', 10);
            $t->date('work_date')->index();
            $t->unsignedBigInteger('active_user')->nullable()->unique();
            $t->string('session_hash', 64);
            $t->dateTime('started_at');
            $t->dateTime('ended_at')->nullable();
            $t->dateTime('last_seen');
            $t->boolean('overtime')->default(false);
            $t->decimal('deposited', 18, 2)->nullable();
            $t->dateTime('reported_at')->nullable();
            $t->text('notes')->nullable();
        });
        foreach (['documents', 'reseller_payments'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->foreignId('register_session_id')->nullable()->constrained());
        }
        Schema::table('documents', fn (Blueprint $t) => $t->string('payment_method', 16)->nullable());
    }

    public function down(): void
    {
        Schema::table('documents', fn (Blueprint $t) => $t->dropColumn('payment_method'));
        foreach (['documents', 'reseller_payments'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('register_session_id'));
        }
        Schema::dropIfExists('register_sessions');
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('branch_id'));
        }
        Schema::dropIfExists('branches');
    }
};
