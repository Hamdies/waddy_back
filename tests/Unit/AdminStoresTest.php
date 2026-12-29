<?php

namespace Tests\Unit;

use App\Models\Store;
use App\Services\AdminPanel\Frame;
use App\Services\AdminPanel\HomeDesk;
use App\Services\AdminPanel\StoreDesk;
use App\Services\StoreHours;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use MatanYadaev\EloquentSpatial\AxisOrder;

/** Stores in the admin (AD-5): adding and approving one, papers, and everything Waddy changes on a store's page. */
class AdminStoresTest extends VendorApiTestCase
{
    /** Columns; the ones after | are amounts. */
    private const TABLES_TOO = [
        'vet_clinics' => 'name name_ar phone address status is_active', 'customer_searches' => 'who words zones module_id store_id', 'store_skipped_tips' => 'store_id tip', 'place_reviews' => 'place_id user_id is_flagged', 'place_vote_reports' => 'vote_id', 'place_submissions' => 'user_id status',
        'campaigns' => 'title status end_date', 'campaign_store' => 'campaign_id store_id campaign_status', 'advertisements' => 'store_id status start_date end_date',
        'orders' => 'store_id user_id is_guest order_status order_type payment_method payment_status module_id zone_id schedule_at scheduled delivery_man_id refund_requested delivery_address|order_amount delivery_charge dm_tips',
        'refunds' => 'order_id refund_status|refund_amount', 'store_documents' => 'store_id type status file file_disk number issued_by holder_name expires_at details note reviewed_by reviewed_at',
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'currencies' => 'currency_code currency_symbol',
        'withdraw_requests' => 'vendor_id delivery_man_id|amount approved', 'store_wallets' => 'vendor_id|total_earning total_withdrawn pending_withdraw collected_cash', 'disbursement_details' => 'store_id delivery_man_id status|disbursement_amount',
        'order_details' => 'order_id item_id|quantity price', 'delivery_man_wallets' => 'delivery_man_id|total_earning total_withdrawn pending_withdraw collected_cash',
        'store_holidays' => 'store_id first_day last_day closed_at', 'store_devices' => 'store_id vendor_id vendor_employee_id fcm_token platform language', 'store_news' => 'store_id kind about_id words', 'user_notifications' => 'data user_id vendor_id delivery_man_id status',
        'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id last_message_time resolved_at', 'messages' => 'conversation_id sender_id message', 'user_infos' => 'user_id vendor_id deliveryman_id', 'users' => 'f_name l_name phone email image',
        'discounts' => 'store_id start_date end_date start_time end_time discount_type|min_purchase max_discount discount', 'module_zone' => 'module_id zone_id', 'offline_payments' => 'order_id status', 'card_refunds' => 'order_id status', 'contacts' => 'name seen', 'store_schedule' => 'store_id day opening_time closing_time',
    ];

