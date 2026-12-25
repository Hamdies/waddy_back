<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Price and stock files a grocer's till system exports every couple of hours
 * (see App\Services\StoreFeedService).
 *
 * - store_feeds: one per store, with the rules agreed with that grocer.
 * - store_feed_files: every file received, what it did, and why it was held.
 * - store_feed_products: one row per barcode ever seen, and the listing it
 *   updates. The barcode lives here, not on items: it is this grocer's name
 *   for the product.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_feeds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id')->unique();
            // "Store No" in the file; rows for other branches are skipped.
            $table->string('external_store_no', 50)->nullable();
            // off | test (report only) | live
            $table->string('mode', 10)->default('test');
            // quantity | yes_no
            $table->string('stock_type', 10)->default('quantity');
            // Stock to set when the file only says "available".
            $table->unsignedInteger('yes_stock')->default(10);
            // This many or fewer left is shown as out of stock.
            $table->unsignedInteger('stock_buffer')->default(2);
            // When the grocer rings our orders up: packing | pickup | end_of_day
            $table->string('till_timing', 20)->default('packing');
            // True only once confirmed: a product missing from the file then means none left.
            $table->boolean('is_full_list')->default(false);
            $table->unsignedInteger('max_price_change')->default(50);
            $table->unsignedInteger('last_row_count')->nullable();
            $table->timestamp('last_snapshot_at')->nullable();
            $table->timestamps();
        });

        Schema::create('store_feed_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_feed_id');
            $table->string('source', 10)->default('upload');
            $table->string('original_name');
            $table->string('path');
            $table->string('sha256', 64);
            // When the grocer's system made the file.
            $table->timestamp('snapshot_at')->nullable();
            // queued | tested | applied | held | rejected | ignored | failed
            $table->string('status', 10)->default('queued');
            $table->string('message', 500)->nullable();
            $table->json('counts')->nullable();
            $table->longText('report')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['store_feed_id', 'id']);
        });

        Schema::create('store_feed_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_feed_id');
            $table->string('barcode', 32);
            $table->string('name')->nullable();
            $table->unsignedBigInteger('item_id')->nullable();
            // Chosen for a product the store does not list yet; the next live file adds it.
            $table->unsignedBigInteger('catalog_product_id')->nullable();
            $table->boolean('ignored')->default(false);
            $table->decimal('last_price', 24, 3)->nullable();
            $table->integer('last_stock')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['store_feed_id', 'barcode']);
            $table->unique(['store_feed_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_feed_products');
        Schema::dropIfExists('store_feed_files');
        Schema::dropIfExists('store_feeds');
    }
};
