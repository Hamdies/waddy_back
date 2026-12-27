<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** RD-3: the barcode a store scanned when it added a product, so scanning it again finds the product. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('items', 'barcode')) {
            return;
        }
        Schema::table('items', function (Blueprint $table) {
            $table->string('barcode', 32)->nullable();
            $table->index(['store_id', 'barcode'], 'idx_items_store_barcode');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('items', 'barcode')) {
            return;
        }
        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex('idx_items_store_barcode');
            $table->dropColumn('barcode');
        });
    }
};