    private const MORE = [
        'stores' => ['active', 'busy_extra_minutes', 'busy_until', 'paused_until', 'comission', 'reviews_section', 'pos_system', 'featured', 'minimum_order', 'delivery', 'take_away', 'veg', 'non_veg', 'cutlery', 'free_delivery', 'gst', 'order_place_to_schedule_interval',
            'minimum_shipping_charge', 'per_km_shipping_charge', 'maximum_shipping_charge', 'announcement', 'announcement_message', 'address', 'cover_photo', 'meta_title', 'meta_description', 'meta_image', 'active_offers', 'push_prefs', 'latitude', 'longitude', 'tin', 'tin_expire_date', 'tin_certificate_image', 'rating'],
        'store_configs' => ['halal_tag_status', 'extra_packaging_status', 'extra_packaging_amount', 'minimum_stock_for_warning'],
        'vendors' => ['password', 'l_name', 'bank_name', 'branch', 'holder_name', 'account_no', 'firebase_token', 'image'], 'vendor_employees' => ['auth_token', 'status', 'store_id', 'f_name', 'l_name', 'phone', 'employee_role_id'], 'zones' => ['display_name', 'coordinates'], 'modules' => ['variant'],
        'delivery_men' => ['application_status', 'active', 'fcm_token', 'type'], 'store_notification_settings' => ['title', 'sub_title', 'module_type'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // The package that looks up zones asks MySQL for its version; the test database is another one.
        class_exists(AxisOrder::class, false) || class_alias(LongitudeFirst::class, AxisOrder::class);
        foreach (self::TABLES_TOO as $table => $columns) {
            [$words, $amounts] = array_pad(explode('|', $columns), 2, '');
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (['string' => $words, 'float' => $amounts] as $type => $names) {
                foreach (array_filter(explode(' ', $names)) as $name) {
                    Schema::hasColumn($table, $name) || Schema::table($table, fn ($t) => $type === 'float' ? $t->float($name)->nullable()->default(str_contains($table, 'wallet') ? 0 : null) : $t->string($name)->nullable());
                }
            }
        }
        foreach (self::MORE as $table => $columns) {
            foreach ($columns as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        (require database_path('migrations/2027_01_01_000001_create_store_notes_table.php'))->up();
        Schema::create('employee_roles', fn ($t) => [$t->id(), $t->string('name')->nullable(), $t->string('store_id')->nullable(), $t->string('modules')->nullable(), $t->timestamps()]);
        // A zone is from one longitude to another here.
        DB::table('zones')->update(['coordinates' => '31,32']);
        DB::table('zones')->insert(['id' => 2, 'name' => 'Far', 'status' => 1, 'coordinates' => '32,33']);
        DB::table('modules')->insert(['id' => 2, 'module_name' => 'Restaurants', 'module_type' => 'food', 'status' => 1]);
        DB::table('stores')->update(['active' => 1, 'store_business_model' => 'commission', 'reviews_section' => 1, 'delivery' => 1, 'take_away' => 1, 'veg' => 1, 'non_veg' => 1, 'self_delivery_system' => 0, 'latitude' => '30', 'longitude' => '31.5']);
        DB::table('stores')->where('id', 2)->update(['zone_id' => 2, 'longitude' => '32.5']);
        DB::table('business_settings')->insert(['key' => 'admin_commission', 'value' => '13']);
        $people = [1 => [null, null], 2 => [['store'], null], 3 => [['banner'], null], 4 => [['store'], 1]];
        foreach ($people as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'l_name' => 'X', 'email' => "a$id@x.test", 'phone' => "0100000000$id", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        Http::fake(['*' => Http::response('')]);
        Storage::fake('local');
        $lite = DB::connection()->getPdo();
        $lite->sqliteCreateFunction('ST_AsText', fn ($shape) => $shape);
        $lite->sqliteCreateFunction('ST_GeomFromText', fn (...$shape) => $shape[0]);
        $lite->sqliteCreateFunction('ST_CONTAINS', function ($area, $point) {
            [$from, $to] = explode(',', $area);

            return (int) (preg_match('/POINT\s*\(([\d.\-]+)/', $point, $at) && $at[1] >= $from && $at[1] < $to);
        });
        $lite->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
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

    private function send(int $store, string $path, array $with = [], string $method = 'POST')
    {
        return $this->json($method, rtrim("/admin/stores/$store/$path", '/'), $with);
    }

    private function row(int $id = 1): object
    {
        return DB::table('stores')->find($id);
    }

    /** A store that asked to join. */
    private function asks(array $store = [], $said = null): int
    {
        $vendor = DB::table('vendors')->insertGetId(['f_name' => 'Mona', 'l_name' => 'Adel', 'email' => 'mona@x.test', 'phone' => '+201099999999', 'status' => $said]);

        return DB::table('stores')->insertGetId($store + ['name' => 'Koshary', 'vendor_id' => $vendor, 'module_id' => 2, 'zone_id' => 1, 'status' => 0, 'phone' => '+201099999999', 'store_business_model' => 'none', 'latitude' => '30', 'longitude' => '31.2', 'created_at' => now()]);
    }

    private function paper(array $with = []): int
    {
        return DB::table('store_documents')->insertGetId($with + ['store_id' => 1, 'type' => 'health_licence', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function complaints(int $store, int $many, int $days = 1): void
    {
        for ($i = 0; $i < $many; $i++) {
            $order = DB::table('orders')->insertGetId(['store_id' => $store, 'order_status' => 'delivered', 'order_amount' => 100, 'created_at' => now()->subDays($days)]);
            DB::table('refunds')->insert(['order_id' => $order, 'refund_status' => 'pending', 'created_at' => now()->subDays($days)]);
        }
    }

    // ------------------------------------------------------------- a new store

    private function fresh(array $with = []): array
    {
        return $with + ['kind' => 2, 'name_ar' => 'مشويات', 'latitude' => '30.01', 'longitude' => '31.4', 'address_ar' => 'شارع ٩', 'f_name' => 'Omar', 'phone' => '01099900009', 'email' => 'omar@x.test', 'password' => 'Abcd123!', 'logo' => UploadedFile::fake()->image('l.png')];
    }

    public function test_a_store_is_added_without_the_old_pages(): void
    {
        $said = $this->postJson('/admin/stores/new', $this->fresh(['commission' => '14']))->assertOk()->json();
        $store = DB::table('stores')->latest('id')->first();
        $this->assertStringEndsWith("/admin/stores/$store->id/hours", $said['to']);
        $this->assertEquals(['مشويات', 1, 2, 14, 1, 'commission', '01099900009'], [$store->name, $store->zone_id, $store->module_id, $store->comission, $store->status, $store->store_business_model, $store->phone]);
        $owner = DB::table('vendors')->find($store->vendor_id);
        $this->assertEquals([1, 'omar@x.test', true], [$owner->status, $owner->email, password_verify('Abcd123!', $owner->password)]);
        $this->assertNotNull($store->logo);
        $this->get($said['to'])->assertOk();
        $this->assertTrue(StoreDesk::joined()->whereKey($store->id)->exists());
    }

    public function test_a_new_store_says_what_is_wrong_and_where(): void
    {
        $before = [DB::table('stores')->count(), DB::table('vendors')->count()];
        $wrong = [
            'latitude' => [['longitude' => '40'], 'admin.new_wrong_zone'], 'email' => [['email' => 'v1@x.test'], 'admin.new_wrong_email_taken'], 'phone' => [['phone' => '+201000000001'], 'panel.shop_wrong_taken'],
            'password' => [['password' => 'weak'], 'panel.password_rules'], 'kind' => [['kind' => 9], 'admin.new_wrong_kind'], 'name_en' => [['name_ar' => ''], 'panel.shop_wrong_name'], 'address_en' => [['address_ar' => ''], 'admin.new_wrong_address'], 'logo' => [['logo' => null], 'admin.new_wrong_logo'], 'commission' => [['commission' => 101], 'admin.deal_wrong'],
        ];
        foreach ($wrong as $field => [$with, $words]) {
            $this->postJson('/admin/stores/new', array_merge($this->fresh(), $with))->assertStatus(422)->assertExactJson(['message' => __($words), 'field' => $field]);
        }
        $this->assertSame($before, [DB::table('stores')->count(), DB::table('vendors')->count()]);
    }

    public function test_someone_of_one_zone_adds_only_there(): void
    {
        $this->as(4)->getJson('/admin/stores/zone?latitude=30&longitude=31.5')->assertExactJson(['zone' => 'Z']);
        $this->getJson('/admin/stores/zone?latitude=30&longitude=32.5')->assertExactJson(['zone' => null]);
        $this->postJson('/admin/stores/new', $this->fresh(['longitude' => '32.5']))->assertStatus(422)->assertJson(['field' => 'latitude']);
        $this->as(1)->getJson('/admin/stores/zone?latitude=30&longitude=32.5')->assertExactJson(['zone' => 'Far']);
    }

    // ------------------------------------------------------------ applications

    public function test_an_application_is_approved_once(): void
    {
        $id = $this->asks();
        $this->get('/admin/stores/applications')->assertOk()->assertSee('Koshary')->assertSee('mona@x.test');
        $this->get("/admin/stores/$id")->assertRedirect("/admin/stores/applications?open=$id");
        $this->send($id, 'decide', ['yes' => 1, 'commission' => 11])->assertOk();
        $this->assertEquals([1, 11, 'commission'], [$this->row($id)->status, $this->row($id)->comission, $this->row($id)->store_business_model]);
        $this->send($id, 'decide', ['yes' => 1, 'commission' => 5])->assertStatus(422)->assertJson(['message' => __('admin.app_already')]);
        $this->send($id, 'decide', ['yes' => 0])->assertStatus(422);
        $this->assertEquals(11, $this->row($id)->comission);
        $this->get("/admin/stores/$id")->assertOk();
    }

    public function test_a_refused_store_can_still_join(): void
    {
        $id = $this->asks();
        $this->send($id, 'decide', ['yes' => 0])->assertOk();
        $this->assertEquals([0, 0], [$this->row($id)->status, DB::table('vendors')->find($this->row($id)->vendor_id)->status]);
        $this->send($id, 'decide', ['yes' => 0])->assertStatus(422);
        $this->get('/admin/stores/applications')->assertOk()->assertDontSee('Koshary');
        $this->get('/admin/stores/applications?show=refused')->assertOk()->assertSee('Koshary')->assertDontSee('id="as-no"', false);
        $this->get("/admin/stores/$id")->assertRedirect("/admin/stores/applications?open=$id&show=refused");
        $this->send($id, 'decide', ['yes' => 1])->assertOk();
        $this->assertEquals([1, null], [$this->row($id)->status, $this->row($id)->comission]);
    }

    public function test_what_to_look_at_before_saying_yes(): void
    {
        $words = fn (int $id) => array_column(StoreDesk::look(Store::find($id)), 1);
        $id = $this->asks(['name' => 'S1', 'longitude' => '32.7']);
        $this->assertSame([__('admin.look_zone'), __('admin.look_twin'), __('admin.look_tax'), __('admin.look_logo')], $words($id));
        DB::table('stores')->where('id', $id)->update(['name' => 'Alone', 'longitude' => '31.7', 'tin' => '5', 'tin_expire_date' => now()->subDay()->toDateString(), 'logo' => 'x.png']);
        $this->assertSame([__('admin.look_tax_old', ['date' => StoreDesk::day(now()->subDay())])], $words($id));
        DB::table('stores')->where('id', $id)->update(['tin_expire_date' => now()->addYear()->toDateString()]);
        $this->assertSame([], $words($id));
    }

    // ------------------------------------------------------------------ papers

    public function test_a_paper_is_checked_once_and_needs_its_last_day(): void
    {
        $id = $this->paper();
        $check = fn (array $with) => $this->postJson("/admin/stores/papers/$id", $with);
        $check(['yes' => 1])->assertStatus(422)->assertJson(['message' => __('admin.paper_day')]);
        $check(['yes' => 1, 'expires_at' => now()->subDay()->toDateString()])->assertStatus(422)->assertJson(['message' => __('admin.paper_day_over')]);
        $check(['yes' => 1, 'expires_at' => now()->addYear()->toDateString(), 'number' => '488'])->assertOk();
        $row = DB::table('store_documents')->find($id);
        $this->assertEquals(['verified', '488', 1], [$row->status, $row->number, $row->reviewed_by]);
        $check(['yes' => 0, 'reason' => 'old'])->assertStatus(422)->assertJson(['message' => __('admin.paper_already')]);
        $this->assertSame('verified', DB::table('store_documents')->find($id)->status);
        $this->get('/admin/stores/papers?show=decided')->assertOk()->assertSee('488')->assertSee('Admin1 X');
        $register = $this->paper(['type' => 'commercial_register']);
        $this->postJson("/admin/stores/papers/$register", ['yes' => 1])->assertOk();
    }

    public function test_a_refused_paper_says_why_in_both_languages(): void
    {
        [$ready, $own] = [$this->paper(), $this->paper()];
        $this->postJson("/admin/stores/papers/$ready", ['yes' => 0])->assertStatus(422)->assertJson(['message' => __('admin.paperno_why')]);
        $this->postJson("/admin/stores/papers/$ready", ['yes' => 0, 'reason' => 'unclear'])->assertOk();
        $this->postJson("/admin/stores/papers/$own", ['yes' => 0, 'reason' => '', 'other' => 'Send both sides'])->assertOk();
        $note = DB::table('store_documents')->find($ready)->note;
        $this->assertStringContainsString(__('admin.paperno_unclear', [], 'ar'), $note);
        $this->assertStringContainsString(__('admin.paperno_unclear', [], 'en'), $note);
        $this->assertSame('Send both sides', DB::table('store_documents')->find($own)->note);
    }

    public function test_an_approved_account_is_the_one_payouts_go_to(): void
    {
        DB::table('vendors')->where('id', 1)->update(['bank_name' => 'Old', 'holder_name' => 'O', 'account_no' => '1']);
        $id = $this->paper(['type' => 'bank', 'details' => json_encode(['bank_name' => 'CIB', 'holder_name' => 'Sara', 'account_no' => '9'])]);
        $this->get('/admin/stores/papers')->assertOk()->assertSee('Old · O · 1');
        $this->postJson("/admin/stores/papers/$id", ['yes' => 1, 'number' => '99', 'issued_by' => 'CIB', 'holder_name' => 'Sara'])->assertOk();
        $owner = DB::table('vendors')->find(1);
        $this->assertSame(['CIB', 'Sara', '99'], [$owner->bank_name, $owner->holder_name, $owner->account_no]);
    }

    public function test_a_file_opens_only_for_those_who_may(): void
    {
        Storage::disk('local')->put('store-documents/id.jpg', 'picture');
        $near = $this->paper(['file' => 'id.jpg', 'file_disk' => 'local']);
        $far = $this->paper(['store_id' => 2, 'file' => 'id.jpg', 'file_disk' => 'local']);
        $this->as(4)->get("/admin/stores/papers/$near/file")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get("/admin/stores/papers/$far/file")->assertNotFound();
        $this->postJson("/admin/stores/papers/$far", ['yes' => 0, 'reason' => 'old'])->assertStatus(422)->assertJson(['message' => __('admin.paper_none')]);
        $this->assertSame('pending', DB::table('store_documents')->find($far)->status);
        $this->as(3)->get("/admin/stores/papers/$near/file")->assertRedirect();
    }

    // ---------------------------------------------------------------- the list

    public function test_the_list_and_what_stands_out(): void
    {
        $this->complaints(1, 3);
        $this->complaints(2, 2);
        $this->complaints(2, 5, 9); // long ago
        $this->paper(['store_id' => 2, 'status' => 'verified', 'expires_at' => now()->addDays(10)->toDateString()]);
        $names = fn (string $with) => $this->get("/admin/stores?$with")->assertOk()->viewData('rows')->pluck('name')->all();
        $this->assertSame(['S1'], $names('show=angry'));
        $this->assertSame(['S2'], $names('show=ending'));
        $this->assertSame(['S2', 'S1'], $names('')); // most orders first
        $this->assertSame(['S1', 'S2'], $names('sort=name'));
        $this->assertSame(['S2'], $names('zone=2'));
        $this->assertSame([], $names('kind=food'));
        $this->assertSame(['S1'], $names('q=v1@x.test'));
        $this->asks();
        $this->assertSame(['S2', 'S1'], $names(''));
        DB::table('stores')->where('id', 1)->update(['status' => 0]);
        $this->assertSame(['S1'], $names('show=off'));
        $this->assertSame(['all' => 2, 'on' => 1, 'paused' => 0, 'off' => 1, 'angry' => 1, 'ending' => 1], StoreDesk::counts());
        $this->as(4);
        $this->assertSame(['S1'], $names(''));
        $this->get('/admin/stores?show[]=x&q[]=y&zone[]=1&sort[]=z')->assertOk();
    }

    public function test_the_list_as_a_file(): void
    {
        $said = $this->get('/admin/stores/file?as=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('S1', $said);
        $this->assertStringContainsString('v2@x.test', $said);
        $this->assertStringNotContainsString('v2@x.test', $this->as(4)->get('/admin/stores/file?as=csv')->streamedContent());
    }

    public function test_home_and_the_menu_say_it(): void
    {
        $this->complaints(1, 3);
        $this->asks();
        $this->paper();
        $counts = Frame::counts();
        $this->assertSame([1, 1], [$counts['applications'], $counts['papers']]);
        $needs = collect((new HomeDesk())->needs())->keyBy('key');
        $this->assertStringContainsString('3', $needs['angry-1']['title']);
        $this->assertStringEndsWith('/admin/stores/1', $needs['angry-1']['do']['url']);
        $this->assertStringEndsWith('/admin/stores/applications', $needs['stores']['do']['url']);
        $this->assertStringEndsWith('/admin/stores/papers', $needs['papers']['do']['url']);
        $this->as(3);
        $this->assertSame([0, 0], [Frame::counts()['applications'], Frame::counts()['papers']]);
        $this->assertNull(collect((new HomeDesk())->needs())->firstWhere('key', 'angry-1'));
    }

    // -------------------------------------------------------- one store's page

    public function test_every_page_opens_in_both_languages(): void
    {
        $this->complaints(1, 4);
        DB::table('store_wallets')->insert(['vendor_id' => 1, 'total_earning' => 500, 'collected_cash' => 20.5]);
        $this->paper();
        $this->asks();
        foreach (['en', 'ar'] as $language) {
            foreach (['', '/new', '/applications', '/papers', '/1', '/1/page', '/1/hours', '/1/settings', '/1/deal', '/1/papers', '/2'] as $page) {
                $html = $this->withSession(['local' => $language])->get("/admin/stores$page")->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/>\s*(admin|panel)\.[a-z_]+|\{1\}|\[11,/', $html, "$language $page");
            }
        }
        $this->get('/admin/stores/1/odd')->assertNotFound();
        $this->get('/admin/stores/99')->assertNotFound();
    }

    public function test_off_signs_the_store_out_and_on_brings_it_back(): void
    {
        DB::table('vendor_employees')->insert(['store_id' => 1, 'auth_token' => 'e1']);
        $this->send(1, 'status', ['on' => 0])->assertOk();
        $this->assertEquals([0, null, null], [$this->row()->status, DB::table('vendors')->find(1)->auth_token, DB::table('vendor_employees')->value('auth_token')]);
        $this->assertSame('tok2', DB::table('vendors')->find(2)->auth_token);
        $this->send(1, 'status', ['on' => 1])->assertOk();
        $this->assertEquals(1, $this->row()->status);
    }

    public function test_closing_lasts_until_somebody_opens(): void
    {
        DB::table('stores')->where('id', 1)->update(['paused_until' => now()->addHour(), 'active' => 0]);
        $this->send(1, 'open', ['on' => 0])->assertOk();
        $this->assertEquals([0, null], [$this->row()->active, $this->row()->paused_until]); // no pause that ends by itself
        $this->send(1, 'open', ['on' => 1])->assertOk();
        $this->assertEquals(1, $this->row()->active);
    }

    public function test_page_place_and_owner(): void
    {
        $this->send(1, 'page', ['name_en' => 'New', 'name_ar' => 'جديد', 'address_en' => 'A', 'address_ar' => '', 'phone' => '+201012345678'])->assertOk();
        $this->assertSame('New', $this->row()->name);
        $this->send(1, 'place', ['latitude' => '30.2', 'longitude' => '32.5'])->assertOk();
        $this->assertEquals([2, '32.5'], [$this->row()->zone_id, $this->row()->longitude]);
        $this->send(1, 'place', ['latitude' => '30.2', 'longitude' => '50'])->assertStatus(422)->assertJson(['message' => __('admin.new_wrong_zone')]);
        $this->assertEquals('32.5', $this->row()->longitude);

        $owner = ['f_name' => 'Sara', 'l_name' => 'N', 'phone' => '+201077777777', 'email' => 'sara@x.test'];
        $this->send(1, 'owner', $owner)->assertOk();
        $this->assertSame('tok1', DB::table('vendors')->find(1)->auth_token);
        $this->send(1, 'owner', $owner + ['password' => 'Abcd123!'])->assertOk();
        $now = DB::table('vendors')->find(1);
        $this->assertTrue(password_verify('Abcd123!', $now->password) && $now->auth_token === null && $now->email === 'sara@x.test');
        $this->send(1, 'owner', ['email' => 'v2@x.test'] + $owner)->assertStatus(422)->assertJson(['message' => __('admin.new_wrong_email_taken')]);
    }

    public function test_settings_and_what_only_waddy_switches(): void
    {
        DB::table('stores')->where('id', 1)->update(['self_delivery_system' => 1, 'free_delivery' => 1]);
        $this->send(1, 'switch/self_delivery_system', ['status' => 0])->assertOk();
        $this->assertEquals([0, 0], [$this->row()->self_delivery_system, $this->row()->free_delivery]);
        $this->send(1, 'switch/featured', ['status' => 1])->assertOk();
        $this->assertEquals([1, null], [$this->row()->featured, $this->row(2)->featured]);
        $this->send(1, 'switch/delivery', ['status' => 0])->assertOk();
        $this->send(1, 'switch/take_away', ['status' => 0])->assertStatus(422);
        $this->send(1, 'switch/status', ['status' => 0])->assertNotFound();
        $this->send(1, 'switch/zone_id', ['status' => 0])->assertNotFound();
        $this->send(1, 'setup', ['part' => 'min_order', 'minimum_order' => 75])->assertOk();
        $this->assertEquals(75, $this->row()->minimum_order);
        $this->send(1, 'setup', ['part' => 'odd'])->assertNotFound();
    }

    public function test_hours_and_days_off(): void
    {
        $this->send(1, 'hours', ['day' => 1, 'kind' => 'hours', 'from' => ['09:00'], 'to' => ['17:00']])->assertOk();
        $this->assertNotEmpty(StoreHours::week(1)[1]);
        $this->assertEmpty(StoreHours::week(2)[1]);
        $day = now()->addDays(5)->toDateString();
        $this->send(1, 'holiday', ['from' => $day, 'until' => $day])->assertOk();
        $id = DB::table('store_holidays')->value('id');
        $this->send(2, "holiday/$id", [], 'DELETE')->assertNotFound();
        $this->send(1, "holiday/$id", [], 'DELETE')->assertOk();
        $this->assertSame(0, DB::table('store_holidays')->count());
    }

    public function test_commission_and_discount(): void
    {
        $this->send(1, 'commission', ['commission' => '12.5'])->assertOk();
        $this->assertEquals(12.5, $this->row()->comission);
        $this->send(1, 'commission', ['commission' => 101])->assertStatus(422);
        $this->send(1, 'commission', ['commission' => 0])->assertOk();
        $this->assertEquals('0', $this->row()->comission);
        $this->get('/admin/stores/1/deal')->assertOk()->assertSee('name="commission" value="0"', false);
        $this->send(1, 'commission', ['commission' => ''])->assertOk();
        $this->assertNull($this->row()->comission);

        $off = ['discount' => 10, 'from' => '2027-01-01', 'until' => '2027-01-31'];
        $this->send(1, 'discount', $off)->assertOk();
        $this->send(1, 'discount', ['discount' => 20, 'max_discount' => 50] + $off)->assertOk();
        $this->assertSame(1, DB::table('discounts')->count());
        $row = DB::table('discounts')->first();
        $this->assertEquals([20, 50, 0, 'percent', '00:00', '23:59'], [$row->discount, $row->max_discount, $row->min_purchase, $row->discount_type, $row->start_time, $row->end_time]);
        $this->send(1, 'discount', ['until' => '2026-01-01'] + $off)->assertStatus(422);
        $this->send(1, 'discount', ['discount' => 101] + $off)->assertStatus(422);
        $this->send(1, 'discount', [], 'DELETE')->assertOk();
        $this->assertSame(0, DB::table('discounts')->count());
    }

    public function test_a_store_with_orders_or_money_stays(): void
    {
        $order = DB::table('orders')->insertGetId(['store_id' => 1, 'order_status' => 'processing']);
        $this->send(1, '', [], 'DELETE')->assertStatus(422)->assertJson(['message' => __('admin.store_kept_orders')]);
        DB::table('orders')->where('id', $order)->update(['order_status' => 'delivered']);
        DB::table('store_wallets')->insert(['vendor_id' => 1, 'total_earning' => 100, 'total_withdrawn' => 40]);
        $this->send(1, '', [], 'DELETE')->assertStatus(422)->assertJson(['message' => __('admin.store_kept_money')]);
        DB::table('store_wallets')->update(['total_withdrawn' => 100]);
        $this->send(1, '', [], 'DELETE')->assertOk();
        $this->assertSame([2], DB::table('stores')->pluck('id')->all());
        $this->assertNull(DB::table('vendors')->find(1));
        $this->assertSame(1, DB::table('orders')->count());
    }

    // --------------------------------------------------------- its team, our notes

    public function test_the_page_names_who_works_there(): void
    {
        $this->get('/admin/stores/1')->assertOk()->assertSee(__('admin.store_team_none'));
        DB::table('employee_roles')->insert(['id' => 5, 'name' => 'Cashier', 'store_id' => 1]);
        DB::table('vendor_employees')->insert([['f_name' => 'Mona', 'l_name' => 'Ali', 'phone' => '0111', 'store_id' => 1, 'employee_role_id' => 5, 'status' => 1, 'last_active_at' => now()], ['f_name' => 'Not', 'l_name' => 'Ours', 'phone' => '0222', 'store_id' => 2, 'employee_role_id' => 5, 'status' => 1, 'last_active_at' => null]]);
        $this->get('/admin/stores/1')->assertOk()->assertSee('Mona Ali')->assertSee('Cashier')->assertSee(__('panel.team_is_active'))->assertDontSee('Not Ours');
    }

    public function test_notes_are_for_waddy_and_deleted_by_who_wrote_them(): void
    {
        $this->as(2)->send(1, 'notes', ['words' => '  '])->assertStatus(422)->assertJson(['message' => __('admin.note_empty')]);
        $this->send(1, 'notes', ['words' => str_repeat('x', 2001)])->assertStatus(422);
        $this->send(1, 'notes', ['words' => 'Calls <b>before</b> noon'])->assertOk();
        $this->get('/admin/stores/1')->assertOk()->assertSee('Calls <b>before</b> noon')->assertSee('Admin2 X')->assertSee('/notes/1', false);
        // Somebody else reads it but cannot delete it; it is not another store's either.
        $this->as(4)->get('/admin/stores/1')->assertSee('Calls <b>before</b> noon')->assertDontSee('/notes/1', false);
        $this->send(1, 'notes/1', [], 'DELETE')->assertStatus(403);
        $this->send(2, 'notes', ['words' => 'x'])->assertNotFound();
        $this->as(1)->send(2, 'notes/1', [], 'DELETE')->assertNotFound();
        $this->send(1, 'notes/1', [], 'DELETE')->assertOk();
        $this->assertSame(0, DB::table('store_notes')->count());
    }

    // ------------------------------------------------------------ who may what

    public function test_only_people_of_stores_and_of_the_zone(): void
    {
        $this->as(3);
        foreach (['', '/new', '/applications', '/papers', '/1', '/file'] as $page) {
            $this->get("/admin/stores$page")->assertRedirect();
        }
        $this->send(1, 'commission', ['commission' => 1])->assertStatus(403);
        $this->as(4)->get('/admin/stores/1')->assertOk();
        foreach (['commission' => ['commission' => 1], 'status' => ['on' => 0], 'owner' => [], 'open' => ['on' => 0], 'decide' => ['yes' => 1], 'switch/featured' => ['status' => 1]] as $path => $with) {
            $this->send(2, $path, $with)->assertNotFound();
        }
        $this->send(2, '', [], 'DELETE')->assertNotFound();
        $this->assertEquals([1, null], [$this->row(2)->status, $this->row(2)->featured]);
    }

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        foreach (['store/list' => '', 'store/add' => '/new', 'store/pending-requests' => '/applications', 'store/deny-requests' => '/applications?show=refused', 'store/edit/1' => '/1/page', 'store/view/1' => '/1', 'store/view/1/settings' => '/1', 'store/view/1/transaction/cash' => '/1',
            'transactions/store/view/1' => '/1', 'panel/merchants' => '', 'panel/verification' => '/papers'] as $old => $new) {
            $this->get("/admin/$old")->assertRedirect("/admin/stores$new");
        }
    }
}

class LongitudeFirst
{
    public function supported(): bool
    {
        return true;
    }
}
