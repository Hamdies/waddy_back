<?php

namespace Tests\Unit;

use App\Services\AdminPanel\MoneyReports;
use App\Services\AdminPanel\PayoutDesk;
use App\Services\AutomaticPayouts;
use App\Services\Payouts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Money in the admin (AD-4): payouts are decided once, cash is taken in once, and reports count what they counted before. */
class AdminMoneyTest extends VendorApiTestCase
{
    /** Columns; the ones after | are amounts. */
    private const TABLES_TOO = [
        'orders' => 'store_id user_id is_guest order_status order_type payment_method payment_status module_id zone_id schedule_at scheduled delivery_man_id|order_amount delivery_charge dm_tips total_tax_amount',
        'order_details' => 'order_id item_id|quantity price discount_on_item', 'order_taxes' => 'order_id order_type store_id tax_name|tax_rate tax_amount',
        'order_transactions' => 'vendor_id delivery_man_id order_id status zone_id module_id|order_amount store_amount admin_commission original_delivery_charge dm_tips delivery_fee_comission additional_charge admin_expense',
        'expenses' => 'type order_id store_id user_id created_by description|amount', 'subscription_transactions' => 'store_id is_trial|paid_amount', 'taxes' => 'name is_active|tax_rate',
        'refunds' => 'order_id refund_status|refund_amount', 'currencies' => 'currency_code currency_symbol',
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status',
        'withdraw_requests' => 'vendor_id delivery_man_id admin_id type transaction_note withdrawal_method_id withdrawal_method_fields|amount approved', 'withdrawal_methods' => 'method_name method_fields is_active is_default',
        'store_wallets' => 'vendor_id|total_earning total_withdrawn pending_withdraw collected_cash', 'delivery_man_wallets' => 'delivery_man_id|total_earning total_withdrawn pending_withdraw collected_cash',
        'admin_wallets' => 'admin_id|manual_received', 'account_transactions' => 'from_type from_id method ref type created_by admin_id|amount current_balance', 'provide_d_m_earnings' => 'delivery_man_id method ref admin_id|amount',
        'disbursements' => 'title status created_for|total_amount', 'disbursement_details' => 'disbursement_id store_id delivery_man_id payment_method status admin_id|disbursement_amount',
        'disbursement_withdrawal_methods' => 'store_id delivery_man_id withdrawal_method_id method_name method_fields is_default', 'user_notifications' => 'data user_id vendor_id delivery_man_id status', 'store_devices' => 'store_id vendor_id fcm_token platform language', 'store_news' => 'store_id kind about_id words',
        'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id last_message_time resolved_at', 'messages' => 'conversation_id sender_id message', 'user_infos' => 'user_id vendor_id deliveryman_id',
        'users' => 'f_name l_name phone email image', 'temp_products' => 'name store_id module_id is_rejected', 'offline_payments' => 'order_id status', 'store_documents' => 'store_id type status expires_at', 'module_zone' => 'module_id zone_id',
    ];

