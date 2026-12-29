<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who of Waddy gave a customer XP (AD-7). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('xp_transactions', fn (Blueprint $table) => $table->unsignedBigInteger('admin_id')->nullable());
    }

    public function down(): void
    {
        Schema::table('xp_transactions', fn (Blueprint $table) => $table->dropColumn('admin_id'));
    }
};
