<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What two tips on the store's Home stand on (RD-7): what customers searched for, and when a product ran out. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_searches', function (Blueprint $table) {
            $table->id();
            $table->char('who', 40); // a scrambled code, no account number; rows go after two weeks
            $table->string('words', 100);
            $table->string('zones', 100); // ",1,2,"
            $table->unsignedBigInteger('module_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable(); // searched inside this store
            $table->timestamps();
            $table->index(['who', 'updated_at']);
            $table->index(['module_id', 'updated_at']);
            $table->index(['store_id', 'updated_at']);
            $table->index('updated_at');
        });
        Schema::create('item_run_outs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('item_id');
            $table->date('day');
            $table->timestamp('created_at')->nullable();
            $table->unique(['item_id', 'day']);
            $table->index(['store_id', 'day']);
        });
        Schema::create('store_skipped_tips', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('tip', 120);
            $table->timestamps();
            $table->unique(['store_id', 'tip']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_skipped_tips');
        Schema::dropIfExists('item_run_outs');
        Schema::dropIfExists('customer_searches');
    }
};
