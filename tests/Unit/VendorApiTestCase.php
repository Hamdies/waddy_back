<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Two stores on an in-memory database (never the local MySQL), for calling the
 * store app's API through its real routes and login check.
 */
abstract class VendorApiTestCase extends TestCase
{
    protected const TABLES = [
        'storages' => 'data_type data_id key value',
        'translations' => 'translationable_type translationable_id locale key value',
        'business_settings' => 'key value',
        'cache' => 'key value expiration',
        'addon_settings' => 'key_name live_values test_values settings_type mode is_active additional_data',
        'data_settings' => 'key value type',
        'notification_settings' => 'key type title mail_status sms_status push_notification_status',
        'store_notification_settings' => 'store_id key mail_status sms_status push_notification_status',
        'modules' => 'module_name module_type status',
        'vendors' => 'f_name l_name email phone image auth_token status firebase_token last_active_at',
        'vendor_employees' => 'vendor_id store_id auth_token status last_active_at image',
        'stores' => 'name vendor_id module_id zone_id status item_section store_business_model self_delivery_system sub_self_delivery logo email phone package_id slug delivery_time schedule_order',
        'store_configs' => 'store_id minimum_stock_for_warning',
        'store_feeds' => 'store_id mode',
        'store_feed_products' => 'store_feed_id barcode item_id',
        'zones' => 'name status',
        'items' => 'name description store_id module_id category_id category_ids unit_id price stock variations food_variations add_ons attributes choice_options discount discount_type image images status is_approved organic recommended slug tax tax_type veg available_time_starts available_time_ends available_again_at unavailable_since maximum_cart_quantity is_halal catalog_product_id barcode',
        'temp_products' => 'item_id name store_id module_id category_id category_ids image images variations food_variations add_ons attributes choice_options price discount discount_type tax tax_type is_rejected tag_ids nutrition_ids allergy_ids generic_ids unit_id status',
        'carts' => 'item_id item_type',
        'taxables' => 'taxable_type taxable_id system_tax_setup_id tax_id',
        'tags' => 'tag', 'item_tag' => 'item_id tag_id',
        'nutritions' => 'nutrition', 'item_nutrition' => 'item_id nutrition_id',
        'allergies' => 'allergy', 'allergy_item' => 'item_id allergy_id',
        'generic_names' => 'generic_name', 'generic_name_item' => 'item_id generic_name_id',
        'store_schedule' => 'store_id day opening_time closing_time',
        'item_generic_names' => 'item_id generic_name_id',
        'flash_sales' => 'title is_publish start_date end_date', 'flash_sale_items' => 'flash_sale_id item_id status stock available_stock price discount discount_type',
        'discounts' => 'store_id discount min_purchase max_discount start_date end_date start_time end_time',
        'pharmacy_item_details' => 'item_id temp_product_id common_condition_id is_basic is_prescription_required',
        'ecommerce_item_details' => 'item_id temp_product_id brand_id',
        'taxes' => 'name tax_rate',
        'xp_settings' => 'key value',
        'store_category_settings' => 'store_id category_id priority sort hidden schedule',
        'units' => 'unit', 'categories' => 'name parent_id position status image store_id module_id priority slug featured',
        'reviews' => 'item_id user_id order_id store_id rating comment reply replied_at review_id status',
        'add_ons' => 'name price store_id status addon_category_id',
        'banners' => 'title type image data status zone_id module_id default_link created_by',
        'advertisements' => 'store_id title description status start_date end_date priority module_id cover_image profile_image video_attachment pause_note cancellation_note add_type module_type is_rating_active is_review_active is_updated created_by_id created_by_type is_paid',
        'coupons' => 'title code store_id created_by data customer_id',
        'delivery_men' => 'f_name l_name email phone password store_id status auth_token fcm_token image identity_image identity_number identity_type vehicle_id zone_id type',
        'user_infos' => 'deliveryman_id vendor_id user_id f_name l_name phone image',
        'disbursement_withdrawal_methods' => 'store_id is_default method_name',
        'store_subscriptions' => 'store_id package_id status is_canceled canceled_by is_trial expiry_date self_delivery mobile_app max_product max_order',
        'subscription_packages' => 'package_name price status max_product module_type',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
            'cache.default' => 'array',
        ]);
        Storage::fake('public');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        foreach (self::TABLES as $name => $columns) {
            Schema::create($name, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    // Numbers must compare as numbers, as they do in MySQL.
                    in_array($column, ['stock', 'status', 'is_approved', 'category_id', 'parent_id', 'position'], true)
                        ? $t->integer($column)->nullable() : $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }

        DB::table('business_settings')->insert([
            // Stops the once-a-day plan check from running inside these requests.
            ['key' => 'check_daily_subscription_validity_check', 'value' => date('Y-m-d')],
            ['key' => 'product_approval', 'value' => '0'],
        ]);
        DB::table('modules')->insert(['id' => 1, 'module_name' => 'Grocery', 'module_type' => 'grocery', 'status' => 1]);
        DB::table('zones')->insert(['id' => 1, 'name' => 'Z', 'status' => 1]);
        DB::table('subscription_packages')->insert(['id' => 1, 'package_name' => 'P', 'price' => 10, 'status' => 1, 'max_product' => 'unlimited']);
        DB::table('subscription_packages')->insert(['id' => 2, 'package_name' => 'P2', 'price' => 20, 'status' => 1, 'max_product' => 'unlimited']);
        foreach ([1, 2] as $id) {
            $this->seedStore($id);
        }
    }

    protected function seedStore(int $id): void
    {
        $row = fn (string $table, array $values) => DB::table($table)->insert(['id' => $id, 'created_at' => now(), 'updated_at' => now()] + $values);
        $json = ['variations' => '[]', 'food_variations' => '[]', 'add_ons' => '[]', 'attributes' => '[]', 'choice_options' => '[]', 'images' => '[]', 'category_ids' => '[]'];

        $row('vendors', ['f_name' => "V$id", 'email' => "v$id@x.test", 'phone' => "+20100000000$id", 'auth_token' => "tok$id", 'status' => 1, 'last_active_at' => now()]);
        $row('stores', ['name' => "S$id", 'vendor_id' => $id, 'module_id' => 1, 'zone_id' => 1, 'status' => 1, 'item_section' => 1, 'self_delivery_system' => 1, 'delivery_time' => '10-20 min', 'store_business_model' => 'subscription', 'package_id' => 1]);
        $row('items', $json + ['name' => "I$id", 'store_id' => $id, 'module_id' => 1, 'category_id' => 1, 'price' => 50, 'stock' => 7, 'discount' => 0, 'discount_type' => 'percent', 'tax' => 0, 'tax_type' => 'percent', 'status' => 1, 'is_approved' => 1, 'organic' => 0, 'recommended' => 0, 'slug' => "i$id"]);
        $row('temp_products', $json + ['item_id' => $id, 'name' => "T$id", 'store_id' => $id, 'module_id' => 1, 'category_id' => 1, 'price' => 50, 'discount' => 0, 'discount_type' => 'percent', 'tax' => 0, 'tax_type' => 'percent', 'is_rejected' => 0, 'tag_ids' => '[]', 'nutrition_ids' => '[]', 'allergy_ids' => '[]', 'generic_ids' => '[]']);
        $row('reviews', ['item_id' => $id, 'order_id' => $id, 'rating' => 5, 'review_id' => "$id", 'status' => 1]);
        $row('add_ons', ['name' => "A$id", 'price' => 5, 'store_id' => $id, 'status' => 1]);
        $row('banners', ['title' => "B$id", 'data' => $id, 'created_by' => 'store', 'status' => 1, 'zone_id' => 1]);
        $row('advertisements', ['store_id' => $id, 'title' => "Ad$id", 'status' => 'approved', 'priority' => $id, 'module_id' => 1, 'add_type' => 'store_promotion', 'cover_image' => "lc1-c$id.png", 'profile_image' => "lc1-p$id.png", 'start_date' => now(), 'end_date' => now()->addDay()]);
        $row('coupons', ['title' => "C$id", 'code' => "C$id", 'store_id' => $id, 'created_by' => 'vendor', 'data' => '[]', 'customer_id' => '["all"]']);
        $row('delivery_men', ['f_name' => "D$id", 'email' => "d$id@x.test", 'phone' => "+20110000000$id", 'password' => 'x', 'store_id' => $id, 'status' => 1, 'auth_token' => "dm$id", 'identity_image' => '[]']);
        $row('disbursement_withdrawal_methods', ['store_id' => $id, 'is_default' => 0, 'method_name' => "M$id"]);
        $row('store_subscriptions', ['store_id' => $id, 'package_id' => 1, 'status' => 1, 'is_canceled' => 0, 'is_trial' => 0, 'self_delivery' => 1, 'mobile_app' => 1, 'max_product' => 'unlimited', 'max_order' => 'unlimited', 'expiry_date' => now()->addMonth()->toDateString()]);
    }

    protected static function text(string $name): string
    {
        return json_encode([
            ['locale' => 'en', 'key' => 'name', 'value' => $name],
            ['locale' => 'en', 'key' => 'description', 'value' => 'd'],
        ]);
    }

    protected function callAs(?string $token, string $method, string $path, array $input = [], string $type = 'owner')
    {
        $headers = ['vendorType' => $type] + ($token ? ['Authorization' => "Bearer $token"] : []);
        $url = "/api/v1/vendor/$path";
        if ($method === 'GET' && $input) {
            [$url, $input] = [$url . '?' . http_build_query($input), []];
        }

        return $this->withHeaders($headers)->json($method, $url, $input);
    }
}
