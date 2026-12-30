<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who changed which setting, from what to what (AD-8). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('setting_changes')) {
            return;
        }
        Schema::create('setting_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('key', 80)->index();
            $table->text('old')->nullable();
            $table->text('new')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setting_changes');
    }
};
