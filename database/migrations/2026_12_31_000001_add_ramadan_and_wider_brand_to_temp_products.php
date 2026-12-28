<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RD-7: with product approval on, saving a product from the dashboard failed:
 * the table of waiting products had no Ramadan tick, and its brand number
 * stopped at 127. Empty means "not asked", so approving leaves the tick alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('temp_products', 'is_ramadan_featured')) {
            Schema::table('temp_products', function (Blueprint $table) {
                $table->boolean('is_ramadan_featured')->nullable();
            });
        }
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE temp_products MODIFY brand_id BIGINT UNSIGNED NOT NULL DEFAULT 0');
        }
    }

    public function down(): void
    {
        // brand_id stays wide: making it small again would lose brand numbers.
        if (Schema::hasColumn('temp_products', 'is_ramadan_featured')) {
            Schema::table('temp_products', fn (Blueprint $table) => $table->dropColumn('is_ramadan_featured'));
        }
    }
};
