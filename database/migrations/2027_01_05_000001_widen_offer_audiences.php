<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Coupons and cashback keep who they are for as a list of numbers in one text: 255 letters ended at about 27
 * customers. A banner that opens a web page was always shown in every zone, whatever zone was chosen for it:
 * no zone now says so, and a chosen zone counts. Coupon pages look orders up by code.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE coupons MODIFY customer_id VARCHAR(4000) NULL DEFAULT '[\"all\"]', MODIFY data VARCHAR(4000) NULL");
        DB::statement("ALTER TABLE cash_backs MODIFY customer_id VARCHAR(4000) NULL DEFAULT '[\"all\"]'");
        DB::statement('ALTER TABLE banners MODIFY zone_id BIGINT UNSIGNED NULL');
        DB::table('banners')->where('created_by', 'admin')->where('type', 'default')->update(['zone_id' => null]);
        if (!DB::select("SHOW INDEX FROM orders WHERE Key_name = 'orders_coupon_code_index'")) {
            DB::statement('ALTER TABLE orders ADD INDEX orders_coupon_code_index (coupon_code)');
        }
    }

    public function down(): void
    {
        // The wider columns hold everything the narrow ones did, and the zones are not known any more.
        if (DB::select("SHOW INDEX FROM orders WHERE Key_name = 'orders_coupon_code_index'")) {
            DB::statement('ALTER TABLE orders DROP INDEX orders_coupon_code_index');
        }
    }
};
