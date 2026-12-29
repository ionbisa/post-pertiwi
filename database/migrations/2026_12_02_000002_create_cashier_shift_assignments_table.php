<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_shift_assignments', function (Blueprint $table) {
            $table->id();
            $table->date('work_date');
            $table->string('shift', 20);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('session_id', 100)->index();
            $table->timestamp('started_at');
            $table->unique(['work_date', 'shift']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_shift_assignments');
    }
};
