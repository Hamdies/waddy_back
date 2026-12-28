<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who of Waddy booked it (AD-4). withdraw_requests has the column already. */
return new class extends Migration
{
    private const TABLES = ['account_transactions', 'provide_d_m_earnings', 'disbursement_details'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (!Schema::hasColumn($name, 'admin_id')) {
                Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('admin_id')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasColumn($name, 'admin_id')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn('admin_id'));
            }
        }
    }
};
