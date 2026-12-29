<?php

namespace Tests\Unit;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/** Customers, wallets, top-up bonuses and messages from the website in the admin (AD-6). */
class AdminPeopleTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'users' => 'f_name l_name image phone email zone_id status wallet_balance loyalty_point total_xp level ref_by current_language_key cm_firebase_token is_phone_verified is_email_verified birth_date last_active_at',
        'orders' => 'store_id order_status user_id is_guest module_id zone_id order_amount', 'refunds' => 'order_id order_status refund_status refund_amount customer_reason', 'customer_addresses' => 'user_id address_type address road house floor latitude longitude',
        'wallet_transactions' => 'user_id transaction_id credit debit admin_bonus balance transaction_type reference admin_id', 'loyalty_point_transactions' => 'user_id transaction_id credit debit balance transaction_type reference',
        'wallet_bonuses' => 'title description bonus_type bonus_amount minimum_add_amount maximum_bonus_amount start_date end_date status', 'contacts' => 'name email subject message seen feedback reply', 'newsletters' => 'email',
        'oauth_access_tokens' => 'user_id client_id name scopes revoked expires_at', 'user_notifications' => 'data user_id', 'offline_payments' => 'order_id status', 'store_documents' => 'store_id type status', 'currencies' => 'currency_code currency_symbol', 'module_zone' => 'module_id zone_id',
        'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at', 'messages' => 'conversation_id message sender_id', 'email_templates' => 'type email_type',
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status',
    ];

    private const NUMBERS = ['wallet_balance', 'loyalty_point', 'order_amount', 'credit', 'debit', 'admin_bonus', 'balance', 'bonus_amount', 'minimum_add_amount', 'maximum_bonus_amount', 'seen', 'is_guest', 'user_id'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => in_array($column, self::NUMBERS, true) ? $t->decimal($column, 24, 3)->default(0) : $t->string($column)->nullable());
            }
        }
        Schema::hasColumn('zones', 'display_name') || Schema::table('zones', fn ($t) => $t->string('display_name')->nullable());
        Schema::hasColumn('modules', 'variant') || Schema::table('modules', fn ($t) => $t->string('variant')->nullable());
        DB::table('zones')->insert(['id' => 2, 'name' => 'Z2', 'status' => 1]);
        DB::table('business_settings')->insert([['key' => 'wallet_status', 'value' => '1'], ['key' => 'add_fund_status', 'value' => '1'], ['key' => 'loyalty_point_status', 'value' => '1']]);
        DB::table('users')->delete();
        foreach ([1 => ['Mona', 'Ali', '+201012345678', 1, 1, 50, now()->subYear()], 2 => ['Omar', 'Adel', '+201112345678', 1, 1, 0, now()->subDay()], 3 => ['سارة', 'حسن', '+201212345678', 2, 1, 20, now()->subYear()], 4 => ['Hany', null, null, 1, 0, 0, now()->subYear()]] as $id => [$first, $last, $phone, $zone, $on, $money, $joined]) {
            DB::table('users')->insert(['id' => $id, 'f_name' => $first, 'l_name' => $last, 'phone' => $phone, 'email' => "u$id@x.test", 'zone_id' => $zone, 'status' => $on, 'wallet_balance' => $money, 'loyalty_point' => 0, 'total_xp' => 0, 'level' => 1, 'created_at' => $joined]);
        }
        // The guest of order 14 has the number of customer 1.
        foreach ([11 => [1, 0, 'delivered', 100, 90, 1], 12 => [1, 0, 'canceled', 70, 80, 1], 13 => [2, 0, 'pending', 60, 0, 1], 14 => [1, 1, 'delivered', 900, 0, 1], 15 => [3, 0, 'delivered', 30, 2, 1]] as $id => [$user, $guest, $status, $amount, $days, $zone]) {
            DB::table('orders')->insert(['id' => $id, 'user_id' => $user, 'is_guest' => $guest, 'order_status' => $status, 'order_amount' => $amount, 'store_id' => 1, 'module_id' => 1, 'zone_id' => $zone, 'created_at' => now()->subDays($days)]);
        }
        foreach ([1 => [null, null], 2 => [['store'], null], 3 => [['customer_management'], 1], 4 => [['customer_management'], 2]] as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'l_name' => 'X', 'email' => "a$id@x.test", 'phone' => "0100000000$id", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        Http::fake(['*' => Http::response('')]);
        Mail::fake();
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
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
        auth('admin')->forgetUser();
        $this->actingAs(Admin::withoutGlobalScopes()->find($id), 'admin')->withHeaders(['Sec-Fetch-Site' => 'same-origin']);

        return $this;
    }

    private function shown(string $query = ''): array
    {
        return $this->get("/admin/people/customers$query")->assertOk()->viewData('rows')->pluck('id')->all();
    }

    public function test_the_list_and_its_filters(): void
    {
        $page = $this->get('/admin/people/customers')->assertOk()->assertSee('Mona Ali')->assertSee('سارة');
        $this->assertSame(['all' => 4, 'new' => 1, 'quiet' => 1, 'wallet' => 2, 'blocked' => 1], $page->viewData('counts'));
        $mona = $page->viewData('rows')->firstWhere('id', 1);
        $this->assertEquals([2, 100.0, 50.0], [$mona['orders'], $mona['spent'], $mona['wallet']], 'the order of the guest is not hers');
        foreach (['' => [4, 3, 2, 1], '?show=new' => [2], '?show=quiet' => [1], '?show=wallet' => [3, 1], '?show=blocked' => [4], '?zone=2' => [3], '?kind=grocery' => [3, 2, 1], '?kind=grocery&show=wallet&q=mona' => [1], '?kind=food' => [4, 3, 2, 1],
            '?q=mona' => [1], '?q=ali+mona' => [1], '?q=01012345678' => [1], '?q=%2B201012345678' => [1], '?q=%D9%A0%D9%A1%D9%A0%D9%A1%D9%A2%D9%A3%D9%A4' => [1], '?q=u3@x' => [3], '?q=nobody' => [],
            '?sort=orders' => [1, 3, 2, 4], '?sort=spent' => [1, 3, 2, 4], '?sort=wallet' => [1, 3, 4, 2], '?q[]=x&show[]=new&zone[]=1' => [4, 3, 2, 1]] as $query => $ids) {
            $this->assertSame($ids, $this->shown($query), $query);
        }
        $this->withSession(['local' => 'ar'])->get('/admin/people/customers')->assertOk()->assertSee('lang="ar"', false)->assertDontSee('admin.cust_');
        $this->assertNotSame('', $this->get('/admin/people/customers/file?show=wallet&sort=spent')->assertOk()->streamedContent());
    }

    public function test_one_customer(): void
    {
        DB::table('customer_addresses')->insert(['user_id' => 1, 'address_type' => 'home', 'address' => 'Road 9', 'latitude' => '29.9', 'longitude' => '31.2']);
        foreach ([1, 2, 3] as $each) {
            DB::table('refunds')->insert(['order_id' => 11, 'refund_amount' => 5, 'customer_reason' => 'Cold', 'created_at' => now()]);
        }
        $page = $this->get('/admin/people/customers/1')->assertOk()->assertSee('Road 9')->assertSee('3 refund requests')->assertSee('waits in the wallet');
        $numbers = $page->viewData('numbers');
        $this->assertEquals([2, 1, 1, 100.0], [$numbers['orders'], $numbers['delivered'], $numbers['canceled'], $numbers['spent']]);
        foreach (['', '/orders', '/wallet', '/details'] as $tab) {
            $this->withSession(['local' => 'en'])->get("/admin/people/customers/1$tab")->assertOk()->assertDontSee('admin.');
            $this->withSession(['local' => 'ar'])->get("/admin/people/customers/4$tab")->assertOk()->assertDontSee('admin.');
        }
        $this->get('/admin/people/customers/1/orders')->assertSee('#12')->assertDontSee('#14');
        $this->get('/admin/people/customers/1/other')->assertNotFound();
        $this->get('/admin/people/customers/99')->assertNotFound();
    }

    public function test_blocking_and_details(): void
    {
        DB::table('oauth_access_tokens')->insert(['id' => 5, 'user_id' => 2, 'client_id' => 1]);
        $this->postJson('/admin/people/customers/2/block', ['on' => 0])->assertOk();
        $this->assertEquals([0, 0], [DB::table('users')->find(2)->status, DB::table('oauth_access_tokens')->count()], 'signed out as well');
        $this->postJson('/admin/people/customers/2/block', ['on' => 1])->assertOk();
        $this->assertEquals(1, DB::table('users')->find(2)->status);
        $this->postJson('/admin/people/customers/2/block', [])->assertStatus(422);

        $said = ['f_name' => 'Omar', 'l_name' => 'Samir', 'phone' => '+201112345678', 'email' => 'new@x.test'];
        $this->postJson('/admin/people/customers/2/details', $said)->assertOk();
        $this->assertSame(['Samir', 'new@x.test'], [DB::table('users')->find(2)->l_name, DB::table('users')->find(2)->email]);
        foreach ([['phone' => '+201012345678'], ['email' => 'u1@x.test'], ['f_name' => ''], ['phone' => 'abc'], ['email' => 'abc']] as $bad) {
            $this->postJson('/admin/people/customers/2/details', $bad + $said)->assertStatus(422)->assertJson(['field' => array_key_first($bad)]);
        }
    }

    public function test_money_for_a_wallet(): void
    {
        $give = fn (array $with = [], int $user = 1) => $this->postJson("/admin/people/customers/$user/give", $with + ['amount' => '12.50', 'why' => 'Late <b>order</b>', 'once' => 'abcdefgh1']);
        $give()->assertOk();
        $give()->assertStatus(422);
        $move = DB::table('wallet_transactions')->sole();
        $this->assertEquals([1, 12.5, 62.5, 'add_fund_by_admin', 'Late <b>order</b>', 1], [$move->user_id, $move->credit, $move->balance, $move->transaction_type, $move->reference, $move->admin_id]);
        $this->assertEquals(62.5, DB::table('users')->find(1)->wallet_balance);
        foreach ([['amount' => '0'], ['amount' => '-5'], ['amount' => '20001'], ['amount' => 'x'], ['why' => ''], ['once' => '']] as $i => $bad) {
            $give($bad + ['once' => "bad-$i-xxxx"])->assertStatus(422);
        }
        $this->get('/admin/people/customers/1/wallet')->assertOk()->assertSee('Late &lt;b&gt;order', false)->assertSee('Admin1 X');
        DB::table('business_settings')->where('key', 'wallet_status')->update(['value' => '0']);
        $give(['once' => 'abcdefgh2'])->assertStatus(422);
        $this->assertSame(1, DB::table('wallet_transactions')->count());
    }

    public function test_movements(): void
    {
        foreach ([[1, 0, 10, 0, 'order_place', '11'], [1, 100, 0, 10, 'add_fund', 'tx-9'], [3, 15, 0, 0, 'add_fund_by_admin', 'late_order_15'], [3, 5, 0, 0, 'CashBack', '15']] as [$user, $in, $out, $extra, $type, $about]) {
            DB::table('wallet_transactions')->insert(['user_id' => $user, 'credit' => $in, 'debit' => $out, 'admin_bonus' => $extra, 'balance' => 1, 'transaction_type' => $type, 'reference' => $about, 'created_at' => now()]);
        }
        DB::table('loyalty_point_transactions')->insert(['user_id' => 1, 'credit' => 7, 'transaction_type' => 'order_place', 'reference' => '11', 'created_at' => now()]);
        $page = $this->get('/admin/people/wallets/money')->assertOk()->assertSee('Cashback')->assertSee('Order came late')->assertDontSee('admin.');
        $this->assertEquals(['in' => 130.0, 'out' => 10.0, 'many' => 4], $page->viewData('sums'));
        $this->assertEquals(['sum' => 70.0, 'many' => 2], $page->viewData('held'));
        foreach (['?type=add_fund' => 1, '?q=mona' => 2, '?type=none' => 4, '?period=last_month' => 0, '?q=mona&type=CashBack' => 0] as $query => $many) {
            $this->assertCount($many, $this->get("/admin/people/wallets/money$query")->assertOk()->viewData('rows'), $query);
        }
        $this->get('/admin/people/wallets/points')->assertOk()->assertSee('Earned with an order');
        $this->withSession(['local' => 'ar'])->get('/admin/people/wallets/points')->assertOk()->assertDontSee('admin.');
        $this->assertNotSame('', $this->get('/admin/people/wallets/money?as=csv&period=all')->assertOk()->streamedContent());
        $this->get('/admin/people/wallets/gold')->assertNotFound();
        $this->assertCount(2, $this->as(4)->get('/admin/people/wallets/money')->viewData('rows'), 'only of the own zone');
    }

    public function test_top_up_bonuses(): void
    {
        $day = fn (int $days) => \App\Support\AppClock::now()->addDays($days)->toDateString();
        $said = ['title_en' => 'Ten more', 'title_ar' => 'عشرة', 'kind' => 'percentage', 'value' => 10, 'most' => 50, 'least' => 100, 'first' => $day(0), 'last' => $day(9)];
        $this->postJson('/admin/people/bonuses', $said)->assertOk();
        $bonus = DB::table('wallet_bonuses')->sole();
        $this->assertEquals(['Ten more', 10, 50, 100, 1], [$bonus->title, $bonus->bonus_amount, $bonus->maximum_bonus_amount, $bonus->minimum_add_amount, $bonus->status]);
        $this->assertEquals(20, \App\CentralLogics\CustomerLogic::calculate_wallet_bonus(200));
        foreach ([['title_en' => '', 'title_ar' => ''], ['value' => 101], ['most' => ''], ['least' => ''], ['last' => $day(-1)], ['kind' => 'amount', 'value' => 150], ['kind' => 'gift']] as $bad) {
            $this->postJson('/admin/people/bonuses', $bad + $said)->assertStatus(422);
        }
        $this->postJson("/admin/people/bonuses/$bonus->id", ['kind' => 'amount', 'value' => 25] + $said)->assertOk();
        $this->get('/admin/people/bonuses')->assertOk()->assertSee('Ten more')->assertDontSee('admin.');
        $this->withSession(['local' => 'ar'])->get('/admin/people/bonuses')->assertOk()->assertSee('عشرة')->assertDontSee('admin.');
        $this->postJson("/admin/people/bonuses/$bonus->id/turn", ['status' => 0])->assertOk();
        $this->assertEquals(0, \App\CentralLogics\CustomerLogic::calculate_wallet_bonus(200));
        $this->deleteJson("/admin/people/bonuses/$bonus->id")->assertOk();
        $this->assertSame([0, 0], [DB::table('wallet_bonuses')->count(), DB::table('translations')->count()]);
    }

    public function test_messages_and_the_mailing_list(): void
    {
        DB::table('contacts')->insert(['id' => 1, 'name' => 'Laila', 'email' => 'l@x.test', 'subject' => 'Refund (order #11)', 'message' => "Where is <i>it</i>?\n\nPhone: 01012345678", 'seen' => 0, 'feedback' => '0']);
        DB::table('contacts')->insert(['id' => 2, 'name' => 'Karim', 'email' => 'k@x.test', 'subject' => 'Jobs', 'message' => 'Hello', 'seen' => 1, 'feedback' => 'called']);
        $said = $this->get('/admin/people/messages')->assertOk()->assertSee('Laila')->assertDontSee('Karim')->assertSee('Where is &lt;i&gt;it', false)->assertDontSee('admin.')->viewData('said');
        $this->assertSame(['Where is <i>it</i>?', '01012345678', 11, ''], [$said['words'], $said['phone'], $said['order'], $said['note']]);
        $this->withSession(['local' => 'ar'])->get('/admin/people/messages?show=done')->assertOk()->assertSee('Karim')->assertSee('called')->assertDontSee('admin.');
        $this->assertCount(0, $this->get('/admin/people/messages?q=zzz')->assertOk()->viewData('rows'));

        config(['mail.status' => false]);
        $this->postJson('/admin/people/messages/1/reply', ['subject' => 'Re', 'words' => 'Soon'])->assertStatus(422);
        config(['mail.status' => true]);
        $this->postJson('/admin/people/messages/1/reply', ['subject' => 'Re', 'words' => ''])->assertStatus(422);
        $this->assertEquals(0, DB::table('contacts')->find(1)->seen);
        $this->postJson('/admin/people/messages/1/reply', ['subject' => 'Re', 'words' => 'قريبًا'])->assertOk();
        $this->assertEquals(1, DB::table('contacts')->find(1)->seen);
        $this->get('/admin/people/messages?show=done&open=1')->assertOk()->assertSee('قريبًا');
        $this->postJson('/admin/people/messages/2/set', ['done' => 0, 'note' => ''])->assertOk();
        $this->assertEquals([0, '0'], [DB::table('contacts')->find(2)->seen, DB::table('contacts')->find(2)->feedback]);
        $this->deleteJson('/admin/people/messages/2')->assertOk();
        $this->assertSame(1, DB::table('contacts')->count());

        DB::table('newsletters')->insert([['id' => 1, 'email' => 'a@x.test'], ['id' => 2, 'email' => 'b@y.test']]);
        $this->assertCount(1, $this->get('/admin/people/emails?q=y.test')->assertOk()->assertDontSee('admin.')->viewData('rows'));
        $this->assertNotSame('', $this->get('/admin/people/emails/file')->assertOk()->streamedContent());
        $this->deleteJson('/admin/people/emails/1')->assertOk();
        $this->assertSame(1, DB::table('newsletters')->count());
    }

    public function test_who_may_and_where(): void
    {
        $this->as(2);
        foreach (['customers', 'customers/1', 'wallets/money', 'bonuses', 'messages', 'emails'] as $page) {
            $this->assertNotSame(200, $this->get("/admin/people/$page")->status(), $page);
        }
        $this->postJson('/admin/people/customers/1/give', ['amount' => 5, 'why' => 'x', 'once' => 'abcdefgh3']);
        $this->assertSame(0, DB::table('wallet_transactions')->count());

        $this->as(3)->assertSame([4, 2, 1], $this->shown());
        $this->get('/admin/people/customers/3')->assertOk(); // ordered in this zone
        $this->as(4)->assertSame([3], $this->shown());
        $this->get('/admin/people/customers/1')->assertNotFound();
        $this->postJson('/admin/people/customers/1/give', ['amount' => 5, 'why' => 'x', 'once' => 'abcdefgh4'])->assertNotFound();
        $this->postJson('/admin/people/customers/1/block', ['on' => 0])->assertNotFound();

        $this->as(1);
        foreach (['users/customer/list' => 'customers', 'customer/view/3' => 'customers/3', 'transactions/customer/view/3' => 'customers/3', 'users/customer/wallet/report' => 'wallets/money', 'users/customer/loyalty-point/report' => 'wallets/points', 'panel/customers' => 'customers', 'users/contact/contact-list' => 'messages', 'users/customer/subscribed' => 'emails', 'users/customer/wallet/bonus' => 'bonuses'] as $before => $now) {
            $this->get("/admin/$before")->assertRedirect("/admin/people/$now");
        }
    }
}
