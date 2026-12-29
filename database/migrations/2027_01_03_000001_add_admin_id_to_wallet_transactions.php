<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who of Waddy put money into a wallet (AD-6), and an index: a customer's page asks for the movements of one person. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->index('user_id');
        });
        Schema::table('loyalty_point_transactions', fn (Blueprint $table) => $table->index('user_id'));
    }

    public function down(): void
    {
        Schema::table('loyalty_point_transactions', fn (Blueprint $table) => $table->dropIndex(['user_id']));
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
            $table->dropColumn('admin_id');
        });
    }
};
