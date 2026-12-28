<?php

namespace Tests\Unit;

use App\Events\StoreOrderChanged;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The dashboard's live board of orders (RD-1). Store 1 is signed in; everything of store 2 is off limits. */
class VendorOrderBoardTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'orders' => 'store_id user_id is_guest order_status order_type payment_method payment_status order_amount store_discount_amount coupon_discount_amount flash_admin_discount_amount flash_store_discount_amount ref_bonus_amount total_tax_amount tax_status delivery_charge dm_tips additional_charge extra_packaging_amount coupon_code module_id zone_id schedule_at scheduled delivery_man_id checked prescription_order otp order_note delivery_address processing_time estimated_delivery_at promised_delivery_at cancellation_reason canceled_by partially_paid_amount transaction_reference pending accepted confirmed processing handover picked_up delivered canceled refunded distance order_proof',
        'order_details' => 'order_id item_id quantity price item_details variation add_ons unavailable_status unavailable_at',
        'order_payments' => 'order_id amount payment_status payment_method',
        'order_transactions' => 'order_id vendor_id delivery_man_id',
        'order_references' => 'order_id',
        'order_cancel_reasons' => 'reason user_type status',
        'users' => 'f_name l_name phone email image cm_firebase_token current_language_key order_count',
        'currencies' => 'currency_code currency_symbol', 'admins' => 'role_id', 'admin_wallets' => 'admin_id digital_received',
        'conversations' => 'sender_id receiver_id unread_message_count last_message_id',
        'employee_roles' => 'name modules store_id status',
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
                $t->timestamps();
            });
        }
        foreach (['stores' => ['active', 'busy_extra_minutes', 'busy_until', 'paused_until', 'pos_system', 'reviews_section', 'address'], 'vendor_employees' => ['f_name', 'l_name', 'email', 'employee_role_id', 'is_logged_in']] as $table => $columns) {
            Schema::table($table, function ($t) use ($columns) {
                foreach ($columns as $column) {
                    $t->string($column)->nullable();
                }
            });
        }
        DB::table('stores')->update(['active' => 1, 'store_business_model' => 'commission', 'self_delivery_system' => 0, 'sub_self_delivery' => 0]);
        DB::table('business_settings')->insert([['key' => 'order_delivery_verification', 'value' => '1'], ['key' => 'wallet_add_refund', 'value' => '0']]);
        DB::table('admins')->insert(['id' => 1, 'role_id' => 1]);
        DB::table('admin_wallets')->insert(['admin_id' => 1, 'digital_received' => 500]);
        DB::table('users')->insert(['id' => 7, 'f_name' => 'Mona', 'l_name' => 'Adel', 'phone' => '+201000000007']);
        config(['order_confirmation_model' => 'store', 'canceled_by_store' => true]);
        \Illuminate\Support\Facades\Http::fake();
        // The kitchen's history is counted with a MySQL function: this store has none yet, so its page's "10-20 min" counts.
        cache()->put('store_kitchen_minutes_1', [], 600);
        Model::clearBootedModels();
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function order(int $id, array $with = []): int
    {
        DB::table('orders')->insert($with + ['id' => $id, 'store_id' => 1, 'user_id' => 7, 'is_guest' => 0, 'order_status' => 'pending', 'order_type' => 'delivery', 'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid', 'order_amount' => 100, 'module_id' => 1, 'zone_id' => 1, 'scheduled' => 0, 'checked' => 0, 'otp' => '4321', 'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_details')->insert(['id' => $id, 'order_id' => $id, 'item_id' => 1, 'quantity' => 2, 'price' => 50, 'item_details' => json_encode(['id' => 1, 'name' => "Dish$id"]), 'variation' => '[]', 'add_ons' => '[]']);

        return $id;
    }

    private function row(int $id): object
    {
        return DB::table('orders')->find($id);
    }

    private function step(int $id, string $step, array $with = [])
    {
        return $this->postJson("/vendor-panel/order/board/$id/step", ['step' => $step] + $with);
    }

    /** @return array<int, string> order number => column */
    private function board(): array
    {
        return array_column($this->getJson('/vendor-panel/order/board/data')->assertOk()->json('cards'), 'column', 'id');
    }

    private function waiting(): int
    {
        return $this->getJson('/vendor-panel/get-store-data')->assertOk()->json('data.new_pending_order');
    }

    public function test_the_board_shows_this_stores_running_orders_in_their_columns(): void
    {
        $this->order(1);
        $this->order(2, ['store_id' => 2]);
        $this->order(3, ['order_status' => 'processing']);
        $this->order(4, ['order_status' => 'handover']);
        $this->order(5, ['order_status' => 'picked_up']);
        $this->order(6, ['order_status' => 'delivered']);
        $this->order(7, ['order_status' => 'canceled']);
        $this->order(8, ['payment_method' => 'digital_payment']); // not paid yet
        $this->order(9, ['order_type' => 'pos', 'order_status' => 'processing']);
        $this->order(10, ['order_status' => 'handover', 'schedule_at' => now()->subDays(9)]); // forgotten
        $this->order(11, ['scheduled' => 1, 'schedule_at' => now()->addHours(3)]); // for later: wants a yes now
        $this->order(12, ['scheduled' => 1, 'schedule_at' => now()->addHours(3), 'order_status' => 'confirmed', 'confirmed' => now()]);
        $this->order(13, ['scheduled' => 1, 'schedule_at' => now()->addMinutes(20), 'order_status' => 'confirmed', 'confirmed' => now()]);

        $board = $this->board();
        ksort($board);
        $this->assertSame([1 => 'new', 3 => 'preparing', 4 => 'ready', 5 => 'way', 11 => 'new', 13 => 'new'], $board);
        $this->getJson('/vendor-panel/order/board/data')->assertJsonPath('forgotten', 1);
        $this->get('/vendor-panel/order/board')->assertOk()->assertSee('wb-board', false);
        $this->get('/vendor-panel/order/list/unfinished')->assertOk()->assertSee('#10')->assertDontSee('#4<', false);
        $this->get('/vendor-panel/order/list/scheduled')->assertOk()->assertSee('#11')->assertSee('#12');
    }

    public function test_when_riders_accept_first_the_store_sees_the_same_orders_as_in_the_app(): void
    {
        config(['order_confirmation_model' => 'deliveryman']);
        $this->order(1); // told at placement: may start
        $this->order(2, ['order_type' => 'take_away', 'payment_method' => 'wallet', 'payment_status' => 'paid']);
        $this->order(3, ['payment_method' => 'wallet', 'payment_status' => 'paid']); // a rider comes first
        $board = $this->board();
        ksort($board);
        $this->assertSame([1 => 'new', 2 => 'new'], $board);
        $this->step(1, 'accept', ['minutes' => 15])->assertOk();
        $this->assertSame(['processing', null], [$this->row(1)->order_status, $this->row(1)->confirmed]);
    }

    public function test_accept_is_one_press_with_the_chosen_time_and_counts_once(): void
    {
        $this->order(1);
        $this->step(1, 'accept', ['minutes' => 25])->assertOk()->assertJson(['message' => '#1 accepted, ready in 25 min']);
        $this->assertSame(['processing', 25, 1], [$this->row(1)->order_status, (int) $this->row(1)->processing_time, (int) $this->row(1)->checked]);
        $this->assertNotNull($this->row(1)->confirmed);

        $this->step(1, 'accept', ['minutes' => 5])->assertStatus(422);
        $this->assertSame(25, (int) $this->row(1)->processing_time, 'a second press does not start the time again');

        $this->order(2);
        $this->step(2, 'accept')->assertOk();
        $this->assertSame(10, (int) $this->row(2)->processing_time, 'without a choice: what the store page promises');
        $this->step($this->order(3), 'accept', ['minutes' => 9999])->assertStatus(422);
    }

    public function test_an_order_for_later_is_only_accepted(): void
    {
        $this->order(1, ['scheduled' => 1, 'schedule_at' => now()->addHours(3)]);
        $this->step(1, 'later')->assertOk();
        $this->assertSame(['confirmed', null], [$this->row(1)->order_status, $this->row(1)->processing]);
        $this->assertSame([], $this->board());
    }

    public function test_ready_and_finished_follow_the_rules(): void
    {
        $this->order(1, ['order_status' => 'processing']);
        $this->step(1, 'ready')->assertOk();
        $this->assertSame('handover', $this->row(1)->order_status);
        $this->step(1, 'done', ['otp' => '4321'])->assertStatus(422); // the rider finishes it
        $this->assertSame('handover', $this->row(1)->order_status);

        // Collected by the customer: asks for the code. The bookkeeping is there already, so no new one is made.
        $this->order(2, ['order_status' => 'handover', 'order_type' => 'take_away']);
        DB::table('order_transactions')->insert(['order_id' => 2, 'vendor_id' => 1]);
        $this->step(2, 'done')->assertStatus(422)->assertJson(['message' => __('panel.no_code')]);
        $this->step(2, 'done', ['otp' => '1111'])->assertStatus(422)->assertJson(['message' => __('panel.no_code_wrong')]);
        DB::statement('alter table stores add column order_count integer default 0');
        DB::statement('alter table items add column order_count integer default 0');
        $this->step(2, 'done', ['otp' => '4321'])->assertOk();
        $this->assertSame(['delivered', 'paid'], [$this->row(2)->order_status, $this->row(2)->payment_status]);
        $this->step(2, 'cancel', ['reason' => 'x'])->assertStatus(422);
        $this->assertSame('delivered', $this->row(2)->order_status);
    }

    public function test_cancelling_a_paid_order_gives_the_money_back_once(): void
    {
        $this->order(1, ['payment_method' => 'wallet', 'payment_status' => 'paid']);
        $this->step(1, 'cancel')->assertStatus(422); // says why
        $this->step(1, 'cancel', ['reason' => 'Closed'])->assertOk();
        $this->assertSame(['canceled', 'store', 'Closed'], [$this->row(1)->order_status, $this->row(1)->canceled_by, $this->row(1)->cancellation_reason]);
        $this->assertEquals(400, DB::table('admin_wallets')->value('digital_received'));
        $this->step(1, 'cancel', ['reason' => 'Closed'])->assertStatus(422);
        $this->assertEquals(400, DB::table('admin_wallets')->value('digital_received'));

        $this->order(2, ['order_status' => 'confirmed', 'confirmed' => now()]);
        $this->step(2, 'cancel', ['reason' => 'x'])->assertStatus(422);
        config(['canceled_by_store' => false]);
        $this->step($this->order(3), 'cancel', ['reason' => 'x'])->assertStatus(422);
        $this->assertSame(['confirmed', 'pending'], [$this->row(2)->order_status, $this->row(3)->order_status]);
    }

    public function test_the_order_page_shows_everything_and_only_the_stores_own_orders(): void
    {
        $this->order(1, ['order_status' => 'delivered', 'payment_status' => 'paid', 'transaction_reference' => 'TX-9', 'delivered' => now(), 'delivery_address' => json_encode(['address' => '9 Road 9', 'floor' => '3', 'latitude' => '29.9', 'longitude' => '31.2'])]);
        $this->order(2, ['store_id' => 2]);
        $this->order(3, ['order_status' => 'canceled', 'canceled' => now(), 'canceled_by' => 'store', 'cancellation_reason' => 'The kitchen is full']);

        $this->get('/vendor-panel/order/details/1')->assertOk()->assertSee('Dish1')->assertSee('Mona Adel')->assertSee('TX-9')->assertSee('9 Road 9')->assertSee('q=29.9,31.2', false)
            ->assertSee('order/details/3', false)->assertDontSee('order/details/2', false) // next: never another store's
            ->assertSee(__('panel.order_step_delivered'))->assertDontSee(__('panel.order_on_board'))->assertDontSee('od-amount');
        $this->get('/vendor-panel/order/details/3')->assertOk()->assertSee('The kitchen is full')->assertSee(__('panel.order_by_store'));
        foreach ([2, 99] as $id) {
            $this->get("/vendor-panel/order/details/$id")->assertRedirect(route('vendor.order.list', 'all'))->assertSessionHas('panel_said', __('panel.order_none'));
        }
        $this->get('/vendor-panel/order/list/all')->assertOk()->assertSee(__('panel.orders_canceled'))->assertDontSee('panel.orders_');
        $this->get('/vendor-panel/order/generate-invoice/1')->assertRedirect(route('vendor.order.board.receipt', ['id' => 1, 'print' => 1]));
    }

    public function test_the_order_page_opens_a_running_order_on_the_board_and_changes_nothing(): void
    {
        $this->order(1, ['prescription_order' => 1]);
        $this->get('/vendor-panel/order/details/1')->assertOk()->assertSee(route('vendor.order.board') . '#1', false)->assertSee('od-amount');
        $this->post('/vendor-panel/order/status', ['id' => 1, 'order_status' => 'confirmed'])->assertNotFound();
        $this->assertSame('pending', $this->row(1)->order_status);
    }

    public function test_nothing_of_another_stores_order_can_be_seen_or_changed(): void
    {
        $this->order(1);
        $this->order(2, ['store_id' => 2]);
        foreach (['accept', 'later', 'ready', 'done', 'cancel'] as $step) {
            $this->step(2, $step, ['reason' => 'x', 'otp' => '4321'])->assertNotFound();
        }
        $this->get('/vendor-panel/order/board/2')->assertNotFound();
        $this->get('/vendor-panel/order/board/2/receipt')->assertNotFound();
        $this->postJson('/vendor-panel/order/board/2/item/2')->assertNotFound();
        $this->postJson('/vendor-panel/order/board/1/item/2')->assertNotFound();
        $this->postJson('/vendor-panel/order/update-order-amount', ['order_id' => 2, 'order_amount' => 1])->assertStatus(422);
        $this->assertSame(['pending', '100'], [$this->row(2)->order_status, $this->row(2)->order_amount]);
        $this->assertNull(DB::table('order_details')->find(2)->unavailable_status);

        $this->postJson('/vendor-panel/order/board/seen', ['ids' => [2]])->assertOk();
        $this->assertNull(cache()->get('store-order-seen:2'), 'the other store still hears its order');
    }

    public function test_an_employee_without_the_orders_permission_can_do_nothing_here(): void
    {
        $this->order(1);
        DB::table('employee_roles')->insert(['id' => 1, 'name' => 'R', 'modules' => json_encode(['item']), 'store_id' => 1, 'status' => 1]);
        DB::table('vendor_employees')->insert(['id' => 1, 'vendor_id' => 1, 'store_id' => 1, 'f_name' => 'Sara', 'employee_role_id' => 1, 'is_logged_in' => 1, 'status' => 1]);
        auth('vendor')->logout();
        $this->actingAs(VendorEmployee::find(1), 'vendor_employee');
        $this->getJson('/vendor-panel/order/board/data')->assertRedirect();
        $this->get('/vendor-panel/order/board/1')->assertRedirect();
        $this->step(1, 'accept')->assertRedirect();
        $this->postJson('/vendor-panel/order/board/1/item/1')->assertRedirect();
        $this->postJson('/vendor-panel/order/board/seen', ['ids' => [1]])->assertRedirect();
        $this->postJson('/vendor-panel/order/board/live', ['socket_id' => '1.1', 'channel_name' => 'private-store.1'])->assertRedirect();
        $this->assertSame('pending', $this->row(1)->order_status);
        DB::table('employee_roles')->update(['modules' => json_encode(['order'])]);
        $this->actingAs(VendorEmployee::find(1), 'vendor_employee');
        $this->step(1, 'accept')->assertOk();
    }

    public function test_the_sound_goes_on_until_someone_at_the_store_reacts(): void
    {
        $this->order(1);
        $this->order(2);
        $this->order(3, ['order_status' => 'confirmed', 'confirmed' => now()]); // accepted in the store app
        $this->order(4, ['store_id' => 2]);
        $this->assertSame(2, $this->waiting());
        DB::table('orders')->update(['checked' => 1]); // an admin opened the order list
        $this->get('/vendor-panel/order/list/all')->assertOk();
        $this->board();
        $this->assertSame(2, $this->waiting(), 'looking at a list is no reaction');
        $this->get('/vendor-panel/order/board/1')->assertOk()->assertSee('Dish1');
        $this->assertSame(1, $this->waiting());
        $this->postJson('/vendor-panel/order/board/seen', ['ids' => [2]])->assertOk();
        $this->assertSame(0, $this->waiting());
        $this->order(5);
        $this->assertSame(1, $this->waiting(), 'the next order is heard again');
        $this->step(5, 'accept')->assertOk();
        $this->assertSame(0, $this->waiting());
    }

    public function test_the_live_connection_is_for_the_stores_own_channel_only(): void
    {
        config(['broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's']);
        $listen = fn (string $channel, string $socket = '12.34') => $this->postJson('/vendor-panel/order/board/live', ['socket_id' => $socket, 'channel_name' => $channel]);
        $own = (new StoreOrderChanged(1, 1, null, null))->broadcastOn()->name;
        $listen($own)->assertOk()->assertJson(['auth' => 'k:' . hash_hmac('sha256', "12.34:$own", 's')]);
        foreach (['private-store.2', 'private-store.1.2', 'store.1', 'private-store.', 'presence-store.1'] as $other) {
            $listen($other)->assertStatus(403);
        }
        $listen($own, '12.34:private-store.2')->assertStatus(403);
    }

    public function test_the_customer_is_asked_about_an_item_that_ran_out(): void
    {
        $this->order(1);
        $this->postJson('/vendor-panel/order/board/1/item/1')->assertOk();
        $this->assertSame('waiting', DB::table('order_details')->find(1)->unavailable_status);
        $this->order(2, ['order_status' => 'picked_up']);
        $this->postJson('/vendor-panel/order/board/2/item/2')->assertStatus(422);
    }

    public function test_history_finds_orders_and_old_addresses_lead_to_the_board(): void
    {
        $this->order(1, ['order_status' => 'delivered']);
        $this->order(2, ['order_status' => 'canceled']);
        $this->order(3, ['order_status' => 'delivered', 'user_id' => null]);
        $this->order(4, ['order_status' => 'delivered', 'store_id' => 2]);
        $shown = fn (string $address) => preg_match_all('/<bdi>#(\d+)/', $this->get("/vendor-panel/order/list/$address")->assertOk()->getContent(), $found) ? collect($found[1])->sort()->values()->all() : [];
        $this->assertSame(['1', '2', '3'], $shown('all'));
        $this->assertSame(['2'], $shown('canceled'));
        $this->assertSame(['1', '3'], $shown('delivered'));
        $this->assertSame(['1', '2'], $shown('all?search=mona'));
        $this->assertSame(['3'], $shown('all?search=%233'));
        foreach (['pending', 'confirmed', 'cooking', 'ready_for_delivery', 'item_on_the_way'] as $old) {
            $this->get("/vendor-panel/order/list/$old")->assertRedirect(route('vendor.order.board'));
        }
    }
}
