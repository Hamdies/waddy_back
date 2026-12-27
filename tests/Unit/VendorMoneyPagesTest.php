<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\StoreMoney;
use App\Services\StoreSalesReportService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The dashboard's Money pages (RD-4): the app's numbers, only this store's, and money that moves once. */
class VendorMoneyPagesTest extends VendorApiTestCase
{
    private const NUMBERS = ['order_amount', 'store_amount', 'admin_commission', 'admin_expense', 'delivery_fee_comission', 'total_tax_amount', 'refund_amount', 'amount', 'approved', 'quantity', 'price', 'discount_on_item',
        'total_add_on_price', 'total_earning', 'total_withdrawn', 'pending_withdraw', 'collected_cash', 'disbursement_amount', 'tax_amount', 'tax_rate', 'rating'];

    private const TABLES_TOO = [
        'orders' => 'store_id user_id is_guest order_status order_type payment_method payment_status order_amount total_tax_amount module_id zone_id schedule_at scheduled canceled_by processing handover delivered promised_delivery_at',
        'order_details' => 'order_id item_id quantity price item_details discount_on_item total_add_on_price',
        'order_transactions' => 'order_id vendor_id store_amount admin_commission admin_expense delivery_fee_comission status zone_id',
        'order_taxes' => 'tax_name tax_type tax_rate tax_amount order_id order_type store_id',
        'refunds' => 'order_id refund_amount refund_status',
        'expenses' => 'type amount order_id created_by store_id description',
        'store_wallets' => 'vendor_id total_earning total_withdrawn pending_withdraw collected_cash',
        'withdraw_requests' => 'vendor_id admin_id transaction_note amount approved delivery_man_id withdrawal_method_id withdrawal_method_fields type',
        'withdrawal_methods' => 'method_name method_fields is_default is_active',
        'disbursement_details' => 'disbursement_id store_id disbursement_amount payment_method status',
        'account_transactions' => 'from_type from_id current_balance amount method ref type created_by',
        'users' => 'f_name l_name phone email image',
        'currencies' => 'currency_code currency_symbol',
        'conversations' => 'sender_id receiver_id unread_message_count last_message_id',
        'employee_roles' => 'name modules store_id status',
        'admins' => 'role_id email',
        'store_offers' => 'store_id type value start_date end_date start_time end_time budget status',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::create($table, function ($t) use ($columns, $table) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $column === 'type' && $table === 'withdraw_requests' ? $t->string($column)->default('manual')
                        : (in_array($column, self::NUMBERS, true) ? $t->decimal($column)->default(0)->nullable() : $t->string($column)->nullable());
                }
                $t->timestamps();
            });
        }
        foreach (['stores' => ['active', 'busy_extra_minutes', 'busy_until', 'paused_until', 'comission'], 'vendor_employees' => ['f_name', 'l_name', 'email', 'employee_role_id', 'is_logged_in'],
            'disbursement_withdrawal_methods' => ['withdrawal_method_id', 'method_fields']] as $table => $columns) {
            Schema::table($table, function ($t) use ($columns) {
                foreach ($columns as $column) {
                    $t->string($column)->nullable();
                }
            });
        }
        DB::table('stores')->update(['active' => 1, 'store_business_model' => 'commission', 'comission' => 15]);
        DB::table('users')->insert([['id' => 7, 'f_name' => 'Mona', 'l_name' => 'Adel'], ['id' => 8, 'f_name' => 'Omar', 'l_name' => 'Ali']]);
        config(['app.timezone' => 'UTC', 'app.local_timezone' => 'Africa/Cairo']);
        DB::connection()->getPdo()->sqliteCreateFunction('MONTH', fn ($date) => (int) substr($date, 5, 2));
        Carbon::setTestNow(Carbon::parse('2026-11-18 17:00', 'Africa/Cairo')->setTimezone(date_default_timezone_get()));
        Model::clearBootedModels();

        DB::table('withdrawal_methods')->insert(['id' => 1, 'method_name' => 'InstaPay', 'is_active' => 1, 'method_fields' => json_encode([
            ['input_type' => 'phone', 'input_name' => 'mobile', 'placeholder' => 'Mobile number', 'is_required' => 1], ['input_type' => 'string', 'input_name' => 'note', 'placeholder' => '', 'is_required' => 0]])]);
        foreach ([1, 2] as $id) {
            DB::table('disbursement_withdrawal_methods')->updateOrInsert(['id' => $id], ['store_id' => $id, 'withdrawal_method_id' => 1, 'method_name' => 'InstaPay', 'method_fields' => '{"mobile":"0100000482' . $id . '"}', 'is_default' => 1]);
        }
        $this->wallet();
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function wallet(array $with = [], int $vendor = 1): void
    {
        DB::table('store_wallets')->updateOrInsert(['vendor_id' => $vendor], $with + ['total_earning' => 1000, 'total_withdrawn' => 300, 'pending_withdraw' => 100, 'collected_cash' => 0]);
    }

    private function walletNow(int $vendor = 1): array
    {
        return array_map('floatval', (array) DB::table('store_wallets')->where('vendor_id', $vendor)->first(['total_withdrawn', 'pending_withdraw', 'collected_cash']));
    }

    /** Two weeks of orders that end in every way, for both stores. */
    private function orders(): void
    {
        $id = 0;
        foreach ([1, 2] as $store) {
            foreach (range(0, 27) as $n) {
                $id++;
                $at = now()->subDays(intdiv($n, 2))->subHours($n % 5)->subMinutes($n);
                $status = [5 => 'canceled', 8 => 'canceled', 11 => 'failed', 14 => 'refunded', 17 => 'pending'][$n] ?? 'delivered';
                DB::table('orders')->insert(['id' => $id, 'store_id' => $store, 'user_id' => $n % 3 ? 7 : 8, 'is_guest' => 0, 'order_status' => $status, 'canceled_by' => [5 => 'store', 8 => 'customer'][$n] ?? null,
                    'payment_method' => $n % 4 ? 'digital_payment' : 'cash_on_delivery', 'order_amount' => 100 + $n * $store, 'total_tax_amount' => $n % 2 ? 7 : 0, 'module_id' => 1, 'order_type' => 'delivery', 'schedule_at' => $at,
                    'processing' => $at, 'handover' => $at->copy()->addMinutes(12), 'delivered' => $at->copy()->addMinutes(50), 'promised_delivery_at' => $at->copy()->addMinutes($n % 6 ? 60 : 30), 'created_at' => $at, 'updated_at' => $at]);
                DB::table('order_details')->insert(['order_id' => $id, 'item_id' => $store, 'quantity' => 2, 'price' => 50, 'item_details' => json_encode(['name' => "I$store"])]);
                if ($status === 'delivered') {
                    DB::table('order_transactions')->insert(['order_id' => $id, 'vendor_id' => $store, 'store_amount' => 80, 'admin_commission' => 15, 'created_at' => $at]);
                }
                if ($n % 2) {
                    DB::table('order_taxes')->insert(['tax_name' => 'VAT', 'tax_rate' => 14, 'tax_amount' => 7, 'order_id' => $id, 'order_type' => Order::class, 'store_id' => $store, 'created_at' => $at]);
                    DB::table('expenses')->insert(['type' => $n % 3 ? 'free_delivery' : 'discount_on_product', 'amount' => 5 + $n, 'order_id' => $id, 'created_by' => 'vendor', 'store_id' => $store, 'created_at' => $at]);
                }
            }
        }
        DB::table('refunds')->insert(['order_id' => 2, 'refund_amount' => 20, 'refund_status' => 'approved']);
        DB::table('refunds')->insert(['order_id' => 3, 'refund_amount' => 20, 'refund_status' => 'pending']);
    }

    private function app(string $path, array $input = [], string $method = 'GET')
    {
        return $this->callAs('tok1', $method, $path, $input);
    }

    // ------------------------------------------------------------ the numbers

    public function test_the_sales_report_shows_the_apps_numbers(): void
    {
        $this->orders();
        foreach (['today', 'week', 'month'] as $period) {
            $app = $this->app('sales-report', ['period' => $period])->assertOk()->json();
            $page = $this->get("/vendor-panel/report/sales?period=$period")->assertOk();
            $this->assertEquals($app, json_decode(json_encode($page->viewData('report')), true), $period);
            $this->assertGreaterThan(0, $app['current']['sales']);
        }
    }

    public function test_every_number_opens_exactly_its_orders(): void
    {
        $this->orders();
        $health = $this->app('sales-report', ['period' => 'month'])->json('health');
        $listed = fn (string $show) => $this->get("/vendor-panel/report/sales?period=month&show=$show")->assertOk()->viewData('orders')->total();

        $this->assertSame($health['placed'], $listed(''));
        $this->assertSame([$health['delivered'], $health['late'], $health['rejected'], $health['canceled'] + $health['failed'], $health['refunded'], 1],
            array_map($listed, ['delivered', 'late', 'rejected', 'canceled', 'refunded', 'complaints']));
        $this->assertSame([1, 2, 1], [$health['rejected'], $health['canceled'] + $health['failed'], $health['refunded']]);
        $cash = $this->get('/vendor-panel/report/sales?period=month&show=cash')->viewData('orders');
        $this->assertEquals($this->app('sales-report', ['period' => 'month'])->json('earnings.cash_collected'), $cash->sum('order_amount'));
    }

    public function test_where_the_money_went_adds_up(): void
    {
        $this->orders();
        $page = $this->get('/vendor-panel/report/sales?period=month');
        $earnings = $page->viewData('report')['earnings'];
        $this->assertEqualsWithDelta($earnings['net'], $earnings['gross'] - $earnings['refunds'] - $earnings['commission'] - $earnings['other'], 0.01);
        $this->assertSame(20.0, $earnings['complaints'], 'only the approved complaint');
        $this->assertSame(['commission' => 15.0, 'net' => 80.0, 'refund' => 20.0], StoreSalesReportService::moneyOf(collect([2]))[2]);
    }

    public function test_dates_the_person_picks_are_the_same_as_the_ready_ones(): void
    {
        $this->orders();
        $week = $this->get('/vendor-panel/report/sales?period=week')->viewData('report');
        $picked = $this->get('/vendor-panel/report/sales?from=2026-11-12&to=2026-11-18')->viewData('report');
        foreach (['buckets', 'current', 'previous', 'health', 'top_items', 'earnings'] as $part) {
            $this->assertEquals(json_encode($week[$part]), json_encode($picked[$part]), $part);
        }
        $this->assertCount(24, $this->get('/vendor-panel/report/sales?from=2026-11-17&to=2026-11-17')->viewData('report')['buckets'], 'one day by hour');
        // The wrong way round, too long, and not a date.
        $this->assertSame('2026-11-12', $this->get('/vendor-panel/report/sales?from=2026-11-18&to=2026-11-12')->viewData('range')->from->format('Y-m-d'));
        $long = $this->get('/vendor-panel/report/sales?from=2025-01-01&to=2026-11-18')->assertSee('wp-note', false)->viewData('range');
        $this->assertSame([92, true], [$long->days(), $long->cut]);
        $this->assertSame('week', $this->get('/vendor-panel/report/sales?from=2026-13-40&to[]=x')->assertOk()->viewData('range')->key);
    }

    public function test_insights_expenses_and_tax_show_the_apps_numbers(): void
    {
        $this->orders();
        $this->assertEquals($this->app('insights', ['period' => 'week'])->json(), $this->get('/vendor-panel/report/insights?period=week')->assertOk()->viewData('insights'));

        $expenses = $this->app('get-expense', ['limit' => 25, 'offset' => 1, 'from' => '2026-11-12', 'to' => '2026-11-18'])->assertOk()->json();
        $page = $this->get('/vendor-panel/report/expense-report?from=2026-11-12&to=2026-11-18')->assertOk();
        $this->assertSame(array_column($expenses['expense'], 'id'), $page->viewData('expenses')->pluck('id')->all());
        $this->assertGreaterThan(3, $expenses['total_size']);
        $this->assertEqualsWithDelta(array_sum(array_column($expenses['expense'], 'amount')), $page->viewData('types')->sum('amount'), 0.01);

        $tax = $this->app('get-tax-report', ['limit' => 25, 'offset' => 1, 'from' => '11/12/2026', 'to' => '11/18/2026'])->assertOk()->json();
        $page = $this->get('/vendor-panel/report/vendor-tax-report?from=2026-11-12&to=2026-11-18')->assertOk();
        $this->assertGreaterThan(0, $tax['totalTax']);
        $this->assertEquals([$tax['totalOrders'], $tax['totalOrderAmount'], $tax['totalTax']], array_values((array) $page->viewData('summary')));
        $this->assertEquals($tax['taxSummary'], json_decode(json_encode($page->viewData('names')), true));
        $this->assertSame($tax['totalTax'] * 1.0, (float) collect($tax['orders'])->flatMap(fn ($order) => $order['order_taxes'])->sum('tax_amount'));
    }

    public function test_days_are_cairo_days(): void
    {
        // Half past midnight on 18 November in Cairo is still the 17th where rows are stored.
        DB::table('expenses')->insert(['type' => 'free_delivery', 'amount' => 9, 'order_id' => 1, 'created_by' => 'vendor', 'store_id' => 1,
            'created_at' => Carbon::parse('2026-11-18 00:30', 'Africa/Cairo')->setTimezone(date_default_timezone_get())]);
        $count = fn (string $day) => $this->app('get-expense', ['limit' => 25, 'offset' => 1, 'from' => $day, 'to' => $day])->json('total_size');
        $this->assertSame([0, 1], [$count('2026-11-17'), $count('2026-11-18')]);
        $this->assertSame(1, $this->get('/vendor-panel/report/expense-report?period=today')->viewData('expenses')->total());
    }

    public function test_downloads_hold_the_rows_on_the_page(): void
    {
        $this->orders();
        DB::table('disbursement_details')->insert(['id' => 1, 'disbursement_id' => 1001, 'store_id' => 1, 'disbursement_amount' => 70, 'payment_method' => 1, 'status' => 'completed', 'created_at' => now()]);
        foreach (['sales-export?period=month&show=delivered' => 23, 'expense-export?period=month' => 14, 'vendor-tax-export?period=month' => 23, 'disbursement-report-export?period=all' => 1] as $path => $rows) {
            $file = $this->get("/vendor-panel/report/$path&as=csv")->assertOk()->assertDownload()->streamedContent();
            $this->assertCount($rows + 1, array_filter(explode("\n", $file)), $path);
        }
        $this->get('/vendor-panel/report/sales-export?period=month')->assertOk()->assertDownload('Sales_2026-10-20_2026-11-18.xlsx');
    }

    // ------------------------------------------------------------- the balance

    public function test_the_balance_says_how_it_adds_up(): void
    {
        $this->wallet(['collected_cash' => 50]);
        $money = $this->get('/vendor-panel/wallet')->assertOk()->assertSee('wm-withdraw', false)->viewData('money');
        $this->assertSame([550.0, 1000.0, 300.0, 100.0, 50.0], [$money['available'], $money['earned'], $money['withdrawn'], $money['waiting'], $money['held']]);
        $this->get('/vendor-panel/section/money')->assertRedirect('/vendor-panel/wallet');

        DB::table('business_settings')->insert([['key' => 'disbursement_type', 'value' => 'automated'], ['key' => 'store_disbursement_time_period', 'value' => 'weekly'], ['key' => 'store_disbursement_week_start', 'value' => 'monday']]);
        $this->get('/vendor-panel/wallet')->assertOk()->assertSee('every Monday')->assertDontSee('wm-withdraw', false);
        $this->postJson('/vendor-panel/wallet/request', ['amount' => 5, 'account' => 1])->assertStatus(422);
    }

    public function test_a_withdrawal_cannot_ask_for_the_same_money_twice(): void
    {
        $ask = fn ($amount, $account = 1) => $this->postJson('/vendor-panel/wallet/request', ['amount' => $amount, 'account' => $account]);
        foreach ([[0, 422], [-5, 422], ['x', 422], [600.01, 422], [600, 200], [600, 422], [0.01, 422]] as [$amount, $status]) {
            $ask($amount)->assertStatus($status);
        }
        $this->assertSame(700.0, $this->walletNow()['pending_withdraw']);
        $request = DB::table('withdraw_requests')->sole();
        $this->assertSame([1, 600.0, '{"mobile":"01000004821"}'], [(int) $request->vendor_id, (float) $request->amount, $request->withdrawal_method_fields]);
        $this->app('request-withdraw', ['amount' => 1, 'id' => 1], 'POST')->assertStatus(403);

        $this->deleteJson("/vendor-panel/wallet/close/$request->id")->assertOk();
        $this->deleteJson("/vendor-panel/wallet/close/$request->id")->assertNotFound();
        $this->assertSame(100.0, $this->walletNow()['pending_withdraw']);
        $this->app('request-withdraw', ['amount' => 600, 'id' => 1, 'mobile' => '0100'], 'POST')->assertOk();
        $this->assertSame(700.0, $this->walletNow()['pending_withdraw']);
        $this->assertSame('{"mobile":"0100"}', DB::table('withdraw_requests')->value('withdrawal_method_fields'));
    }

    public function test_cash_is_settled_once_and_only_as_far_as_the_earnings_reach(): void
    {
        $this->wallet(['collected_cash' => 50]);
        $this->postJson('/vendor-panel/wallet/make-wallet-adjustment')->assertOk();
        $this->postJson('/vendor-panel/wallet/make-wallet-adjustment')->assertStatus(422);
        $this->assertSame(['total_withdrawn' => 350.0, 'pending_withdraw' => 100.0, 'collected_cash' => 0.0], $this->walletNow());

        $this->wallet(['collected_cash' => 900]);
        $this->app('make-wallet-adjustment', [], 'POST')->assertOk();
        $this->app('make-wallet-adjustment', [], 'POST')->assertStatus(201);
        $this->assertSame(['total_withdrawn' => 900.0, 'pending_withdraw' => 100.0, 'collected_cash' => 300.0], $this->walletNow());
        $this->assertSame(['Store_wallet_adjustment_full', 'Store_wallet_adjustment_partial'], DB::table('withdraw_requests')->pluck('transaction_note')->all());

        $this->wallet(['total_earning' => 200, 'collected_cash' => 80]); // more taken out than earned
        $this->assertSame(0.0, StoreMoney::settle(1));
        $this->assertSame(80.0, $this->walletNow()['collected_cash']);
    }

    public function test_the_history_has_everything_once_and_nothing_of_another_store(): void
    {
        $row = fn (string $table, array $with) => DB::table($table)->insert($with + ['created_at' => now(), 'updated_at' => now()]);
        foreach ([1, 2] as $store) {
            $row('withdraw_requests', ['vendor_id' => $store, 'amount' => 10 * $store, 'approved' => 2, 'transaction_note' => "Wrong number $store", 'withdrawal_method_id' => 1, 'withdrawal_method_fields' => '{"mobile":"01000004821"}']);
            $row('withdraw_requests', ['vendor_id' => $store, 'amount' => 20 * $store, 'approved' => 1, 'type' => 'adjustment']);
            $row('withdraw_requests', ['vendor_id' => $store, 'amount' => 30 * $store, 'approved' => 1, 'type' => 'disbursement']);
            $row('disbursement_details', ['disbursement_id' => 1000 + $store, 'store_id' => $store, 'disbursement_amount' => 30 * $store, 'payment_method' => $store, 'status' => 'completed']);
            $row('account_transactions', ['from_type' => 'store', 'from_id' => $store, 'amount' => 40 * $store, 'method' => 'noon', 'type' => 'collected', 'created_by' => 'store']);
        }
        $history = fn (string $show = '') => $this->get("/vendor-panel/wallet?show=$show")->assertOk()->viewData('history')->mapWithKeys(fn ($row) => [$row->kind => (float) $row->amount])->sortKeys()->all();
        $this->assertSame(['paid' => 40.0, 'payout' => 30.0, 'settled' => 20.0, 'withdrawal' => 10.0], $history());
        $this->assertSame(['paid' => 40.0, 'settled' => 20.0], $history('cash'));
        $this->get('/vendor-panel/wallet')->assertSee('Wrong number 1')->assertSee('4821')->assertDontSee('01000004821')->assertDontSee('Wrong number 2');
        $this->get('/vendor-panel/report/disbursement-report')->assertOk()->assertSee('#1001')->assertDontSee('#1002');
    }

    public function test_payout_accounts(): void
    {
        DB::table('disbursement_withdrawal_methods')->where('store_id', 1)->delete();
        $add = fn (array $with) => $this->postJson('/vendor-panel/withdraw-method/store', $with + ['withdraw_method' => 1]);
        $add([])->assertStatus(422);
        $add(['mobile' => '01000000011', 'back' => 'balance', 'extra' => 'x'])->assertOk()->assertJson(['to' => route('vendor.wallet.index')]);
        $add(['mobile' => '01000000012'])->assertOk();
        $mine = fn () => DB::table('disbursement_withdrawal_methods')->where('store_id', 1)->orderBy('id')->get();
        $this->assertSame([1, 0], $mine()->map(fn ($row) => (int) $row->is_default)->all(), 'the first one is the main one');
        $this->assertSame('{"mobile":"01000000011","note":""}', $mine()[0]->method_fields);

        $this->postJson('/vendor-panel/withdraw-method/default/' . $mine()[1]->id)->assertOk();
        $this->assertSame([0, 1], $mine()->map(fn ($row) => (int) $row->is_default)->all());
        $this->assertSame(1, (int) DB::table('disbursement_withdrawal_methods')->where('store_id', 2)->value('is_default'));
        $this->get('/vendor-panel/withdraw-method')->assertOk()->assertSee('01000000011')->assertDontSee('01000004822');

        foreach ([['POST', 'withdraw-method/default/2'], ['DELETE', 'withdraw-method/delete/2'], ['POST', 'wallet/request']] as [$method, $path]) {
            $this->json($method, "/vendor-panel/$path", ['amount' => 5, 'account' => 2])->assertNotFound();
        }
    }

    public function test_paying_online_is_for_all_the_cash_the_store_holds(): void
    {
        DB::table('business_settings')->insert([['key' => 'digital_payment', 'value' => '{"status":"1"}'], ['key' => 'min_amount_to_pay_store', 'value' => '100']]);
        $values = json_encode(['status' => 1]);
        DB::table('addon_settings')->insert(['key_name' => 'noon', 'settings_type' => 'payment_config', 'is_active' => 1, 'live_values' => $values, 'test_values' => $values, 'additional_data' => '{"gateway_title":"Card","gateway_image":null}']);
        $this->wallet(['collected_cash' => 50]);
        $this->get('/vendor-panel/wallet')->assertOk()->assertDontSee('id="wm-pay"', false);
        $this->wallet(['collected_cash' => 900]);
        $this->get('/vendor-panel/wallet')->assertOk()->assertSee('id="wm-pay"', false)->assertSee('Card');
        $this->post('/vendor-panel/wallet/make-collected-cash-payment', ['store_id' => 1, 'payment_gateway' => 'other'])->assertRedirect(route('vendor.wallet.index'));
        $this->get('/vendor-panel/wallet?flag=success')->assertOk()->assertSee('your payment arrived');
    }

    public function test_an_employee_opens_only_the_money_pages_of_their_role(): void
    {
        $this->orders();
        DB::table('vendor_employees')->insert(['id' => 1, 'vendor_id' => 1, 'store_id' => 1, 'f_name' => 'Sara', 'employee_role_id' => 1, 'is_logged_in' => 1, 'status' => 1]);
        auth('vendor')->logout();
        $pages = ['wallet' => 'wallet', 'report' => 'report/sales', 'expense_report' => 'report/expense-report', 'vat_report' => 'report/vendor-tax-report', 'disbursement_report' => 'report/disbursement-report', 'wallet_method' => 'withdraw-method'];
        foreach ($pages as $module => $own) {
            DB::table('employee_roles')->updateOrInsert(['id' => 1], ['name' => 'R', 'modules' => json_encode([$module]), 'store_id' => 1, 'status' => 1]);
            $this->app['auth']->forgetGuards();
            $this->actingAs(VendorEmployee::find(1), 'vendor_employee');
            foreach ($pages as $path) {
                $answer = $this->get("/vendor-panel/$path");
                $path === $own ? $answer->assertOk()->assertDontSee('/order/details/', false) : $answer->assertRedirect();
            }
            $this->get('/vendor-panel/section/money')->assertRedirect("/vendor-panel/$own");
        }
    }
}
