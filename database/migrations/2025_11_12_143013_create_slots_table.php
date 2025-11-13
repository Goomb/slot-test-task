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
        Schema::create('slots', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('capacity')->default(1);
            $table->integer('remaining_capacity')->default(0);
            $table->timestamp('start_time');
            $table->timestamp('end_time');
            $table->timestamps();

            $table->index('start_time');
            $table->index('remaining_capacity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('slots');
    }
};
