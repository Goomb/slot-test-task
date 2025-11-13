<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('slot_id')->constrained()->cascadeOnDelete();
            $table->string('idempotency_key')->unique();
            $table->enum('status', ['held', 'confirmed', 'cancelled'])->default('held');
            $table->string('user_email');
            $table->timestamp('expires_at');
            $table->timestamps();
            
            $table->index(['status', 'expires_at']);
            $table->index('idempotency_key');
            $table->index('slot_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('holds');
    }
};