    private const BANK = '{"bank_name":"CIB","account_number":"1000200030"}';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            [$words, $amounts] = array_pad(explode('|', $columns), 2, '');
            if (!Schema::hasTable($table)) {
                Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            }
            foreach (['string' => $words, 'float' => $amounts] as $type => $names) {
                foreach (array_filter(explode(' ', $names)) as $name) {
                    if (!Schema::hasColumn($table, $name)) {
                        Schema::table($table, fn ($t) => $type === 'float' ? $t->float($name)->nullable()->default($table === 'disbursements' || str_contains($table, 'wallet') ? 0 : null) : $t->string($name)->nullable());
                    }
                }
            }
        }
        foreach (['stores' => ['active', 'push_prefs'], 'delivery_men' => ['application_status', 'active', 'current_orders', 'fcm_token', 'type', 'earning', 'email'], 'zones' => ['display_name', 'coordinates'], 'modules' => ['variant'], 'vendors' => ['status', 'bank_name', 'branch', 'holder_name', 'account_no', 'email'], 'items' => ['avg_rating', 'rating_count']] as $table => $columns) {
            foreach ($columns as $column) {
                if (!Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn ($t) => $t->string($column)->nullable());
                }
            }
        }
        foreach (['temp_products', 'store_wallets', 'delivery_man_wallets', 'orders', 'order_details', 'disbursement_withdrawal_methods', 'withdrawal_methods'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('delivery_men')->update(['store_id' => null, 'zone_id' => 1, 'status' => 1, 'type' => 'zone_wise', 'earning' => 1]);
        $roles = [1 => null, 2 => ['withdraw_list', 'report'], 3 => ['banner'], 4 => ['account'], 5 => ['provide_dm_earning', 'collect_cash']];
        foreach ($roles as $id => $modules) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'l_name' => 'X', 'email' => "a$id@x.test", 'phone' => "0100000000$id", 'password' => 'x', 'role_id' => $id, 'is_logged_in' => 1]);
        }
        DB::table('store_wallets')->insert([['vendor_id' => 1, 'total_earning' => 5000], ['vendor_id' => 2, 'total_earning' => 900]]);
        DB::table('delivery_man_wallets')->insert([['delivery_man_id' => 1, 'total_earning' => 800, 'collected_cash' => 100], ['delivery_man_id' => 2, 'total_earning' => 50, 'collected_cash' => 300]]);
        DB::table('admin_wallets')->insert(['admin_id' => 1, 'manual_received' => 0]);
        Http::fake();
        Storage::fake('public');
        DB::connection()->getPdo()->sqliteCreateFunction('ST_AsText', fn ($shape) => $shape);
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        Model::clearBootedModels();
        $this->as(1);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        Model::clearBootedModels();
        parent::tearDown();
    }

    private function as(int $id): self
    {
        auth('admin')->forgetUser();
        $this->actingAs(\App\Models\Admin::withoutGlobalScopes()->find($id), 'admin')->withHeaders(['Sec-Fetch-Site' => 'same-origin']);

        return $this;
    }

    private function asks(int $vendor, float $amount, array $with = []): int
    {
        $id = DB::table('withdraw_requests')->insertGetId($with + ['vendor_id' => $vendor, 'amount' => $amount, 'approved' => 0, 'type' => 'manual', 'withdrawal_method_fields' => self::BANK, 'created_at' => now(), 'updated_at' => now()]);
        if (($with['approved'] ?? 0) !== 2) {
            DB::table('store_wallets')->where('vendor_id', $vendor)->increment(($with['approved'] ?? 0) === 1 ? 'total_withdrawn' : 'pending_withdraw', $amount);
        }

        return $id;
    }

    private function line(string $of, int $id, float $amount): int
    {
        DB::table('disbursements')->insertOrIgnore(['id' => 1001, 'title' => 'List', 'status' => 'pending']);
        DB::table($of === 'store' ? 'store_wallets' : 'delivery_man_wallets')->where($of === 'store' ? 'vendor_id' : 'delivery_man_id', $id)->increment('pending_withdraw', $amount);

        return DB::table('disbursement_details')->insertGetId([$of === 'store' ? 'store_id' : 'delivery_man_id' => $id, 'disbursement_id' => 1001, 'disbursement_amount' => $amount, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function wallet(int $vendor = 1): array
    {
        $wallet = DB::table('store_wallets')->where('vendor_id', $vendor)->first();

        return [(float) $wallet->total_withdrawn, (float) $wallet->pending_withdraw, (float) $wallet->collected_cash];
    }

    private function decide(string $payout, bool $pay, ?string $reason = null, string $who = 'store')
    {
        return $this->postJson('/admin/money/payouts/decide', ['who' => $who, 'payout' => $payout, 'pay' => $pay, 'reason' => $reason]);
    }

    // ----------------------------------------------------------------- payouts

    public function test_a_payout_is_decided_once(): void
    {
        $id = $this->asks(1, 1200);
        $this->as(2)->decide("request-$id", true)->assertOk()->assertJsonFragment(['message' => __('admin.pay_done', ['name' => DB::table('stores')->where('vendor_id', 1)->value('name'), 'amount' => \App\Services\StoreOrderBoard::money(1200)])]);
        $this->assertSame([1200.0, 0.0, 0.0], $this->wallet());
        $this->decide("request-$id", true)->assertStatus(422)->assertJson(['message' => __('admin.pay_already')]);
        $this->decide("request-$id", false, 'bank')->assertStatus(422);
        $this->assertSame([1200.0, 0.0, 0.0], $this->wallet());
        $row = DB::table('withdraw_requests')->find($id);
        $this->assertEquals([1, 2, null], [$row->approved, $row->admin_id, $row->transaction_note]);
        $this->get("/admin/money/payouts?open=request-$id")->assertOk()->assertSee('Admin2 X')->assertDontSee('mo-sure');
        $this->decide('request-999', true)->assertStatus(422)->assertJson(['message' => __('admin.pay_none')]);
    }

    public function test_the_title_counts_right_in_both_languages(): void
    {
        foreach ([1 => ['1 payout to decide', 'تحويل واحد ينتظر قرارك'], 2 => ['2 payouts to decide', 'تحويلان ينتظران قرارك'], 3 => ['3 payouts to decide', '3 تحويلات تنتظر قرارك'], 11 => ['11 payouts to decide', '11 تحويلًا ينتظر قرارك']] as $count => $titles) {
            while (PayoutDesk::total()['count'] < $count) {
                $this->asks(1, 10);
            }
            foreach (['en', 'ar'] as $i => $language) {
                $this->withSession(['local' => $language])->get('/admin/money/payouts')->assertSee("<h1>$titles[$i]</h1>", false);
            }
        }
    }

    public function test_a_payout_shows_its_piastres(): void
    {
        config(['round_up_to_digit' => 0]);
        $id = $this->asks(1, 1200.75);
        $this->get("/admin/money/payouts?open=request-$id")->assertOk()->assertSee('1,200.75')->assertDontSee('1,201');
        $this->assertStringContainsString('1,200.75', $this->decide("request-$id", true)->assertOk()->json('message'));
        $this->assertSame(0, config('round_up_to_digit'));
        $this->assertStringNotContainsString('.', \App\Services\StoreOrderBoard::exact(1200));
    }

    public function test_a_refused_payout_goes_back_with_a_reason_in_both_languages(): void
    {
        $id = $this->asks(1, 1200);
        $this->decide("request-$id", false)->assertStatus(422)->assertJson(['message' => __('admin.payno_why')]);
        $this->assertSame(0, (int) DB::table('withdraw_requests')->where('id', $id)->value('approved'));
        $this->decide("request-$id", false, 'bank')->assertOk();
        $this->assertSame([0.0, 0.0, 0.0], $this->wallet());
        $note = DB::table('withdraw_requests')->where('id', $id)->value('transaction_note');
        $this->assertStringContainsString(__('admin.payno_bank', [], 'ar'), $note);
        $this->assertStringContainsString(__('admin.payno_bank', [], 'en'), $note);
        $own = $this->asks(1, 90);
        $this->decide("request-$own", false, 'Call us first')->assertOk();
        $this->assertSame('Call us first', DB::table('withdraw_requests')->where('id', $own)->value('transaction_note'));
    }

    public function test_a_payout_the_balance_does_not_cover_can_only_be_refused(): void
    {
        $id = $this->asks(1, 1200);
        DB::table('store_wallets')->where('vendor_id', 1)->update(['total_earning' => 700]);
        $this->get('/admin/money/payouts')->assertSee(__('admin.pay_short'))->assertSee(__('admin.pay_short_tag'));
        $this->decide("request-$id", true)->assertStatus(422)->assertJson(['message' => __('admin.pay_short')]);
        $this->assertSame([0.0, 1200.0, 0.0], $this->wallet());
        $this->decide("request-$id", false, 'twice')->assertOk();
    }

    /** S4 */
    public function test_an_unusual_payout_says_why(): void
    {
        $tags = fn (int $id) => array_column(PayoutDesk::hints(collect([PayoutDesk::find('store', 'request', $id)]))["request-$id"], 'title');
        $first = $this->asks(1, 300);
        $this->assertSame([__('admin.pay_first')], $tags($first));
        foreach ([100, 120, 110] as $i => $amount) {
            $this->asks(1, $amount, ['approved' => 1, 'created_at' => now()->subDays(30 - $i)]);
        }
        $this->assertSame([__('admin.pay_large')], $tags($first));
        $same = $this->asks(1, 160);
        $this->assertSame([__('admin.pay_same')], $tags($same));
        $moved = $this->asks(1, 100, ['withdrawal_method_fields' => '{"bank_name":"CIB","account_number":"9999"}']);
        $this->assertSame([__('admin.pay_moved'), __('admin.pay_same')], $tags($moved));
        $spaced = $this->asks(1, 100, ['withdrawal_method_fields' => '{"account_number":"1000 2000 30","bank_name":"cib"}']);
        $this->assertSame([__('admin.pay_same')], $tags($spaced));
        foreach ([1, 2, 3] as $order) {
            DB::table('orders')->insert(['id' => $order, 'store_id' => 1, 'order_status' => 'delivered', 'order_type' => 'delivery', 'created_at' => now()]);
            DB::table('refunds')->insert(['order_id' => $order, 'refund_status' => 'pending', 'created_at' => now()]);
        }
        $this->assertSame([__('admin.pay_angry', ['count' => 3]), __('admin.pay_same')], $tags($same));
        $this->get("/admin/money/payouts?open=request-$first")->assertOk()->assertSee(__('admin.pay_large'))->assertSee(__('admin.pay_angry_tag'));
    }

    public function test_the_parts_of_the_balance_add_up(): void
    {
        $this->asks(1, 500, ['approved' => 1, 'created_at' => now()->subDays(3)]);
        DB::table('order_transactions')->insert(['vendor_id' => 1, 'order_id' => 1, 'order_amount' => 1000, 'admin_commission' => 150, 'store_amount' => 830, 'created_at' => now()->subDay()]);
        DB::table('order_transactions')->insert(['vendor_id' => 1, 'order_id' => 2, 'order_amount' => 400, 'admin_commission' => 60, 'store_amount' => 340, 'status' => 'refunded_with_delivery_charge', 'created_at' => now()->subDay()]);
        DB::table('store_wallets')->where('vendor_id', 1)->update(['collected_cash' => 70]);
        $this->line('store', 1, 40);
        $id = $this->asks(1, 1200);
        $sum = PayoutDesk::detail(PayoutDesk::find('store', 'request', $id))['sum'];
        $this->assertSame([1000.0, -150.0, -20.0, 3670.0, -70.0, -40.0, 4390.0, -1200.0, 3190.0], array_column($sum, 1));
        $run = 0;
        foreach ($sum as [$label, $amount, $total]) {
            $total ? $this->assertEqualsWithDelta($run, $amount, .001, $label) : $run += $amount;
        }
    }

    public function test_everybody_sees_the_payouts_of_their_own_boxes(): void
    {
        $request = $this->asks(1, 500);
        $line = $this->line('store', 2, 80);
        $rider = $this->line('rider', 1, 60);
        $keys = function (string $address) {
            preg_match_all('/<li data-key="([^"]+)">/', $this->get($address)->assertOk()->getContent(), $found);

            return $found[1];
        };
        $this->assertSame(["request-$request", "line-$line"], $keys('/admin/money/payouts'));
        $this->assertSame(["line-$rider", 'balance-1'], $keys('/admin/money/payouts?who=rider'));
        $this->assertSame(['count' => 3, 'sum' => 640.0], PayoutDesk::total());

        $this->as(2);
        $this->assertSame(["request-$request"], $keys('/admin/money/payouts'));
        $this->assertSame(1, PayoutDesk::total()['count']);
        $this->get('/admin/money/payouts?who=rider')->assertForbidden();
        $this->get("/admin/money/payouts?open=line-$line")->assertForbidden();
        $this->decide("line-$line", true)->assertForbidden();
        $this->postJson('/admin/money/payouts/sent', ['who' => 'store', 'seen' => 'x'])->assertForbidden();

        $this->as(4);
        $this->assertSame(["line-$line"], $keys('/admin/money/payouts'));
        $this->assertSame(["line-$rider"], $keys('/admin/money/payouts?who=rider'));
        $this->decide("request-$request", true)->assertForbidden();
        $this->as(5);
        $this->assertSame(['balance-1'], $keys('/admin/money/payouts'));
        $this->as(3)->getJson('/admin/money/payouts')->assertForbidden();
        $this->decide("request-$request", true)->assertForbidden();
        $this->assertSame([0.0, 500.0, 0.0], $this->wallet());
    }

    public function test_an_admin_of_one_zone_works_on_that_zone(): void
    {
        DB::table('admins')->where('id', 2)->update(['zone_id' => 1]);
        DB::table('stores')->update(['zone_id' => 1]);
        DB::table('stores')->where('vendor_id', 2)->update(['zone_id' => 9]);
        $mine = $this->asks(1, 500);
        $other = $this->asks(2, 200);
        $this->as(2)->get('/admin/money/payouts')->assertOk()->assertSee("request-$mine")->assertDontSee("request-$other");
        $this->decide("request-$other", true)->assertStatus(422)->assertJson(['message' => __('admin.pay_none')]);
        $this->assertSame([0.0, 200.0, 0.0], $this->wallet(2));
    }

    public function test_all_automatic_payouts_are_marked_together_when_they_are_what_was_seen(): void
    {
        $this->line('store', 1, 100);
        $this->line('store', 2, 80);
        $seen = \App\Http\Controllers\Admin\MoneyController::seen(PayoutDesk::automatic('store'));
        $this->get('/admin/money/payouts')->assertSee($seen);
        $new = $this->line('store', 1, 5);
        $this->postJson('/admin/money/payouts/sent', ['who' => 'store', 'seen' => $seen])->assertStatus(422)->assertJson(['message' => __('admin.pay_changed')]);
        $this->assertSame(3, DB::table('disbursement_details')->where('status', 'pending')->count());
        DB::table('disbursement_details')->delete($new);
        DB::table('store_wallets')->where('vendor_id', 1)->decrement('pending_withdraw', 5);
        $this->postJson('/admin/money/payouts/sent', ['who' => 'store', 'seen' => $seen])->assertOk();
        $this->assertSame([[100.0, 0.0, 0.0], [80.0, 0.0, 0.0]], [$this->wallet(1), $this->wallet(2)]);
        $this->assertSame('completed', DB::table('disbursements')->value('status'));
        $this->postJson('/admin/money/payouts/sent', ['who' => 'store', 'seen' => $seen])->assertStatus(422);
        $this->assertSame([1], DB::table('disbursement_details')->pluck('admin_id')->unique()->map(fn ($id) => (int) $id)->values()->all());
        // Each is one line of what was decided, although its payment is a request too.
        preg_match_all('/<li data-key="([^"]+)">/', $this->get('/admin/money/payouts?show=decided')->getContent(), $found);
        $this->assertCount(2, $found[1]);
    }

    public function test_one_automatic_payout_can_be_refused_and_its_list_follows(): void
    {
        $one = $this->line('store', 1, 100);
        $this->line('store', 2, 80);
        $this->decide("line-$one", false)->assertOk();
        $this->assertSame([0.0, 0.0, 0.0], $this->wallet(1));
        $this->assertSame('partially_completed', DB::table('disbursements')->value('status'));
        $this->decide("line-$one", true)->assertStatus(422);
    }

    public function test_a_rider_gets_what_is_not_already_on_its_way(): void
    {
        $this->line('rider', 1, 600);
        $give = fn (float $amount, string $once) => $this->as(5)->postJson('/admin/money/payouts/give', ['id' => 1, 'amount' => $amount, 'method' => 'bank', 'ref' => 'T1', 'once' => $once]);
        $give(300, 'form-one')->assertStatus(422)->assertJson(['message' => __('admin.pay_over')]);
        $give(200, 'form-one')->assertOk();
        $give(200, 'form-two')->assertStatus(422);
        $this->assertSame(1, DB::table('provide_d_m_earnings')->count());
        $this->assertEquals(5, DB::table('provide_d_m_earnings')->value('admin_id'));
        $give(-5, 'form-three')->assertStatus(422);
        $this->assertFalse(Payouts::giveRider(1, -5, 'cash', null));
    }

    public function test_the_nightly_list_has_everyone_with_bank_details_and_enough(): void
    {
        DB::table('business_settings')->insert(['key' => 'store_disbursement_min_amount', 'value' => '1000']);
        foreach ([1, 2] as $store) {
            DB::table('disbursement_withdrawal_methods')->insert(['store_id' => $store, 'method_name' => 'Bank', 'method_fields' => self::BANK, 'is_default' => 1]);
        }
        DB::table('store_wallets')->where('vendor_id', 1)->update(['pending_withdraw' => 300, 'collected_cash' => 200]);
        $this->artisan('store:disbursement')->assertSuccessful();
        $line = DB::table('disbursement_details')->sole();
        $this->assertEquals([1, 4500], [$line->store_id, $line->disbursement_amount]);
        $this->assertSame([0.0, 4800.0, 200.0], $this->wallet());
        $this->assertEquals(4500, DB::table('disbursements')->value('total_amount'));
        $this->assertNull(AutomaticPayouts::make('store'));
        $this->assertNull(AutomaticPayouts::make('delivery_man')); // no bank details
        $this->assertSame(1, DB::table('disbursements')->count());
    }

    // -------------------------------------------------------------------- cash

    public function test_cash_is_taken_in_once_and_never_more_than_is_held(): void
    {
        $take = fn (float $amount, string $once, string $who = 'rider', int $id = 2) => $this->as(5)->postJson('/admin/money/cash/collect', ['who' => $who, 'id' => $id, 'amount' => $amount, 'method' => 'cash', 'once' => $once]);
        $take(301, 'window-one')->assertStatus(422)->assertJson(['message' => __('admin.cash_over')]);
        $take(-20, 'window-one')->assertStatus(422);
        $take(100, 'window-one')->assertOk();
        $take(100, 'window-one')->assertStatus(422)->assertJson(['message' => __('admin.money_twice')]);
        $this->assertEquals([200, 100], [DB::table('delivery_man_wallets')->where('delivery_man_id', 2)->value('collected_cash'), DB::table('admin_wallets')->value('manual_received')]);
        $taken = DB::table('account_transactions')->sole();
        $this->assertSame('collected', $taken->type);
        $this->assertEquals(['deliveryman', 2, 100, 300, 5], [$taken->from_type, $taken->from_id, $taken->amount, $taken->current_balance, $taken->admin_id]);
        DB::table('store_wallets')->where('vendor_id', 2)->update(['collected_cash' => 55.5]);
        $take(55.5, 'window-two', 'store', 2)->assertOk();
        $this->assertSame(0.0, $this->wallet(2)[2]);
        $this->as(2)->postJson('/admin/money/cash/collect', ['who' => 'rider', 'id' => 2, 'amount' => 1, 'method' => 'cash', 'once' => 'window-three'])->assertForbidden();
        $this->as(1)->get('/admin/money/cash?show=taken')->assertOk()->assertSee('Admin5 X');
    }

    public function test_the_ones_over_the_limit_stand_out(): void
    {
        $this->assertStringNotContainsString(__('admin.cash_is_over'), $this->get('/admin/money/cash')->assertOk()->getContent());
        DB::table('business_settings')->insert([['key' => 'cash_in_hand_overflow_delivery_man', 'value' => '1'], ['key' => 'dm_max_cash_in_hand', 'value' => '200']]);
        // 300 in hand, 50 earned: owes 250. The other holds 100 and earned 800.
        $this->assertSame(1, substr_count($this->get('/admin/money/cash')->getContent(), __('admin.cash_is_over')));
        $this->assertSame(['count' => 2, 'sum' => 400.0], \App\Services\AdminPanel\CashDesk::total('rider'));
    }

    public function test_the_old_store_page_still_takes_cash_in(): void
    {
        DB::table('store_wallets')->where('vendor_id', 1)->update(['collected_cash' => 90]);
        $send = fn ($amount) => $this->postJson('/admin/transactions/account-transaction/store', ['type' => 'store', 'store_id' => 1, 'method' => 'cash', 'amount' => $amount]);
        $this->assertArrayHasKey('errors', $send(91)->assertOk()->json());
        $this->assertArrayHasKey('errors', $send(-91)->assertOk()->json());
        $this->assertSame(200, $send(90)->assertOk()->json());
        $this->assertSame(0.0, $this->wallet()[2]);
    }

    // ----------------------------------------------------------------- methods

    public function test_ways_to_receive_money(): void
    {
        $save = fn (array $with) => $this->postJson('/admin/money/methods/save', $with + ['fields' => [['name' => 'Account number', 'type' => 'number', 'hint' => '1000', 'needed' => true], ['name' => 'Branch', 'type' => 'odd']]]);
        $save(['name' => 'Bank'])->assertOk();
        $save(['name' => 'Bank'])->assertStatus(422);
        $save(['name' => 'Wallet'])->assertOk();
        [$bank, $wallet] = DB::table('withdrawal_methods')->orderBy('id')->get()->all();
        $this->assertEquals([1, 0], [$bank->is_default, $wallet->is_default]);
        $this->assertSame([['input_type' => 'number', 'input_name' => 'account_number', 'placeholder' => '1000', 'is_required' => 1], ['input_type' => 'string', 'input_name' => 'branch', 'placeholder' => 'Branch', 'is_required' => 0]], json_decode($bank->method_fields, true));
        $set = fn (int $id, string $to) => $this->postJson('/admin/money/methods/set', ['id' => $id, 'to' => $to]);
        $set($bank->id, 'away')->assertStatus(422);
        $set($wallet->id, 'off')->assertOk();
        $set($wallet->id, 'usual')->assertOk();
        $this->assertEquals([[0, 1], [1, 1]], DB::table('withdrawal_methods')->orderBy('id')->get()->map(fn ($way) => [$way->is_default, $way->is_active])->all());
        $set($bank->id, 'away')->assertOk();
        $this->get('/admin/money/methods')->assertOk()->assertSee('Wallet')->assertDontSee('>Bank<', false);
        $this->as(2)->postJson('/admin/money/methods/set', ['id' => $wallet->id, 'to' => 'off'])->assertForbidden();
    }

    // ----------------------------------------------------------------- reports

    /** Two stores, one refund, one refund asked, one cancelled, one still open; and one order a year ago. */
    private function sales(): void
    {
        $this->travelTo('2026-05-20 12:00:00');
        DB::table('stores')->update(['zone_id' => 1, 'module_id' => 1]);
        $orders = [
            // id, store, state, total, delivery, tips, tax, transaction: Waddy, store, rider, of delivery, service, paid by Waddy, status
            [1, 1, 'delivered', 200, 20, 5, 10, [40, 145, 18, 2, 4, 3, null]],
            [2, 1, 'refunded', 100, 20, 0, 5, [25, 60, 18, 2, 0, 0, 'refunded_with_delivery_charge']],
            [3, 2, 'refund_requested', 300, 20, 0, 15, [50, 230, 18, 2, 0, 0, null]],
            [4, 2, 'canceled', 80, 20, 0, 4, null], [5, 2, 'processing', 60, 20, 0, 3, null],
            [6, 1, 'delivered', 500, 20, 0, 25, [80, 400, 18, 2, 0, 0, null]],
        ];
        foreach ($orders as [$id, $store, $state, $total, $delivery, $tips, $tax, $told]) {
            $at = $id === 6 ? now()->subYear() : now()->subHours($id);
            DB::table('orders')->insert(['id' => $id, 'store_id' => $store, 'user_id' => 7, 'order_status' => $state, 'order_type' => 'delivery', 'payment_method' => 'cash_on_delivery', 'order_amount' => $total, 'delivery_charge' => $delivery, 'dm_tips' => $tips, 'total_tax_amount' => $tax, 'module_id' => 1, 'zone_id' => 1, 'schedule_at' => $at, 'created_at' => $at]);
            if ($told) {
                DB::table('order_transactions')->insert(['order_id' => $id, 'vendor_id' => $store, 'zone_id' => 1, 'module_id' => 1, 'order_amount' => $total, 'admin_commission' => $told[0], 'store_amount' => $told[1], 'original_delivery_charge' => $told[2], 'dm_tips' => $tips, 'delivery_fee_comission' => $told[3], 'additional_charge' => $told[4], 'admin_expense' => $told[5], 'status' => $told[6], 'created_at' => $at]);
            }
            DB::table('order_details')->insert(['order_id' => $id, 'item_id' => 1, 'quantity' => 2, 'price' => 50, 'discount_on_item' => 5, 'created_at' => $at]);
        }
        DB::table('order_taxes')->insert([['order_id' => 1, 'order_type' => \App\Models\Order::class, 'tax_name' => 'VAT', 'tax_rate' => 5, 'tax_amount' => 10], ['order_id' => 2, 'order_type' => \App\Models\Order::class, 'tax_name' => 'VAT', 'tax_rate' => 5, 'tax_amount' => 5]]);
        $ago = now()->subHours(2);
        DB::table('expenses')->insert([['type' => 'coupon_discount', 'amount' => 30, 'order_id' => 1, 'created_by' => 'admin', 'created_at' => $ago], ['type' => 'free_delivery', 'amount' => 20, 'order_id' => 3, 'created_by' => 'admin', 'created_at' => $ago], ['type' => 'free_delivery', 'amount' => 99, 'order_id' => 3, 'created_by' => 'vendor', 'created_at' => $ago]]);
        DB::table('subscription_transactions')->insert([['store_id' => 1, 'paid_amount' => 300, 'is_trial' => 0, 'created_at' => $ago], ['store_id' => 1, 'paid_amount' => 50, 'is_trial' => 1, 'created_at' => $ago]]);
        DB::table('taxes')->insert([['id' => 1, 'name' => 'VAT', 'tax_rate' => 14, 'is_active' => 1], ['id' => 2, 'name' => 'Stamp', 'tax_rate' => 0.5, 'is_active' => 1], ['id' => 3, 'name' => 'Old', 'tax_rate' => 50, 'is_active' => 0]]);
    }

    /** @return array<float> the big numbers */
    private function told(string $which, array $with = [], bool $tax = false): array
    {
        $range = \App\Support\MoneyRange::read(\Illuminate\Http\Request::create('/x'), ['this_month']);
        $reports = new MoneyReports(...['range' => $range] + $with);

        return array_map(fn ($tile) => round((float) $tile[2], 2), ($tax ? $reports->tax($which) : $reports->report($which))['tiles']);
    }

    /** The numbers are worked out by hand from what the reports before AD-4 counted. */
    public function test_reports_count_what_they_counted_before(): void
    {
        $this->sales();
        // Waddy 40+50, stores 145+230 without the refund; riders 18+5+18+18 with it; sold 200+300; refunded 100-20.
        $this->assertSame([90.0, 375.0, 59.0, 500.0, 80.0], $this->told('money'));
        // all, delivered, refund asked, cancelled, refunded, open
        $this->assertSame([5.0, 1.0, 1.0, 1.0, 1.0, 1.0], $this->told('orders'));
        $this->assertSame([2.0, 5.0, 1.0, 1.0, 1.0], $this->told('stores'));
        // one product, 2 orders of 2 pieces at 50 with 5 off each
        $this->assertSame([1.0, 4.0, 200.0, 20.0], $this->told('products'));
        $this->assertSame([50.0, 30.0, 20.0], $this->told('expenses'));
        $this->assertSame([25.0, 500.0, 10.0], $this->told('stores', [], true));

        $store = \App\Models\Store::find(1);
        $this->assertSame([40.0, 145.0, 41.0, 200.0, 80.0], $this->told('money', ['store' => $store]));
        $this->assertSame([2.0, 1.0, 0.0, 1.0], $this->told('orders', ['store' => $store]));
        $this->assertSame([50.0, 230.0, 18.0, 300.0, 0.0], $this->told('money', ['typed' => '#٣']));
        $this->assertSame([30.0, 30.0], $this->told('expenses', ['store' => $store]));
        $this->assertSame([0.0, 0.0, 0.0, 0.0, 0.0], $this->told('money', ['zone' => 9]));
    }

    public function test_waddy_tax_is_taken_of_the_right_parts(): void
    {
        $this->sales();
        $range = \App\Support\MoneyRange::read(\Illuminate\Http\Request::create('/x'), ['this_month']);
        $told = (new MoneyReports(range: $range, rates: ['commission' => ['1', '2'], 'plans' => ['1', '3']]))->tax('waddy');
        // commission 40+3-2-4 + 50-2; delivery 2+2; service 4; plans without the trial
        $this->assertSame([85.0, 4.0, 4.0, 300.0], array_column($told['parts'], 'base'));
        $this->assertSame([12.33, 0.0, 0.0, 42.0], array_column($told['parts'], 'tax')); // the rate that is off does not count
        $this->assertSame([1], $told['parts']['plans']['rates']);
        $this->get('/admin/money/taxes/waddy?period=this_month&rate[commission][]=1')->assertOk()->assertSee(__('admin.tax_plans'));
    }

    public function test_the_months_are_calendar_months(): void
    {
        $this->travelTo('2026-03-31 12:00:00');
        $read = fn (string $key) => \App\Support\MoneyRange::read(\Illuminate\Http\Request::create("/x?period=$key"), ['this_month', 'last_month']);
        $this->assertSame(['2026-03-01', '2026-03-31'], [$read('this_month')->from->format('Y-m-d'), $read('this_month')->to->format('Y-m-d')]);
        $this->assertSame(['2026-02-01 00:00:00', '2026-02-28 23:59:59'], [$read('last_month')->from->format('Y-m-d H:i:s'), $read('last_month')->to->format('Y-m-d H:i:s')]);
    }

    public function test_every_page_and_file_opens_in_both_languages(): void
    {
        $this->sales();
        $this->line('store', 1, 100);
        $this->line('rider', 1, 100);
        $this->asks(1, 300);
        foreach (['en', 'ar'] as $language) {
            foreach (['payouts', 'payouts?who=rider', 'payouts?who=rider&open=balance-1', 'payouts?show=decided', 'payouts?q=%25', 'cash', 'cash?who=store', 'cash?show=taken', 'methods', ...array_map(fn ($which) => "reports/$which?period=all", MoneyReports::REPORTS), 'reports/payouts?only=rider-pending', 'reports/orders?period=today&only=canceled', 'reports/money?q=1', 'taxes/waddy', 'taxes/waddy?only=plans', 'taxes/stores', 'taxes/stores?store=1'] as $page) {
                $html = $this->withSession(['local' => $language])->get("/admin/money/$page")->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/[>"\s](admin|panel)\.[a-z]+_[a-z_]+[<"\s]/', preg_replace('/<(script|style).*?<\/\1>/s', '', $html), "$page has a word without a text");
            }
        }
        foreach (['payouts/file', 'payouts/file?show=decided', 'cash/file', 'cash/file?show=taken'] as $file) {
            $this->get("/admin/money/$file" . (str_contains($file, '?') ? '&' : '?') . 'as=csv')->assertOk()->streamedContent();
        }
        $sheet = $this->get('/admin/money/reports/money?as=csv&period=this_month')->assertOk()->streamedContent();
        $this->assertSame(4, substr_count($sheet, "\n")); // titles and three orders
        $this->assertStringContainsString(',90', str_replace(' ', '', $this->get('/admin/money/payouts/file?as=csv')->streamedContent() . ',90'));
        $this->get('/admin/money/reports/nothing')->assertNotFound();
        $this->as(3)->getJson('/admin/money/reports/money')->assertForbidden();
    }

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        foreach (['report/transaction-report' => 'reports/money', 'transactions/report/order-report' => 'reports/orders', 'transactions/report/vendor-wise-taxes' => 'taxes/stores', 'transactions/store/withdraw_list' => 'payouts', 'store/withdraw-view/3/4' => 'payouts', 'transactions/dm-disbursement/details/7' => 'payouts?who=rider', 'transactions/account-transaction/list' => 'cash', 'transactions/withdraw-method/list' => 'methods', 'panel/payouts' => 'payouts'] as $old => $new) {
            $this->get("/admin/$old")->assertRedirect("/admin/money/$new");
        }
    }
}
