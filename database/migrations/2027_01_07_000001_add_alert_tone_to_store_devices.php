<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The new-order sound chosen on a phone; null for app builds that cannot ring while closed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_devices', function (Blueprint $table) {
            $table->string('alert_tone', 16)->nullable()->after('language');
        });
    }

    public function down(): void
    {
        Schema::table('store_devices', function (Blueprint $table) {
            $table->dropColumn('alert_tone');
        });
    }
};
