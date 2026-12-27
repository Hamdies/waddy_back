<?php

namespace Tests\Unit;

use App\Models\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** VD-5: the dashboard's downloads, and its pages for a busy store. Store 1 is signed in. */
class VendorPanelExportsTest extends VendorApiTestCase
{
    private const ORDER_COLUMNS = 'user_id store_id order_status order_type payment_method payment_status order_amount coupon_discount_amount store_discount_amount ref_bonus_amount total_tax_amount delivery_charge dm_tips confirmed schedule_at checked transaction_reference is_guest delivery_address';

    protected function setUp(): void
    {
        parent::setUp();
        Model::clearBootedModels();
        foreach (['orders' => self::ORDER_COLUMNS, 'order_details' => 'order_id discount_on_item', 'users' => 'f_name l_name phone email image', 'conversations' => 'sender_id receiver_id unread_message_count last_message_id last_message_time', 'store_wallets' => 'vendor_id pending_withdraw balance total_withdrawn', 'messages' => 'conversation_id sender_id message is_seen', 'recent_searches' => 'user_id user_type', 'currencies' => 'currency_code currency_symbol',
            'disbursement_details' => 'disbursement_id store_id delivery_man_id disbursement_amount payment_method status is_default'] as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        Schema::table('stores', fn ($t) => $t->string('reviews_section')->nullable());
        DB::table('stores')->update(['store_business_model' => 'commission', 'reviews_section' => 1]);
        DB::table('business_settings')->insert([['key' => 'footer_text', 'value' => 'F'], ['key' => 'address', 'value' => 'A']]);
        DB::table('users')->insert(['id' => 1, 'f_name' => 'Mona', 'l_name' => 'Ali', 'phone' => '+201']);
        foreach ([[1, 1, 1234.5], [2, 2, 999], [3, 1, 80]] as [$id, $store, $amount]) {
            DB::table('orders')->insert(['id' => 1000 + $id, 'store_id' => $store, 'user_id' => 1, 'order_status' => 'delivered', 'order_type' => 'delivery', 'payment_method' => 'cash_on_delivery', 'payment_status' => 'paid',
                'order_amount' => $amount, 'delivery_charge' => 15, 'total_tax_amount' => 4.5, 'dm_tips' => 0, 'coupon_discount_amount' => 10, 'store_discount_amount' => 0, 'ref_bonus_amount' => 0,
                'schedule_at' => now()->subHours($id), 'created_at' => now()->subHours($id)]);
        }
        DB::table('order_details')->insert([['order_id' => 1001, 'discount_on_item' => 2.5], ['order_id' => 1001, 'discount_on_item' => 1.25]]);
        DB::table('reviews')->update(['user_id' => 1, 'comment' => '=1+1']);
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function csv(string $path): array
    {
        $text = $this->get("/vendor-panel/$path")->assertOk()->streamedContent();

        return array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim(str_replace("\u{FEFF}", '', $text))));
    }

    public function test_orders_download_has_the_stores_orders_with_exact_amounts(): void
    {
        $rows = $this->csv('order/export-orders/csv/all/order');

        $this->assertSame(['1001', '1003'], array_column(array_slice($rows, 1), 1));
        $this->assertCount(count($rows[0]), $rows[1]);
        // customer, store, products, product discount, coupon, all discounts, tax, total
        $this->assertSame(['Mona Ali', 'S1', '1225', '3.75', '10', '10', '4.5', '1234.5'], array_slice($rows[1], 3, 8));
        $this->assertSame(['1003'], array_column(array_slice($this->csv('order/export-orders/csv/all/order?search=1003'), 1), 1));
    }

    public function test_orders_download_as_excel_opens(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'vd5');
        file_put_contents($file, $this->get('/vendor-panel/order/export-orders/excel/delivered/order')->assertOk()->streamedContent());
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($file)->getActiveSheet();
        unlink($file);

        $this->assertSame(3, $sheet->getHighestRow());
        $this->assertSame(1234.5, $sheet->getCell('K2')->getValue());
    }

    public function test_reviews_download_has_the_stores_reviews_and_no_formula(): void
    {
        $rows = $this->csv('reviews_export?export_type=csv');

        $this->assertCount(2, $rows);
        $this->assertSame(['1', '1', 'I1', '1', 'Mona Ali (+201)', '5', "'=1+1"], array_slice($rows[1], 0, 7));
    }

    public function test_payouts_download_opens(): void
    {
        DB::table('disbursement_details')->insert(['disbursement_id' => 1, 'store_id' => 1, 'disbursement_amount' => 70, 'status' => 'pending', 'payment_method' => 1]);

        foreach (['xlsx', 'csv'] as $type) {
            $this->get("/vendor-panel/report/disbursement-report-export?as=$type")->assertOk()->assertDownload();
        }
    }

    /** The page header used to read every order of the store on every page. */
    public function test_pages_do_not_load_all_orders(): void
    {
        DB::enableQueryLog();
        $this->get('/vendor-panel/item/bulk-export')->assertOk();

        $all = array_filter(array_column(DB::getQueryLog(), 'query'), fn ($query) => str_starts_with($query, 'select * from "orders"'));
        $this->assertSame([], array_values($all));
    }

    /** jQuery comes last on the page, so a part of the page must not load a script that needs it. */
    public function test_the_gallery_loads_the_common_script_once(): void
    {
        $html = $this->get('/vendor-panel/item/product-gallery')->assertOk()->getContent();

        $this->assertStringContainsString('I1', $html);
        $this->assertStringNotContainsString('>I2 <', $html);
        $this->assertSame(1, substr_count($html, 'view-pages/common.js'));
    }
}
