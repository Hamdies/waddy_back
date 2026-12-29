<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Support\RiderToken;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Riders, who wants to join, their reviews and vehicles in the admin (AD-6). */
class AdminRidersTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'delivery_men' => 'f_name l_name phone email identity_number identity_type identity_image image password auth_token auth_token_used_at fcm_token zone_id vehicle_id status active earning current_orders type store_id application_status order_count',
        'delivery_man_wallets' => 'delivery_man_id collected_cash total_earning total_withdrawn pending_withdraw', 'd_m_vehicles' => 'type status starting_coverage_area maximum_coverage_area extra_charges',
        'd_m_reviews' => 'delivery_man_id user_id order_id rating comment attachment status', 'delivery_histories' => 'delivery_man_id latitude longitude time location', 'order_offers' => 'order_id delivery_man_id status offered_at responded_at',
        'order_transactions' => 'order_id delivery_man_id original_delivery_charge dm_tips status', 'provide_d_m_earnings' => 'delivery_man_id amount method ref', 'account_transactions' => 'from_type from_id type amount method ref',
        'user_infos' => 'f_name l_name phone email image deliveryman_id', 'users' => 'f_name l_name image phone email zone_id status', 'orders' => 'store_id order_status user_id is_guest module_id zone_id order_amount delivery_man_id picked_up delivered',
        'user_notifications' => 'data user_id delivery_man_id', 'offline_payments' => 'order_id status', 'refunds' => 'order_id refund_status', 'store_documents' => 'store_id type status', 'currencies' => 'currency_code currency_symbol', 'module_zone' => 'module_id zone_id', 'storages' => 'data_type data_id key value',
        'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at', 'messages' => 'conversation_id message sender_id', 'email_templates' => 'type email_type', 'contacts' => 'name email subject message seen',
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status',
    ];

    private const NUMBERS = ['status', 'active', 'earning', 'current_orders', 'order_count', 'collected_cash', 'total_earning', 'total_withdrawn', 'pending_withdraw', 'starting_coverage_area', 'maximum_coverage_area', 'extra_charges', 'original_delivery_charge', 'dm_tips', 'amount', 'order_amount', 'rating', 'is_guest', 'seen'];
    private const WORDS = ['order_offers', 'order_transactions', 'offline_payments', 'store_documents'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                $number = in_array($column, self::NUMBERS, true) && !($column === 'status' && in_array($table, self::WORDS, true));
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $number ? $t->decimal($column, 24, 3)->default(0) : $t->string($column)->nullable());
            }
        }
        Schema::hasColumn('zones', 'display_name') || Schema::table('zones', fn ($t) => $t->string('display_name')->nullable());
        Schema::hasColumn('modules', 'variant') || Schema::table('modules', fn ($t) => $t->string('variant')->nullable());
        DB::table('zones')->insert(['id' => 2, 'name' => 'Z2', 'status' => 1]);
        DB::table('business_settings')->insert([['key' => 'cash_in_hand_overflow_delivery_man', 'value' => '1'], ['key' => 'dm_max_cash_in_hand', 'value' => '500']]);
        DB::table('users')->delete();
        DB::table('users')->insert(['id' => 1, 'f_name' => 'Mona', 'l_name' => 'Ali', 'phone' => '+201012345678', 'zone_id' => 1, 'status' => 1]);
        DB::table('d_m_vehicles')->insert([['id' => 1, 'type' => 'Bike', 'status' => 1, 'starting_coverage_area' => 0, 'maximum_coverage_area' => 5, 'extra_charges' => 0], ['id' => 2, 'type' => 'Car', 'status' => 1, 'starting_coverage_area' => 5, 'maximum_coverage_area' => 20, 'extra_charges' => 10]]);
        DB::table('delivery_men')->delete();
        foreach ([
            1 => ['Ali', 1, 1, 1, 'approved', null], 2 => ['Karim', 1, 1, 0, 'approved', null], 3 => ['Samy', 2, 1, 1, 'approved', null], 4 => ['Blocked', 1, 0, 0, 'approved', null],
            5 => ['Wants', 1, 0, 0, 'pending', null], 6 => ['Refused', 1, 0, 0, 'denied', null], 7 => ['Of store', 1, 1, 1, 'approved', 1],
        ] as $id => [$name, $zone, $on, $active, $said, $store]) {
            DB::table('delivery_men')->insert(['id' => $id, 'f_name' => $name, 'l_name' => 'R', 'phone' => "+20109999000$id", 'email' => "r$id@x.test", 'zone_id' => $zone, 'vehicle_id' => $id === 3 ? 2 : 1, 'status' => $on, 'active' => $active, 'earning' => $id === 1 ? 1 : 0, 'type' => $store ? 'restaurant_wise' : 'zone_wise',
                'store_id' => $store, 'application_status' => $said, 'identity_type' => 'nid', 'identity_number' => $id === 5 ? '29001010000004' : "2900101000000$id", 'identity_image' => '[]', 'image' => 'def.png', 'auth_token' => RiderToken::hash("token$id"), 'fcm_token' => "f$id", 'created_at' => now()->subDays(100 - $id)]);
        }
        DB::table('delivery_men')->where('id', 4)->update(['identity_number' => '29001010000004']);
        DB::table('delivery_man_wallets')->insert(['delivery_man_id' => 1, 'collected_cash' => 700, 'total_earning' => 120, 'total_withdrawn' => 40, 'pending_withdraw' => 0]);
        foreach ([11 => [1, 'delivered', 1], 12 => [1, 'picked_up', 0], 13 => [3, 'delivered', 40], 14 => [2, 'handover', 0]] as $id => [$rider, $status, $days]) {
            DB::table('orders')->insert(['id' => $id, 'user_id' => 1, 'is_guest' => 0, 'order_status' => $status, 'order_amount' => 100, 'store_id' => 1, 'module_id' => 1, 'zone_id' => 1, 'delivery_man_id' => $rider, 'created_at' => $at = now()->subDays($days), 'picked_up' => $at, 'delivered' => $status === 'delivered' ? $at->copy()->addMinutes(24) : null]);
        }
        DB::table('order_transactions')->insert(['order_id' => 11, 'delivery_man_id' => 1, 'original_delivery_charge' => 25, 'dm_tips' => 5, 'status' => null, 'created_at' => now()->subDay()]);
        DB::table('account_transactions')->insert([['from_type' => 'deliveryman', 'from_id' => 1, 'type' => 'cash_in', 'amount' => 100, 'method' => 'cash_collection', 'ref' => '11', 'created_at' => now()->subDay()], ['from_type' => 'deliveryman', 'from_id' => 1, 'type' => 'collected', 'amount' => 60, 'method' => 'Bank', 'ref' => 'slip', 'created_at' => now()], ['from_type' => 'store', 'from_id' => 1, 'type' => 'collected', 'amount' => 8877, 'method' => 'Bank', 'ref' => 'no', 'created_at' => now()]]);
        DB::table('provide_d_m_earnings')->insert(['delivery_man_id' => 1, 'amount' => 40, 'method' => 'InstaPay', 'ref' => 'week 1', 'created_at' => now()]);
        foreach ([1 => [1, 5, 'Very fast', 1], 2 => [1, 2, 'Late', 1], 3 => [3, 4, 'Kind', 0], 4 => [7, 1, 'Not ours', 1]] as $id => [$rider, $star, $words, $on]) {
            DB::table('d_m_reviews')->insert(['id' => $id, 'delivery_man_id' => $rider, 'user_id' => 1, 'order_id' => 10 + $id, 'rating' => $star, 'comment' => $words, 'attachment' => '[]', 'status' => $on, 'created_at' => now()]);
        }
        foreach ([1 => [null, null], 2 => [['customer_management'], null], 3 => [['deliveryman'], 1], 4 => [['deliveryman'], null]] as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'l_name' => 'X', 'email' => "a$id@x.test", 'phone' => "0100000000$id", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        Http::fake(['*' => Http::response('')]);
        Mail::fake();
        Storage::fake('public');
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
        return $this->get("/admin/people/riders$query")->assertOk()->viewData('rows')->pluck('id')->all();
    }

    private function rider(array $more = []): array
    {
        return $more + ['f_name' => 'New', 'l_name' => 'Rider', 'phone' => '01055556666', 'email' => '', 'zone_id' => 1, 'vehicle_id' => 1, 'identity_type' => 'nid', 'identity_number' => '29001010009999', 'password' => 'Rider#2026x'];
    }

    public function test_the_list_has_waddys_riders_only_and_filters_together(): void
    {
        $this->assertSame([4, 3, 2, 1], $this->shown());
        $this->assertSame([3, 1], $this->shown('?show=on'));
        $this->assertSame([2], $this->shown('?show=off'));
        $this->assertSame([4], $this->shown('?show=blocked'));
        $this->assertSame([1], $this->shown('?show=on&vehicle=1'));
        $this->assertSame([1], $this->shown('?q=010 9999 0001'));
        $this->assertSame([4], $this->shown('?q=29001010000004'));
        $this->assertSame([], $this->shown('?q=Ali&zone=2'));
        $this->assertSame(1, $this->shown('?sort=cash')[0]);
        $this->assertSame(1, $this->shown('?sort=orders')[0]);
        $this->assertSame(1, $this->shown('?sort=name')[0]);
        $this->assertSame(3, $this->shown('?sort=rating')[0]);
        $row = $this->get('/admin/people/riders')->viewData('rows')->firstWhere('id', 1);
        $this->assertSame([1, 1, ['3.5', 2], 700.0, true], [$row['now'], $row['month'], $row['rating'], $row['cash'], $row['over']]);
        $this->assertStringContainsString('Ali R', $this->get('/admin/people/riders/file?as=csv')->assertOk()->streamedContent());
        $this->assertSame([4, 2, 1], $this->as(3)->shown());
        $this->get('/admin/people/riders/3')->assertNotFound();
        $this->as(2)->get('/admin/people/riders')->assertRedirect();
    }

    public function test_every_page_opens_in_both_languages(): void
    {
        DB::table('delivery_histories')->insert(['delivery_man_id' => 1, 'latitude' => '29.96', 'longitude' => '31.25', 'time' => now(), 'created_at' => now()]);
        foreach (['en', 'ar'] as $language) {
            foreach (['', '/applications', '/applications?show=refused', '/new', '/reviews', '/vehicles', '/1', '/1/orders', '/1/money', '/1/money?kind=given', '/1/reviews', '/1/details', '/2', '/4/details'] as $page) {
                $this->withSession(['local' => $language])->get("/admin/people/riders$page")->assertOk()->assertDontSee('admin.rd_')->assertDontSee('admin.r')->assertDontSee('admin.vehicle')->assertDontSee('admin.pa');
            }
        }
        $this->get('/admin/people/riders/7')->assertNotFound();
        $this->get('/admin/people/riders/5')->assertRedirect('/admin/people/riders/applications?open=5');
        $this->get('/admin/people/riders/1/nothing')->assertNotFound();
    }

    public function test_the_numbers_of_a_rider(): void
    {
        foreach (range(1, 12) as $n) {
            DB::table('order_offers')->insert(['order_id' => $n, 'delivery_man_id' => 1, 'status' => $n <= 3 ? 'accepted' : 'declined', 'offered_at' => now()]);
        }
        $page = $this->get('/admin/people/riders/1')->assertOk()->assertSee('#12');
        $numbers = $page->viewData('numbers');
        $this->assertSame([1, 24, [3.5, 2], 25, true], [$numbers['month'], $numbers['minutes'], $numbers['rating'], $numbers['taken'], $numbers['over']]);
        $this->assertCount(3, $numbers['tips']); // cash, offers, no papers
        $this->assertSame('bad', $this->get('/admin/people/riders/2')->viewData('numbers')['tips'][0]['tone']); // off shift with order 14
        $money = $this->get('/admin/people/riders/1/money')->assertOk()->assertDontSee('8877');
        $this->assertSame(['handed' => 60.0, 'given' => 40.0, 'cash' => 100.0, 'earned' => 30.0], $money->viewData('moves')->sortBy(fn ($move) => array_search($move->kind, ['handed', 'given', 'cash', 'earned']))->mapWithKeys(fn ($move) => [$move->kind => (float) $move->amount])->all());
        $this->assertSame(-620.0, $money->viewData('held')['free']);
        // A rider with a salary earns nothing per order.
        DB::table('order_transactions')->insert(['order_id' => 13, 'delivery_man_id' => 3, 'original_delivery_charge' => 25, 'dm_tips' => 0, 'created_at' => now()]);
        $this->assertCount(0, $this->get('/admin/people/riders/3/money')->viewData('moves'));
    }

    public function test_a_blocked_rider_is_signed_out(): void
    {
        $this->assertSame(1, RiderToken::resolve('token1')?->id);
        $this->postJson('/admin/people/riders/1/block', ['on' => 0])->assertOk();
        $rider = DeliveryMan::withoutGlobalScopes()->find(1);
        $this->assertSame([0, 0], [(int) $rider->getRawOriginal('status'), (int) $rider->getRawOriginal('active')]);
        $this->assertNull(RiderToken::resolve('token1'));
        $this->postJson('/admin/people/riders/1/block', ['on' => 1])->assertOk();
        $this->assertSame(1, (int) DB::table('delivery_men')->where('id', 1)->value('status'));
        $this->postJson('/admin/people/riders/7/block', ['on' => 0])->assertNotFound();
        $this->postJson('/admin/people/riders/5/block', ['on' => 1])->assertNotFound();
        $this->as(3)->postJson('/admin/people/riders/3/block', ['on' => 0])->assertNotFound();
        $this->as(2)->postJson('/admin/people/riders/3/block', ['on' => 0])->assertForbidden();
    }

    public function test_applications_are_decided_once(): void
    {
        $page = $this->get('/admin/people/riders/applications')->assertOk()->assertSee('Wants');
        $this->assertSame('bad', $page->viewData('look')[0][0]); // the ID number of the blocked rider
        $this->postJson('/admin/people/riders/5/decide', ['yes' => 0])->assertOk();
        $this->postJson('/admin/people/riders/5/decide', ['yes' => 0])->assertStatus(422);
        $this->postJson('/admin/people/riders/5/decide', ['yes' => 1])->assertOk();
        $this->postJson('/admin/people/riders/5/decide', ['yes' => 1])->assertStatus(422);
        $this->assertSame(['approved', 1], [DB::table('delivery_men')->where('id', 5)->value('application_status'), (int) DB::table('delivery_men')->where('id', 5)->value('status')]);
        $this->postJson('/admin/people/riders/7/decide', ['yes' => 1])->assertNotFound();
    }

    public function test_a_rider_is_added_and_changed(): void
    {
        foreach (['f_name' => '', 'phone' => '+201099990001', 'email' => 'r1@x.test', 'zone_id' => 9, 'vehicle_id' => 9, 'identity_number' => '', 'password' => 'short'] as $field => $wrong) {
            $this->postJson('/admin/people/riders/new', $this->rider([$field => $wrong]))->assertStatus(422)->assertJsonPath('field', $field);
        }
        $this->post('/admin/people/riders/new', $this->rider(['papers' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]]), ['Accept' => 'application/json'])->assertStatus(422);
        $this->post('/admin/people/riders/new', $this->rider(['pay' => 'order', 'papers' => [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png')]]), ['Accept' => 'application/json'])->assertJsonMissingPath('field')->assertOk();
        $new = DB::table('delivery_men')->orderByDesc('id')->first();
        $this->assertSame(['approved', 1, 0, 0, null], [$new->application_status, (int) $new->status, (int) $new->active, (int) $new->earning, $new->email]);
        $this->assertTrue(password_verify('Rider#2026x', $new->password));
        $this->assertCount(2, json_decode($new->identity_image, true));
        $this->assertSame('+201055556666', $new->phone); // typed as 01055556666
        $this->postJson('/admin/people/riders/new', $this->rider(['phone' => '٠١٠ ٥٥٥٥ ٦٦٦٦']))->assertStatus(422)->assertJsonPath('field', 'phone');
        foreach (['0020 10 5555 6666' => '+201055556666', '201055556666' => '+201055556666', '+966501234567' => '+966501234567', '00966501234567' => '+966501234567'] as $typed => $kept) {
            $this->assertSame($kept, \App\Services\AdminPanel\People::phone($typed));
        }
        // A new password signs out, other changes do not. A zone the person has no right to is refused.
        $change = fn (array $more) => $this->postJson('/admin/people/riders/1/details', $this->rider($more + ['password' => '', 'pay' => 'order', 'phone' => '+201099990001']));
        $change(['f_name' => 'Aly'])->assertOk();
        $this->assertSame(1, RiderToken::resolve('token1')?->id);
        $this->assertSame(['Aly', 1], [DB::table('delivery_men')->where('id', 1)->value('f_name'), (int) DB::table('delivery_men')->where('id', 1)->value('earning')]);
        $change(['f_name' => 'Aly', 'password' => 'Other#2026x'])->assertOk();
        $this->assertNull(RiderToken::resolve('token1'));
        $this->as(3);
        $change(['zone_id' => 2])->assertStatus(422)->assertJsonPath('field', 'zone_id');
    }

    public function test_only_a_rider_without_history_is_deleted(): void
    {
        foreach ([1, 2, 3] as $id) {
            $this->deleteJson("/admin/people/riders/$id")->assertStatus(422);
        }
        DB::table('delivery_men')->where('id', 4)->update(['identity_image' => null]);
        $this->deleteJson('/admin/people/riders/4')->assertOk();
        $this->deleteJson('/admin/people/riders/7')->assertNotFound();
        $this->assertSame([1, 2, 3, 5, 6, 7], DB::table('delivery_men')->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_reviews_of_riders(): void
    {
        $ids = fn (string $query = '') => collect($this->get("/admin/people/riders/reviews$query")->assertOk()->viewData('reviews')->items())->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([3, 2, 1], $ids());
        $this->assertSame([2], $ids('?show=low'));
        $this->assertSame([3], $ids('?show=hidden'));
        $this->assertSame([2, 1], $ids('?rider=1'));
        $this->assertSame([1], $ids('?q=fast'));
        $this->assertSame([2], $ids('?q=%2312'));
        $this->assertSame([3], $ids('?q=Samy'));
        $this->postJson('/admin/people/riders/reviews/1/turn', ['status' => 0])->assertOk();
        $this->assertSame([3, 1], $ids('?show=hidden'));
        $this->postJson('/admin/people/riders/reviews/4/turn', ['status' => 0])->assertNotFound();
        $this->get('/admin/people/riders/reviews/file')->assertOk();
        $this->as(3)->postJson('/admin/people/riders/reviews/3/turn', ['status' => 1])->assertNotFound();
        $this->assertSame([2, 1], $ids());
    }

    public function test_vehicles_do_not_share_a_distance(): void
    {
        $new = fn (array $more = [], string $to = '') => $this->postJson("/admin/people/riders/vehicles$to", $more + ['en' => 'Van', 'ar' => 'فان', 'from' => 20, 'to' => 40, 'extra' => '']);
        $new(['from' => 15])->assertStatus(422)->assertJsonPath('field', 'from');
        $new(['to' => 20])->assertStatus(422)->assertJsonPath('field', 'to');
        $new(['en' => '', 'ar' => ''])->assertStatus(422);
        $new()->assertOk();
        $new(['en' => 'Big car', 'from' => 5, 'to' => 20], '/2')->assertOk();
        $this->assertSame('Big car', DB::table('d_m_vehicles')->where('id', 2)->value('type'));
        $this->postJson('/admin/people/riders/vehicles/2/turn', ['status' => 0])->assertOk();
        $this->assertSame(0, (int) DB::table('d_m_vehicles')->where('id', 2)->value('status'));
        $this->deleteJson('/admin/people/riders/vehicles/2')->assertStatus(422);
        $this->deleteJson('/admin/people/riders/vehicles/3')->assertOk();
        $this->withSession(['local' => 'ar'])->get('/admin/people/riders/vehicles')->assertOk();
    }

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        foreach (['users/delivery-man' => 'riders', 'users/delivery-man/preview/1/order' => 'riders/1', 'users/delivery-man/new' => 'riders/applications', 'users/delivery-man/vehicle/edit/2' => 'riders/vehicles', 'panel/couriers' => 'riders', 'users' => 'customers'] as $before => $now) {
            $this->get("/admin/$before")->assertRedirect("/admin/people/$now");
        }
        $this->assertSame(1, $this->as(4)->get('/admin/frame/counts')->assertOk()->json('joining'));
    }
}
