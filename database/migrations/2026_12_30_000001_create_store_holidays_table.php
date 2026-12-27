<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** RD-6: days a store is closed. The scheduler closes it on the first and opens it after the last. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_holidays', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->date('first_day');
            $table->date('last_day');
            $table->timestamp('closed_at')->nullable(); // when the scheduler acted on it, so it does so once
            $table->timestamps();
            $table->index(['store_id', 'last_day'], 'idx_store_holidays_store_last_day');
            $table->index('last_day', 'idx_store_holidays_last_day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_holidays');
    }
};
