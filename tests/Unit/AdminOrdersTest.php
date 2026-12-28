<?php

namespace Tests\Unit;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/** Orders in the admin (AD-2): the board of all stores, every step of an order, money back, and who may do it. */
class AdminOrdersTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'orders' => 'store_id user_id is_guest order_status order_type payment_method payment_status order_amount store_discount_amount coupon_discount_amount flash_admin_discount_amount flash_store_discount_amount ref_bonus_amount total_tax_amount tax_status delivery_charge original_delivery_charge dm_tips additional_charge extra_packaging_amount coupon_code module_id zone_id schedule_at scheduled delivery_man_id checked prescription_order otp order_note delivery_address processing_time estimated_delivery_at promised_delivery_at cancellation_reason canceled_by partially_paid_amount transaction_reference pending accepted confirmed processing handover picked_up delivered canceled refund_requested refund_request_canceled refunded failed distance order_proof dm_vehicle_id parcel_category_id receiver_details delivery_instruction unavailable_item_note cutlery voice_instruction adjusment',
        'order_details' => 'order_id item_id quantity price tax_amount discount_on_item item_details variation add_ons total_add_on_price unavailable_status unavailable_at item_campaign_id',
        'order_payments' => 'order_id amount payment_status payment_method transaction_ref',
        'order_transactions' => 'order_id vendor_id delivery_man_id order_amount store_amount admin_commission delivery_charge original_delivery_charge status received_by tax dm_tips delivery_fee_comission admin_expense',
        'order_references' => 'order_id', 'order_cancel_reasons' => 'reason user_type status', 'order_offers' => 'order_id delivery_man_id status responded_at offered_at expires_at', 'order_dispatches' => 'order_id mode status wave next_at opened_at',
        'order_status_logs' => 'order_id previous_status new_status updated_by_type updated_by_id reason metadata ip_address user_agent',
        'users' => 'f_name l_name phone email image cm_firebase_token current_language_key order_count wallet_balance',
        'guests' => 'fcm_token', 'wallet_transactions' => 'user_id transaction_id credit debit admin_bonus balance transaction_type reference',
        'refunds' => 'order_id user_id order_status refund_status refund_method refund_amount store_amount admin_amount image customer_reason customer_note admin_note items',
        'card_refunds' => 'order_id user_id amount status attempts provider_reference error',
        'offline_payments' => 'order_id payment_info status note customer_note method_fields',
        'delivery_histories' => 'order_id delivery_man_id latitude longitude time location',
        'delivery_man_wallets' => 'delivery_man_id', 'store_wallets' => 'vendor_id',
        'currencies' => 'currency_code currency_symbol', 'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in',
        'admin_roles' => 'name modules status', 'admin_wallets' => 'admin_id digital_received', 'conversations' => 'sender_id receiver_id unread_message_count last_message_id',
        'store_devices' => 'store_id vendor_id vendor_employee_id token platform language',
        'notification_messages' => 'module_type key message status',
        'user_notifications' => 'data user_id status', 'time_logs' => 'user_id date online offline working_hour',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                if (in_array($column, ['vendor_id', 'delivery_man_id', 'digital_received'], true)) {
                    foreach (['total_earning', 'total_withdrawn', 'pending_withdraw', 'collected_cash', 'total_commission_earning', 'delivery_charge', 'manual_received'] as $sum) {
                        $t->float($sum)->default(0);
                    }
                }
                $t->timestamps();
            });
        }
        foreach (['stores' => ['active', 'busy_extra_minutes', 'busy_until', 'paused_until', 'latitude', 'longitude', 'address', 'order_count', 'total_order'], 'delivery_men' => ['application_status', 'active', 'current_orders', 'assigned_order_count', 'order_count', 'earning', 'current_language_key'], 'zones' => ['display_name', 'coordinates'], 'modules' => ['variant']] as $table => $columns) {
            Schema::table($table, function ($t) use ($columns) {
                foreach ($columns as $column) {
                    $t->string($column)->nullable();
                }
            });
        }
        DB::table('stores')->update(['active' => 1, 'store_business_model' => 'commission', 'self_delivery_system' => 0, 'sub_self_delivery' => 0]);
        DB::table('delivery_men')->update(['store_id' => null, 'zone_id' => 1, 'active' => 1, 'application_status' => 'approved', 'current_orders' => 0, 'order_count' => 0, 'assigned_order_count' => 0]);
        DB::table('business_settings')->insert([['key' => 'wallet_status', 'value' => '1'], ['key' => 'wallet_add_refund', 'value' => '1'], ['key' => 'refund_active_status', 'value' => '1'], ['key' => 'dm_maximum_orders', 'value' => '5']]);
        DB::table('admin_roles')->insert([['id' => 1, 'name' => 'Main', 'modules' => null, 'status' => 1], ['id' => 2, 'name' => 'Orders', 'modules' => '["order"]', 'status' => 1], ['id' => 3, 'name' => 'Banners', 'modules' => '["banner"]', 'status' => 1], ['id' => 4, 'name' => 'Report', 'modules' => '["report"]', 'status' => 1]]);
        foreach ([1, 2, 3, 4] as $id) {
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'l_name' => 'X', 'email' => "a$id@x.test", 'phone' => "0100000000$id", 'password' => 'x', 'role_id' => $id, 'is_logged_in' => 1]);
        }
        DB::table('users')->insert(['id' => 7, 'f_name' => 'Mona', 'l_name' => 'Adel', 'phone' => '+201000000007', 'wallet_balance' => 0]);
        config(['order_confirmation_model' => 'store', 'dm_maximum_orders' => 5]);
        Http::fake();
        cache()->put('store_kitchen_minutes_1', [], 600);
        DB::connection()->getPdo()->sqliteCreateFunction('ST_AsText', fn ($shape) => $shape);
        Model::clearBootedModels();
        $this->as(1);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function as(int $id): self
    {
        app('auth')->forgetGuards();

        return $this->actingAs(Admin::withoutGlobalScopes()->find($id), 'admin');
    }

    private function order(int $id, array $with = []): int
    {
        DB::table('orders')->insert($with + ['id' => $id, 'store_id' => 1, 'user_id' => 7, 'is_guest' => 0, 'order_status' => 'pending', 'order_type' => 'delivery', 'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid', 'order_amount' => 115, 'delivery_charge' => 15, 'module_id' => 1, 'zone_id' => 1, 'scheduled' => 0, 'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            'delivery_address' => json_encode(['contact_person_name' => 'Mona', 'contact_person_number' => '+20100', 'address' => 'Road 9', 'latitude' => '29.9', 'longitude' => '31.2'])]
            + array_fill_keys(['store_discount_amount', 'coupon_discount_amount', 'flash_admin_discount_amount', 'flash_store_discount_amount', 'ref_bonus_amount', 'total_tax_amount', 'dm_tips', 'additional_charge', 'extra_packaging_amount', 'prescription_order', 'partially_paid_amount', 'adjusment'], 0));
        DB::table('order_details')->insert(['id' => $id, 'order_id' => $id, 'item_id' => 1, 'quantity' => 2, 'price' => 50, 'tax_amount' => 0, 'discount_on_item' => 0, 'total_add_on_price' => 0, 'item_details' => json_encode(['id' => 1, 'name' => "Dish$id"]), 'variation' => '[]', 'add_ons' => '[]']);

        return $id;
    }

    /** Delivered and paid, with what the store earned of it. */
    private function delivered(int $id, array $with = []): int
    {
        $this->order($id, $with + ['order_status' => 'delivered', 'payment_status' => 'paid', 'delivered' => now(), 'delivery_man_id' => 1]);
        DB::table('order_transactions')->insert(['order_id' => $id, 'vendor_id' => 1, 'delivery_man_id' => 1, 'order_amount' => 115, 'store_amount' => 85, 'admin_commission' => 15, 'delivery_charge' => 15, 'original_delivery_charge' => 15, 'received_by' => 'deliveryman']);
        DB::table('store_wallets')->updateOrInsert(['vendor_id' => 1], ['total_earning' => 1000]);
        DB::table('admin_wallets')->updateOrInsert(['admin_id' => 1], ['digital_received' => 500, 'total_commission_earning' => 500]);

        return $id;
    }

    private function row(int $id): object
    {
        return DB::table('orders')->find($id);
    }

    private function act(int $id, string $what, array $body, ?string $seen = null)
    {
        return $this->postJson("/admin/orders/$id/$what", ['seen' => $seen ?? $this->row($id)->order_status] + $body);
    }

    private function wallet(): float
    {
        return (float) DB::table('users')->where('id', 7)->value('wallet_balance');
    }

    private function board(): array
    {
        return $this->getJson('/admin/orders/data')->assertOk()->json();
    }

    public function test_the_board_shows_all_stores_and_says_what_needs_help(): void
    {
        $this->order(1, ['created_at' => now()->subMinutes(21)]);
        $this->order(2, ['store_id' => 2, 'order_status' => 'processing', 'processing' => now()->subMinutes(5), 'processing_time' => 20]);
        $this->order(3, ['order_status' => 'handover', 'handover' => now()->subMinutes(11)]);
        $this->order(4, ['order_status' => 'picked_up', 'delivery_man_id' => 1, 'picked_up' => now(), 'estimated_delivery_at' => now()->addMinutes(9)]);
        $this->order(5, ['order_status' => 'delivered']);
        $this->order(6, ['payment_method' => 'digital_payment']); // never paid
        $this->order(7, ['order_status' => 'processing', 'schedule_at' => now()->subDays(5)]); // forgotten
        $cards = collect($this->board()['cards'])->keyBy('id');
        $this->assertSame([1 => 'new', 2 => 'preparing', 3 => 'ready', 4 => 'way'], $cards->map->column->all());
        $this->assertSame([1, 3], $cards->where('help', true)->keys()->all());
        $this->assertStringContainsString('waits 21 min', $cards[1]['html']);
        $this->assertStringContainsString('Give to a rider', $cards[3]['html']);
        $this->assertStringContainsString('D1', $cards[4]['html']);
        $this->assertStringContainsString('Orders open for more than 6 hours: 1', $this->board()['tips']);
        $this->getJson('/admin/orders/open/old')->assertOk()->assertSee('#7');
        $this->get('/admin/orders/open/other')->assertNotFound();
    }

    public function test_an_order_goes_all_the_way_and_who_did_it_is_kept(): void
    {
        $this->order(1);
        $this->act(1, 'step', ['step' => 'accept'])->assertOk();
        $this->assertSame('processing', $this->row(1)->order_status);
        $this->act(1, 'step', ['step' => 'ready'])->assertOk();
        $this->act(1, 'step', ['step' => 'picked'])->assertStatus(422); // nobody to have it
        $this->act(1, 'give', ['rider' => 1])->assertOk();
        $this->assertEquals(1, $this->row(1)->delivery_man_id);
        $this->act(1, 'step', ['step' => 'picked'])->assertOk();
        $this->assertSame('picked_up', $this->row(1)->order_status);
        $this->get('/admin/orders/1/panel')->assertOk()->assertSee('Admin1 X')->assertSee('Given to D1')->assertSee('Was it delivered, and');
    }

    public function test_only_what_the_person_saw_is_changed(): void
    {
        $this->order(1);
        $this->act(1, 'step', ['step' => 'accept'], 'processing')->assertStatus(422);
        $this->act(1, 'step', ['step' => 'done'])->assertStatus(422); // not its next step
        $lock = cache()->lock('store-order-step:1', 5);
        $lock->get(); // the store is pressing at this moment
        $this->act(1, 'step', ['step' => 'accept'])->assertStatus(422);
        $lock->release();
        $this->assertSame('pending', $this->row(1)->order_status);
        $this->act(99, 'step', ['step' => 'accept'], 'pending')->assertStatus(422);
    }

    public function test_cancelling_needs_a_reason_and_ends_the_order(): void
    {
        $this->order(1);
        $this->act(1, 'step', ['step' => 'cancel'])->assertStatus(422);
        $this->act(1, 'step', ['step' => 'cancel', 'reason' => 'No rider'])->assertOk();
        $this->assertSame(['canceled', 'No rider', 'admin'], [$this->row(1)->order_status, $this->row(1)->cancellation_reason, $this->row(1)->canceled_by]);
        $this->act(1, 'step', ['step' => 'cancel', 'reason' => 'x'])->assertStatus(422);
    }

    public function test_a_step_can_be_taken_back_by_hand_but_not_to_an_end(): void
    {
        $this->order(1, ['order_status' => 'handover', 'handover' => now()]);
        $this->act(1, 'step', ['step' => 'set', 'to' => 'processing'])->assertOk();
        $this->assertSame('processing', $this->row(1)->order_status);
        foreach (['delivered', 'refunded', 'canceled'] as $end) {
            $this->act(1, 'step', ['step' => 'set', 'to' => $end])->assertStatus(422);
        }
    }

    public function test_only_a_rider_who_can_take_it_gets_it(): void
    {
        $this->order(1, ['order_status' => 'handover']);
        DB::table('delivery_men')->where('id', 1)->update(['status' => 0]);
        DB::table('delivery_men')->where('id', 2)->update(['zone_id' => 2]);
        $this->act(1, 'give', ['rider' => 1])->assertStatus(422);
        $this->act(1, 'give', ['rider' => 2])->assertStatus(422);
        $this->assertNull($this->row(1)->delivery_man_id);
    }

    public function test_all_products_are_given_back_once_and_the_store_pays_its_part(): void
    {
        $this->delivered(1);
        $this->act(1, 'refund', ['what' => 'all', 'to' => 'wallet', 'reason' => 'Bad', 'amount' => 5])->assertStatus(422); // not what the button said
        $this->assertSame(0.0, $this->wallet());
        $this->act(1, 'refund', ['what' => 'all', 'to' => 'wallet', 'reason' => 'Bad', 'amount' => 100])->assertOk();
        $this->assertSame(100.0, $this->wallet());
        $this->assertEquals(915, DB::table('store_wallets')->value('total_earning'));
        $this->act(1, 'refund', ['what' => 'all', 'to' => 'wallet', 'reason' => 'Bad', 'amount' => 100])->assertStatus(422);
        $this->assertSame(100.0, $this->wallet());
    }

    public function test_one_product_or_the_delivery_only_can_be_given_back(): void
    {
        $this->delivered(1);
        $this->delivered(2);
        $this->act(1, 'refund', ['what' => 'items', 'items' => [['id' => 1, 'quantity' => 1]], 'to' => 'wallet', 'reason' => 'Missing', 'amount' => 50])->assertOk();
        $this->assertSame([50.0, 'delivered'], [$this->wallet(), $this->row(1)->order_status]);
        $this->assertEquals(957.5, DB::table('store_wallets')->value('total_earning'));
        $this->act(2, 'refund', ['what' => 'delivery', 'to' => 'wallet', 'reason' => 'Late', 'amount' => 15])->assertOk();
        $this->assertSame(65.0, $this->wallet());
        $this->assertEquals(957.5, DB::table('store_wallets')->value('total_earning')); // Waddy pays the delivery
    }

    public function test_a_guests_money_never_lands_in_somebody_elses_wallet(): void
    {
        $this->delivered(1, ['is_guest' => 1]); // guest number 7, and customer 7 is another person
        $this->act(1, 'refund', ['what' => 'all', 'to' => 'wallet', 'reason' => 'Bad', 'amount' => 100])->assertOk()->assertSee('yourself');
        $this->assertSame(0.0, $this->wallet());
        $this->assertSame('manual', DB::table('refunds')->value('refund_method'));
    }

    public function test_a_complaint_is_answered_once(): void
    {
        foreach ([1, 2] as $id) {
            $this->delivered($id, ['order_status' => 'refund_requested', 'refund_requested' => now()]);
            DB::table('refunds')->insert(['order_id' => $id, 'user_id' => 7, 'order_status' => 'delivered', 'refund_status' => 'pending', 'refund_amount' => 50, 'refund_method' => 'wallet', 'image' => '[]', 'customer_reason' => "Cold$id", 'items' => json_encode([['id' => $id, 'name' => 'Dish', 'quantity' => 1, 'amount' => 50]])]);
        }
        $this->get('/admin/orders/refunds')->assertOk()->assertSee('Cold1')->assertSee('Cold2');
        $this->act(1, 'decide', ['yes' => 1])->assertOk();
        $this->act(2, 'decide', ['yes' => 0, 'note' => 'It was warm'])->assertOk();
        $this->assertSame(50.0, $this->wallet());
        $this->assertSame('refund_request_canceled', $this->row(2)->order_status);
        $this->act(1, 'decide', ['yes' => 1])->assertStatus(422);
        $this->act(2, 'decide', ['yes' => 1])->assertStatus(422);
        $this->get('/admin/orders/refunds')->assertDontSee('Cold1');
        $this->get('/admin/orders/refunds?show=decided')->assertSee('#1')->assertSee('#2');
    }

    public function test_a_bank_transfer_is_confirmed_once_and_only_then_goes_to_the_store(): void
    {
        $this->order(1, ['payment_method' => 'offline_payment']);
        DB::table('offline_payments')->insert(['order_id' => 1, 'payment_info' => '{"method_name":"InstaPay","sender":"Mona"}', 'status' => 'pending', 'method_fields' => '[]']);
        $this->get('/admin/orders/transfers')->assertSee('InstaPay');
        $this->assertSame([], $this->board()['cards']);
        $this->act(1, 'step', ['step' => 'accept'])->assertStatus(422); // not paid yet
        $this->get('/admin/orders/1/panel')->assertSee('Yes, it arrived')->assertDontSee('Accept for the store');
        $this->act(1, 'transfer', ['verdict' => 'yes'])->assertOk();
        $this->assertSame(['confirmed', 'paid'], [$this->row(1)->order_status, $this->row(1)->payment_status]);
        $this->act(1, 'step', ['step' => 'accept'])->assertOk();
        $this->act(1, 'transfer', ['verdict' => 'yes'])->assertStatus(422);
        $this->assertSame('processing', $this->row(1)->order_status);
    }

    public function test_the_address_words_change_and_its_place_stays(): void
    {
        $this->order(1);
        $this->act(1, 'address', ['contact_person_name' => 'Sara', 'contact_person_number' => '+20111', 'address' => 'Road 10'])->assertOk();
        $place = json_decode($this->row(1)->delivery_address, true);
        $this->assertSame(['Sara', 'Road 10', '29.9'], [$place['contact_person_name'], $place['address'], $place['latitude']]);
    }

    public function test_a_store_is_paused_and_opened_again(): void
    {
        $undo = $this->postJson('/admin/orders/pause/1', ['open' => 0])->assertOk()->json('undo');
        $this->assertEquals(0, DB::table('stores')->where('id', 1)->value('active'));
        $this->postJson($undo['url'], $undo['body'])->assertOk();
        $this->assertEquals(1, DB::table('stores')->where('id', 1)->value('active'));
    }

    public function test_who_may_see_and_do_what(): void
    {
        $this->order(1);
        $this->as(3)->getJson('/admin/orders/data')->assertForbidden();
        $this->as(3)->getJson('/admin/orders/1')->assertForbidden();
        $this->as(4)->get('/admin/orders/1')->assertOk()->assertDontSee('data-act='); // reports link to it: reading only
        $this->as(4)->getJson('/admin/orders/1/panel')->assertForbidden();
        $this->as(4)->act(1, 'step', ['step' => 'accept'])->assertForbidden();
        $this->as(2)->act(1, 'step', ['step' => 'accept'])->assertOk();
    }

    public function test_somebody_of_one_zone_sees_only_its_orders(): void
    {
        DB::table('zones')->insert(['id' => 2, 'name' => 'Z2', 'status' => 1]);
        DB::table('stores')->where('id', 2)->update(['zone_id' => 2]);
        DB::table('admins')->where('id', 2)->update(['zone_id' => 1]);
        $this->order(1);
        $this->order(2, ['store_id' => 2, 'zone_id' => 2]);
        $this->as(2);
        Model::clearBootedModels();
        $this->assertSame([1], array_column($this->board()['cards'], 'id'));
        $this->getJson('/admin/orders/2/panel')->assertNotFound();
        $this->act(2, 'step', ['step' => 'accept'])->assertStatus(422);
        $this->assertSame('pending', $this->row(2)->order_status);
    }

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        $this->order(1);
        foreach (['order/list/on_going' => 'orders', 'order/list/scheduled' => 'orders/open/later', 'order/list/delivered' => 'panel/orders?status=delivered', 'order/details/1' => 'orders/1', 'refund/requested' => 'orders/refunds', 'refund/refunded' => 'orders/refunds?show=decided',
            'order/offline/payment/list/denied' => 'orders/transfers?show=denied'] as $old => $new) {
            $this->assertStringEndsWith("/admin/$new", $this->get("/admin/$old")->assertRedirect()->headers->get('Location'), $old);
        }
    }

    public function test_the_pages_open_in_both_languages(): void
    {
        $this->order(1);
        $this->delivered(2);
        foreach (['en' => 'Give money back', 'ar' => 'رد المال'] as $language => $words) {
            app()->setLocale($language);
            session(['local' => $language, 'locale' => $language]);
            foreach (['orders', 'orders/1', 'orders/refunds', 'orders/transfers', 'orders/1/receipt'] as $page) {
                $this->get("/admin/$page")->assertOk()->assertDontSee('admin.');
            }
            $this->get('/admin/orders/2/panel')->assertOk()->assertSee($words);
        }
    }
}
