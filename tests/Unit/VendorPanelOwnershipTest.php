<?php

namespace Tests\Unit;

use App\Models\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Rap2hpoutre\FastExcel\FastExcel;

/**
 * VD-1: a store signed in to the web dashboard can only see and change its own
 * records. Goes through the real addresses; everything of store 2 is off limits
 * for store 1.
 */
class VendorPanelOwnershipTest extends VendorApiTestCase
{
    private const EXTRA = [
        'orders' => 'store_id user_id order_status order_amount store_discount_amount total_tax_amount delivery_charge dm_tips additional_charge coupon_code order_proof module_id',
        'withdraw_requests' => 'vendor_id amount approved',
        'store_wallets' => 'vendor_id pending_withdraw balance total_withdrawn',
        'conversations' => 'sender_id sender_type receiver_id receiver_type last_message_id last_message_time unread_message_count',
        'messages' => 'conversation_id sender_id message is_seen',
        'campaigns' => 'title status module_id',
        'campaign_store' => 'campaign_id store_id campaign_status',
        'employee_roles' => 'store_id name modules status',
        'subscription_transactions' => 'store_id package_id price',
        'subscription_billing_and_refund_histories' => 'store_id amount transaction_type is_success',
        'd_m_reviews' => 'delivery_man_id user_id rating comment status',
        'order_transactions' => 'vendor_id delivery_man_id order_id',
        'users' => 'f_name l_name phone email image',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::EXTRA as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        foreach (['stores' => ['commission', 'comission', 'cutlery', 'reviews_section', 'minimum_order', 'gst', 'meta_title', 'meta_image'], 'delivery_men' => ['earning'], 'coupons' => ['status'],
            'vendor_employees' => ['f_name', 'l_name', 'email', 'phone', 'password', 'employee_role_id', 'is_logged_in'], 'items' => ['module_type']] as $table => $columns) {
            foreach ($columns as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        DB::table('stores')->update(['store_business_model' => 'commission', 'reviews_section' => 1]);
        DB::table('campaigns')->insert(['id' => 1, 'title' => 'Camp', 'status' => 1]);
        foreach ([1, 2] as $id) {
            DB::table('orders')->insert(['id' => $id, 'store_id' => $id, 'order_status' => 'pending', 'order_amount' => 100,
                'order_proof' => json_encode([['img' => "a$id.png", 'storage' => 'public'], ['img' => "b$id.png", 'storage' => 'public']])]);
            DB::table('withdraw_requests')->insert(['id' => $id, 'vendor_id' => $id, 'amount' => 10, 'approved' => 0]);
            DB::table('store_wallets')->insert(['vendor_id' => $id, 'pending_withdraw' => 10, 'balance' => 50]);
            DB::table('user_infos')->insert(['id' => $id, 'vendor_id' => $id]);
            DB::table('user_infos')->insert(['id' => 10 + $id, 'user_id' => $id]);
            DB::table('conversations')->insert(['id' => $id, 'sender_id' => $id, 'receiver_id' => 10 + $id, 'unread_message_count' => 3]);
            DB::table('employee_roles')->insert(['id' => $id, 'store_id' => $id, 'name' => "R$id", 'status' => 1]);
            DB::table('subscription_transactions')->insert(['id' => $id, 'store_id' => $id, 'package_id' => 1]);
        }

        // Models read "is a store signed in?" once, when first used; forget that between tests.
        Model::clearBootedModels();
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function snapshot(): array
    {
        $tables = array_diff(array_merge(array_keys(self::TABLES), array_keys(self::EXTRA)), ['cache']);

        return array_combine($tables, array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toArray(), $tables));
    }

    private function panel(string $method, string $path, array $input = [])
    {
        $path = "/vendor-panel/$path";

        return $method === 'GET' ? $this->get($path . ($input ? '?' . http_build_query($input) : '')) : $this->call($method, $path, $input);
    }

    /** method, address, input, whether the store's own record must change. {id} is the record's number. */
    public static function actions(): array
    {
        $coupon = ['code' => 'NEW', 'title' => ['N'], 'lang' => ['default'], 'start_date' => '2026-01-01', 'expire_date' => '2026-02-01', 'discount' => 5, 'coupon_type' => 'default', 'discount_type' => 'percent', 'limit' => 1];
        $ad = ['advertisement_type' => 'store_promotion', 'dates' => now()->format('m/d/Y') . ' - ' . now()->addDays(5)->format('m/d/Y'), 'title' => ['N'], 'description' => ['d'], 'lang' => ['default'], 'store_id' => 1];

        return [
            'coupon page' => ['GET', 'coupon/update/{id}', [], false],
            'coupon update' => ['POST', 'coupon/update/{id}', $coupon, false],
            'coupon status' => ['GET', 'coupon/status/{id}/0', [], true],
            'coupon delete' => ['DELETE', 'coupon/delete/{id}', [], true],
            'banner page' => ['GET', 'banner/edit/{id}', [], false],
            'banner update' => ['POST', 'banner/update/{id}', ['title' => 'N'], true],
            'banner status' => ['GET', 'banner/status/{id}/0', [], true],
            'banner delete' => ['DELETE', 'banner/delete/{id}', [], true],
            'review reply' => ['POST', 'store-reply/{id}', ['reply' => 'hi'], true],
            'payout method default' => ['GET', 'withdraw-method/default/{id}/1', [], true],
            'payout method delete' => ['DELETE', 'withdraw-method/delete/{id}', [], true],
            'withdraw request close' => ['DELETE', 'wallet/close/{id}', [], true],
            'rider page' => ['GET', 'delivery-man/edit/{id}', [], false],
            'rider profile' => ['GET', 'delivery-man/preview/{id}', [], false],
            'rider status' => ['GET', 'delivery-man/status/{id}/0', [], true],
            'rider earning' => ['GET', 'delivery-man/earning/{id}/1', [], true],
            'rider update' => ['POST', 'delivery-man/update/{id}', ['f_name' => 'N', 'identity_number' => '1', 'email' => 'n@x.test', 'phone' => '+201200000000'], true],
            'rider delete' => ['DELETE', 'delivery-man/delete/{id}', [], true],
            'rider transactions' => ['POST', 'delivery-man/transation/search', ['search' => '1', 'dm_id' => '{id}'], false],
            'order pictures add' => ['POST', 'order/add-order-proof/{id}', ['order_proof' => ['x']], false],
            'order picture remove' => ['GET', 'order/remove-proof-image', ['id' => '{id}', 'name' => ['img' => 'a{id}.png', 'storage' => 'public']], true],
            'chat view' => ['GET', 'message/view/{id}/1', [], false],
            'advert update' => ['PUT', 'advertisement/update/{id}', $ad, true],
            'advert pause' => ['GET', 'advertisement/status', ['id' => '{id}', 'status' => 'paused', 'pause_note' => 'later'], true],
            'advert copy page' => ['GET', 'advertisement/copy-advertisement/{id}', [], false],
            'advert copy' => ['POST', 'advertisement/copy-add-post/{id}', $ad, true],
            'leave the plan' => ['POST', 'subscription/switch-to-commission/{id}', [], false],
            'plan window' => ['GET', 'subscription/package-view/1/{id}', [], false],
            'plan buy' => ['POST', 'subscription/package-buy', ['package_id' => 1, 'store_id' => '{id}', 'payment_gateway' => 'wallet'], false],
            'plan invoice' => ['GET', 'subscription/invoice/{id}', [], false],
            'campaign join' => ['GET', 'campaign/add-store/1/{id}', [], true],
            'campaign leave' => ['GET', 'campaign/remove-store/1/{id}', [], false],
            'store setup' => ['POST', 'business-settings/update-setup/{id}', ['minimum_order' => 9], false],
            'store search text' => ['POST', 'business-settings/update-meta-data/{id}', ['meta_title' => ['N'], 'meta_description' => ['D'], 'lang' => ['default']], false],
            'store switch' => ['GET', 'business-settings/toggle-settings-status/{id}/1/cutlery', [], true],
            'product stock window' => ['GET', 'item/get-stock', ['id' => '{id}'], false],
            'collected cash payment' => ['POST', 'wallet/make-collected-cash-payment', ['store_id' => '{id}', 'payment_gateway' => 'x', 'amount' => 5], false],
        ];
    }

    /** @dataProvider actions */
    public function test_only_the_stores_own_record_is_reached(string $method, string $path, array $input, bool $changes): void
    {
        $fill = fn (int $id) => [
            str_replace('{id}', $id, $path),
            json_decode(str_replace('{id}', $id, json_encode($input)), true),
        ];
        $before = $this->snapshot();

        $this->panel($method, ...$fill(2))->assertStatus(404);
        $this->assertEquals($before, $this->snapshot(), 'another store\'s data changed');

        $own = $this->panel($method, ...$fill(1));
        $this->assertNotEquals(404, $own->getStatusCode());
        if ($changes) {
            $this->assertNotEquals($before, $this->snapshot(), 'the store\'s own record did not change');
        }
    }

    public static function productActions(): array
    {
        return [
            'status' => ['GET', 'item/status/2/0', []],
            'recommended' => ['GET', 'item/recommended/2/1', []],
            'delete' => ['DELETE', 'item/delete/2', []],
            'stock' => ['POST', 'item/stock-update', ['product_id' => 2, 'current_stock' => 0]],
            'picture' => ['GET', 'item/remove-image', ['id' => 2, 'name' => 'x.png']],
            'add-on delete' => ['DELETE', 'addon/delete/2', []],
            'order amount' => ['POST', 'order/update-order-amount', ['order_id' => 2, 'order_amount' => 1]],
            'order discount' => ['POST', 'order/update-discount-amount', ['order_id' => 2, 'discount_amount' => 50]],
        ];
    }

    /** @dataProvider productActions */
    public function test_products_and_orders_of_another_store_do_not_change(string $method, string $path, array $input): void
    {
        $before = $this->snapshot();
        $this->panel($method, $path, $input);
        $this->assertEquals($before, $this->snapshot());
    }

    private function upload(array $rows)
    {
        $path = tempnam(sys_get_temp_dir(), 'vd1') . '.xlsx';
        (new FastExcel(collect($rows)))->export($path);
        $response = $this->post('/vendor-panel/item/bulk-import', ['button' => 'update', 'products_file' => new UploadedFile($path, 'p.xlsx', null, null, true)]);
        unlink($path);

        return $response;
    }

    private function row(int $id, array $change = []): array
    {
        return array_merge(['Id' => $id, 'Name' => 'Taken', 'Description' => 'd', 'Image' => '', 'Images' => '[]', 'CategoryId' => 1, 'SubCategoryId' => 1, 'UnitId' => 1, 'Stock' => 3,
            'Price' => 1, 'Discount' => 0, 'DiscountType' => 'percent', 'AvailableTimeStarts' => '00:00:00', 'AvailableTimeEnds' => '23:59:59', 'Variations' => '[]', 'ChoiceOptions' => '[]',
            'AddOns' => '[]', 'Attributes' => '[]', 'Status' => 'active', 'Veg' => 'no', 'Recommended' => 'no'], $change);
    }

    public function test_a_bulk_update_changes_only_the_stores_own_products(): void
    {
        $other = DB::table('items')->find(2);

        // The other store's row comes first, and is broken too: neither may matter.
        $this->upload([$this->row(2, ['Price' => -5]), $this->row(1), $this->row(999)]);

        $this->assertEquals($other, DB::table('items')->find(2));
        $this->assertSame('Taken', DB::table('items')->where('id', 1)->value('name'));
        $this->assertSame(2, DB::table('items')->count(), 'an unknown Id must not add a product');
        $messages = collect(session('toastr::messages'))->pluck('message')->implode(' | ');
        $this->assertStringContainsString('2 rows were skipped', $messages);
        $this->assertStringContainsString('1 Products', $messages);
    }

    public function test_a_bulk_update_waiting_for_approval_leaves_out_other_stores_products(): void
    {
        DB::table('business_settings')->where('key', 'product_approval')->update(['value' => '1']);
        DB::table('business_settings')->insert(['key' => 'product_approval_datas', 'value' => json_encode(['Update_product_price' => 1])]);
        foreach (['stock', 'recommended', 'veg', 'description', 'available_time_starts', 'available_time_ends'] as $column) {
            Schema::hasColumn('temp_products', $column) || Schema::table('temp_products', fn ($t) => $t->string($column)->nullable());
        }

        $this->upload([$this->row(2), $this->row(1)]);

        $this->assertEquals([1], DB::table('temp_products')->where('name', 'Taken')->pluck('item_id')->all());
    }

    public function test_a_file_with_only_other_stores_products_changes_nothing(): void
    {
        $before = $this->snapshot();
        $this->upload([$this->row(2)]);
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_a_store_cannot_change_a_setting_that_is_not_a_switch(): void
    {
        $before = $this->snapshot();
        foreach (['comission', 'vendor_id', 'store_business_model', 'status'] as $column) {
            $this->panel('GET', "business-settings/toggle-settings-status/1/0/$column")->assertStatus(404);
        }
        $this->panel('GET', 'business-settings/toggle-settings-status/1/7/cutlery')->assertStatus(404);
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_a_store_cannot_approve_its_own_new_advert(): void
    {
        $status = fn () => DB::table('advertisements')->where('id', 1)->value('status');
        DB::table('advertisements')->where('id', 1)->update(['status' => 'pending']);

        $this->panel('GET', 'advertisement/status', ['id' => 1, 'status' => 'approved']);
        $this->assertSame('pending', $status());
        $this->callAs('tok1', 'PUT', 'advertisement/status', ['id' => 1, 'status' => 'approved'])->assertStatus(403);
        $this->assertSame('pending', $status());

        DB::table('advertisements')->where('id', 1)->update(['status' => 'paused']);
        $this->panel('GET', 'advertisement/status', ['id' => 1, 'status' => 'approved']);
        $this->assertSame('approved', $status());
    }

    public function test_only_reminder_names_can_be_saved_in_the_session(): void
    {
        $this->post('/vendor-panel/subscription/add-to-session', ['value' => 'login_admin_x']);
        $this->assertFalse(session()->has('login_admin_x'));

        $this->post('/vendor-panel/subscription/add-to-session', ['value' => 'subscription_renew_close_btn'])->assertOk();
        $this->assertTrue(session('subscription_renew_close_btn'));
    }

    public function test_removing_an_order_picture_deletes_only_that_orders_file(): void
    {
        Storage::disk('public')->put('order/a1.png', 'x');
        Storage::disk('public')->put('order/a2.png', 'x');

        $this->panel('GET', 'order/remove-proof-image', ['id' => 1, 'name' => 'a2.png'])->assertStatus(404);
        Storage::disk('public')->assertExists('order/a2.png');

        $this->panel('GET', 'order/remove-proof-image', ['id' => 1, 'name' => ['img' => 'a1.png', 'storage' => 'public']]);
        Storage::disk('public')->assertMissing('order/a1.png');
        $this->assertSame([['img' => 'b1.png', 'storage' => 'public']], json_decode(DB::table('orders')->where('id', 1)->value('order_proof'), true));
    }

    public function test_an_employee_gets_only_a_role_of_the_store(): void
    {
        $input = fn (int $role) => ['f_name' => 'E', 'email' => 'e@x.test', 'phone' => '+201234567890', 'role_id' => $role];
        DB::table('vendor_employees')->insert(['id' => 1, 'vendor_id' => 1, 'store_id' => 1, 'employee_role_id' => 1, 'password' => 'x']);

        $this->post('/vendor-panel/employee/update/1', $input(2))->assertSessionHasErrors('role_id');
        $this->post('/vendor-panel/employee/update/1', $input(1))->assertSessionHasNoErrors();
        $this->assertSame('E', DB::table('vendor_employees')->where('id', 1)->value('f_name'));
    }

    public function test_a_paid_withdrawal_stays_in_the_records(): void
    {
        DB::table('withdraw_requests')->where('id', 1)->update(['approved' => 1]);
        $this->panel('DELETE', 'wallet/close/1')->assertStatus(404);
        $this->assertSame(2, DB::table('withdraw_requests')->count());
    }

    /** My Wallet crashed for every store because a tab pointed at a page name that does not exist. */
    public function test_every_link_in_the_wallet_pages_exists(): void
    {
        $missing = [];
        foreach (glob(resource_path('views/vendor-views/wallet/{*,*/*}.blade.php'), GLOB_BRACE) as $file) {
            preg_match_all("/route\\('([^']+)'/", file_get_contents($file), $names);
            foreach ($names[1] as $name) {
                !str_starts_with($name, 'vendor.') || app('router')->has($name) || $missing[] = basename($file) . ": $name";
            }
        }
        $this->assertSame([], $missing);
    }
}
