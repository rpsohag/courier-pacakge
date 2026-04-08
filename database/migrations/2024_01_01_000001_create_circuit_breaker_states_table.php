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
        Schema::create('circuit_breaker_states', function (Blueprint $table) {
            $table->id();
            $table->string('service')->unique();
            $table->enum('state', ['closed', 'open', 'half_open'])->default('closed');
            $table->timestamp('opened_at')->nullable();
            $table->integer('timeout')->default(60);
            $table->timestamps();

            $table->index('state');
            $table->index('opened_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('circuit_breaker_states');
    }
};
