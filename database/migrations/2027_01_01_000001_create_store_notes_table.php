<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Notes of Waddy's people on a store's page in the admin (AD-5). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id')->index();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->text('words');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_notes');
    }
};
