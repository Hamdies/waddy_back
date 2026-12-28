<?php

namespace Tests\Unit;

use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\StoreBusyService;
use App\Services\StoreHolidayService;
use App\Services\StoreHours;
use App\Services\StoreTeamService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The dashboard's Store pages (RD-6): settings saved one by one, the week, days off, and a team with the app's limits. */
class VendorStorePagesTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'employee_roles' => 'name modules store_id status system_key',
        'store_holidays' => 'store_id first_day last_day closed_at',
        'store_devices' => 'vendor_id vendor_employee_id fcm_token',
        'conversations' => 'sender_id receiver_id unread_message_count last_message_id',
        'orders' => 'store_id order_status',
    ];

    private const MORE = [
        'stores' => ['active', 'busy_extra_minutes', 'busy_until', 'paused_until', 'comission', 'reviews_section', 'pos_system', 'minimum_order', 'delivery', 'take_away', 'veg', 'non_veg', 'cutlery', 'free_delivery', 'gst', 'order_place_to_schedule_interval',
            'minimum_shipping_charge', 'per_km_shipping_charge', 'maximum_shipping_charge', 'announcement', 'announcement_message', 'address', 'cover_photo', 'meta_title', 'meta_description', 'meta_image', 'active_offers'],
        'store_configs' => ['halal_tag_status', 'extra_packaging_status', 'extra_packaging_amount'],
        'vendor_employees' => ['f_name', 'l_name', 'email', 'phone', 'password', 'employee_role_id', 'is_logged_in', 'firebase_token', 'remember_token', 'login_remember_token'],
        'vendors' => ['password'],
        'store_notification_settings' => ['title', 'sub_title', 'module_type'],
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
        foreach (self::MORE as $table => $columns) {
            foreach ($columns as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        DB::table('stores')->update(['active' => 1, 'store_business_model' => 'commission', 'comission' => 15, 'reviews_section' => 1, 'delivery' => 1, 'take_away' => 1, 'veg' => 1, 'non_veg' => 1, 'delivery_time' => '30-40 min', 'self_delivery_system' => 0]);
        Schema::table('store_notification_settings', fn ($t) => $t->unique(['key', 'store_id']));
        config(['app.timezone' => 'UTC', 'app.local_timezone' => 'Africa/Cairo']);
        \Illuminate\Support\Facades\Http::fake(['*pwnedpasswords*' => \Illuminate\Support\Facades\Http::response('')]);
        $this->at('2026-11-18 17:00'); // a Wednesday
        Model::clearBootedModels();
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function at(string $cairo): void
    {
        Carbon::setTestNow(Carbon::parse($cairo, 'Africa/Cairo')->setTimezone(date_default_timezone_get()));
    }

    private function send(string $path, array $input = [], string $method = 'POST')
    {
        $this->forget();

        return $this->json($method, "/vendor-panel/$path", $input);
    }

    /** Each real request reads the store anew; here the signed-in person would keep the one of the request before. */
    private function forget(): void
    {
        auth('vendor')->user()?->unsetRelations();
    }

    private function storeRow(int $id = 1): object
    {
        return DB::table('stores')->where('id', $id)->first();
    }

    private function role(array $modules, string $name = 'R', ?string $key = null, int $store = 1): int
    {
        return DB::table('employee_roles')->insertGetId(['name' => $name, 'modules' => json_encode($modules), 'store_id' => $store, 'status' => 1, 'system_key' => $key]);
    }

    private function member(int $role, string $phone = '+201011111111', int $store = 1): int
    {
        return DB::table('vendor_employees')->insertGetId(['f_name' => 'Sara', 'l_name' => 'Ali', 'phone' => $phone, 'email' => "m$phone@x.test", 'employee_role_id' => $role, 'vendor_id' => $store, 'store_id' => $store, 'password' => 'x', 'status' => 1, 'is_logged_in' => 1, 'auth_token' => "t$phone"]);
    }

    private function signInAs(int $member): void
    {
        auth('vendor')->logout();
        $this->actingAs(VendorEmployee::find($member), 'vendor_employee');
    }

    // --------------------------------------------------- orders and delivery

    public function test_every_store_page_opens(): void
    {
        $this->member($this->role(['order']));
        foreach (['business-settings/store-setup', 'business-settings/hours', 'store/view', 'business-settings/notification-setup', 'employee/list', 'custom-role/create', 'profile/view', 'section/store'] as $page) {
            $this->get("/vendor-panel/$page")->assertOk()->assertSee('wd-nav', false)->assertDontSee('panel.', false);
        }
        foreach (['employee/add-new', 'employee/edit/1', 'custom-role/edit/1', 'store/edit'] as $old) {
            $this->get("/vendor-panel/$old")->assertRedirect();
        }
    }

    public function test_a_number_is_saved_by_itself(): void
    {
        DB::table('stores')->where('id', 1)->update(['gst' => json_encode(['status' => '1', 'code' => 'T1'])]);
        $save = fn (array $input) => $this->send('business-settings/update-setup/1', $input);

        $save(['part' => 'min_order', 'minimum_order' => '75'])->assertOk();
        $save(['part' => 'delivery_time', 'from' => 1, 'to' => 2, 'unit' => 'hours'])->assertOk();
        $row = $this->storeRow();
        $this->assertSame(['75', '1-2 hours', 'T1'], [(string) $row->minimum_order, $row->delivery_time, json_decode($row->gst)->code]);

        foreach ([['part' => 'delivery_time', 'from' => 50, 'to' => 40, 'unit' => 'min'], ['part' => 'min_order', 'minimum_order' => -1], ['part' => 'tax_number', 'gst_on' => 1, 'gst' => '']] as $wrong) {
            $this->assertStringNotContainsString('panel.', $save($wrong)->assertStatus(422)->json('message'));
        }
        // Not a setting of this store: it has no riders of its own.
        $save(['part' => 'charges', 'minimum_shipping_charge' => 5])->assertStatus(404);
        $save(['part' => 'comission'])->assertStatus(404);
        $this->assertSame('1-2 hours', $this->storeRow()->delivery_time);
    }

    public function test_own_riders_charges_keep_their_order(): void
    {
        DB::table('stores')->where('id', 1)->update(['self_delivery_system' => 1]);
        $save = fn ($least, $most) => $this->send('business-settings/update-setup/1', ['part' => 'charges', 'minimum_shipping_charge' => $least, 'per_km_shipping_charge' => 2, 'maximum_shipping_charge' => $most]);
        $save(30, 20)->assertStatus(422);
        $save(30, '')->assertOk();
        $save(10, 40)->assertOk();
        $this->assertEquals([10, 2, 40], [$this->storeRow()->minimum_shipping_charge, $this->storeRow()->per_km_shipping_charge, $this->storeRow()->maximum_shipping_charge]);
    }

    public function test_delivery_and_pickup_are_never_both_off(): void
    {
        $this->send('business-settings/switch/1/take_away', ['status' => 0])->assertOk();
        $this->send('business-settings/switch/1/delivery', ['status' => 0])->assertStatus(422);
        $this->assertEquals([1, 0], [$this->storeRow()->delivery, $this->storeRow()->take_away]);
        $this->get('/vendor-panel/business-settings/switch/1/delivery')->assertStatus(405);
    }

    // ------------------------------------------------------------------ hours

    public function test_hours_past_midnight_are_two_rows_and_read_as_one(): void
    {
        $this->send('business-settings/hours', ['day' => 4, 'kind' => 'hours', 'from' => ['18:00', '10:00'], 'to' => ['02:00', '14:00'], 'copy' => [5]])->assertOk();
        $rows = DB::table('store_schedule')->where('store_id', 1)->orderBy('day')->orderBy('opening_time')->get()->map(fn ($r) => "$r->day $r->opening_time $r->closing_time")->all();
        $this->assertSame(['4 10:00:00 14:00:00', '4 18:00:00 23:59:59', '5 00:00:00 02:00:00', '5 10:00:00 14:00:00', '5 18:00:00 23:59:59', '6 00:00:00 02:00:00'], $rows);
        $evening = [['from' => '10:00', 'to' => '14:00'], ['from' => '18:00', 'to' => '02:00']];
        $this->assertSame([[], [], [], [], $evening, $evening, []], StoreHours::week(1));

        // Another day changed: these stay.
        $this->send('business-settings/hours', ['day' => 1, 'kind' => 'all'])->assertOk();
        $this->assertSame([$evening, [StoreHours::ALL_DAY]], [StoreHours::week(1)[5], StoreHours::week(1)[1]]);
        $this->send('business-settings/hours', ['day' => 4, 'kind' => 'closed'])->assertOk();
        $this->assertSame([[], $evening], [StoreHours::week(1)[4], StoreHours::week(1)[5]]);
    }

    public function test_hours_of_the_app_with_59_minutes_read_as_midnight(): void
    {
        DB::table('store_schedule')->insert([['store_id' => 1, 'day' => 0, 'opening_time' => '00:00:00', 'closing_time' => '23:59:00'], ['store_id' => 1, 'day' => 1, 'opening_time' => '00:00:00', 'closing_time' => '02:00:00']]);
        $this->assertSame([[StoreHours::ALL_DAY], [['from' => '00:00', 'to' => '02:00']]], array_slice(StoreHours::week(1), 0, 2));
    }

    public function test_wrong_hours_change_nothing(): void
    {
        DB::table('store_schedule')->insert([['store_id' => 1, 'day' => 0, 'opening_time' => '01:00:00', 'closing_time' => '05:00:00'], ['store_id' => 2, 'day' => 0, 'opening_time' => '10:00:00', 'closing_time' => '11:00:00']]);
        $before = DB::table('store_schedule')->get();
        foreach ([[['10:00', '12:00'], ['13:00', '15:00']], [['10:00'], ['10:00']], [['10:00'], ['']], [['10:00'], []], [['18:00'], ['02:00']], [array_fill(0, 5, '10:00'), array_fill(0, 5, '11:00')]] as [$from, $to]) {
            $this->send('business-settings/hours', ['day' => 6, 'kind' => 'hours', 'from' => $from, 'to' => $to])->assertStatus(422);
        }
        $this->assertEquals($before, DB::table('store_schedule')->get());
        $this->send('business-settings/hours', ['day' => 0, 'kind' => 'all'])->assertOk();
        $this->send('business-settings/hours', ['day' => 6, 'kind' => 'hours', 'from' => ['18:00'], 'to' => ['02:00']])->assertOk(); // into a day that is open all day
        $this->assertSame([StoreHours::ALL_DAY], StoreHours::week(1)[0]);
        $this->assertSame(1, DB::table('store_schedule')->where('store_id', 2)->count());
    }

    // --------------------------------------------------------------- days off

    private function tick(): void
    {
        StoreBusyService::endExpired();
        StoreHolidayService::beginDue();
    }

    public function test_days_off_close_the_store_and_open_it_again(): void
    {
        $this->send('business-settings/holidays', ['from' => '2026-11-20', 'until' => '2026-11-21'])->assertOk();
        $this->tick();
        $this->assertEquals(1, $this->storeRow()->active);

        $this->at('2026-11-20 00:01');
        $this->tick();
        $this->assertEquals([0, 1], [$this->storeRow()->active, $this->storeRow(2)->active]);
        $this->assertSame('2026-11-22 00:00', Carbon::parse($this->storeRow()->paused_until)->setTimezone('Africa/Cairo')->format('Y-m-d H:i'));
        $this->forget();
        $this->get('/vendor-panel/business-settings/hours')->assertOk()->assertSee(__('panel.now_away', ['time' => '22 Nov']));

        $this->at('2026-11-21 23:59');
        $this->tick();
        $this->assertEquals(0, $this->storeRow()->active);
        $this->at('2026-11-22 00:00');
        $this->tick();
        $this->assertEquals([1, null], [$this->storeRow()->active, $this->storeRow()->paused_until]);
    }

    public function test_opening_by_hand_ends_the_days_off(): void
    {
        $this->send('business-settings/holidays', ['from' => '2026-11-18', 'until' => '2026-11-25'])->assertOk();
        $this->assertEquals(0, $this->storeRow()->active, 'closed at once when it begins today');
        $this->send('store-status', ['status' => 'open'])->assertOk();
        $this->tick();
        $this->assertEquals([1, 0], [$this->storeRow()->active, DB::table('store_holidays')->count()]);
    }

    public function test_a_store_closed_by_hand_stays_closed_after_the_days_off(): void
    {
        DB::table('stores')->where('id', 1)->update(['active' => 0]);
        $this->send('business-settings/holidays', ['from' => '2026-11-18', 'until' => '2026-11-18'])->assertOk();
        $this->at('2026-11-19 00:01');
        $this->tick();
        $this->assertEquals(0, $this->storeRow()->active);
    }

    public function test_removed_days_off_open_the_store_and_later_ones_do_not(): void
    {
        $this->send('business-settings/holidays', ['from' => '2026-11-18', 'until' => '2026-11-19'])->assertOk();
        $this->send('business-settings/holidays', ['from' => '2026-12-01', 'until' => '2026-12-02'])->assertOk();
        $this->send('business-settings/holidays/2', [], 'DELETE')->assertOk();
        $this->assertEquals(0, $this->storeRow()->active);
        $this->send('business-settings/holidays/1', [], 'DELETE')->assertOk();
        $this->assertEquals(1, $this->storeRow()->active);
    }

    public function test_wrong_days_off_are_refused(): void
    {
        $this->send('business-settings/holidays', ['from' => '2026-11-20', 'until' => '2026-11-22'])->assertOk();
        foreach ([['2026-11-17', '2026-11-18'], ['2026-11-25', '2026-11-24'], ['2026-11-22', '2026-11-23'], ['2026-12-01', '2027-03-01'], ['', '']] as [$from, $until]) {
            $this->send('business-settings/holidays', compact('from', 'until'))->assertStatus(422);
        }
        $this->assertSame(1, DB::table('store_holidays')->count());
    }

    public function test_an_order_cannot_be_scheduled_for_a_day_off(): void
    {
        $this->send('business-settings/holidays', ['from' => '2026-11-20', 'until' => '2026-11-21'])->assertOk();
        $covers = fn (string $time, int $store = 1) => StoreHolidayService::covers($store, Carbon::parse($time));
        $this->assertSame([false, true, true, false, false], [$covers('2026-11-19 23:59'), $covers('2026-11-20 00:00'), $covers('2026-11-21 23:30'), $covers('2026-11-22 00:00'), $covers('2026-11-20 12:00', 2)]);
        Schema::drop('store_holidays');
        $this->assertFalse($covers('2026-11-20 12:00'), 'ordering goes on before the migration');
    }

    // ------------------------------------------------------------- store page

    public function test_the_name_is_kept_in_both_languages(): void
    {
        $page = ['name_en' => 'Mart', 'name_ar' => 'مارت', 'address_en' => 'Maadi', 'address_ar' => '', 'phone' => '01099999999'];
        $this->send('store/update', $page)->assertOk();
        $kept = fn () => DB::table('translations')->where('translationable_id', 1)->orderBy('key')->orderBy('locale')->get()->map(fn ($t) => "$t->key $t->locale $t->value")->all();
        $this->assertSame(['address en Maadi', 'name ar مارت', 'name en Mart'], $kept());
        $this->assertSame('Mart', $this->storeRow()->name);

        $this->send('store/update', ['name_en' => ''] + $page)->assertOk();
        $this->assertSame(['مارت', ['address en Maadi', 'name ar مارت']], [$this->storeRow()->name, $kept()]);
        $this->send('store/update', ['name_en' => '', 'name_ar' => ''] + $page)->assertStatus(422);
        DB::table('stores')->where('id', 2)->update(['phone' => '01088888888']);
        $this->send('store/update', ['phone' => '01088888888'] + $page)->assertStatus(422);
    }

    public function test_an_announcement_needs_words(): void
    {
        $this->send('store/announcement', ['status' => 1])->assertStatus(422);
        $this->send('store/update-message', ['announcement_message' => 'Hello'])->assertOk();
        $this->assertEquals(1, $this->storeRow()->announcement);
        $this->send('store/announcement', ['status' => 0])->assertOk();
        $this->send('store/update-message', ['announcement_message' => 'Hello again'])->assertOk();
        $this->assertEquals([0, 'Hello again'], [$this->storeRow()->announcement, $this->storeRow()->announcement_message]);
    }

    public function test_only_offered_notifications_change(): void
    {
        DB::table('notification_settings')->insert(['key' => 'store_order_notification', 'type' => 'store', 'push_notification_status' => 'active', 'mail_status' => 'inactive', 'sms_status' => 'disable']);
        DB::table('store_notification_settings')->insert(['store_id' => 1, 'key' => 'store_order_notification', 'push_notification_status' => 'active', 'mail_status' => 'active', 'sms_status' => 'inactive']);
        $this->send('business-settings/notification-status/store_order_notification/push', ['status' => 0])->assertOk();
        $this->send('business-settings/notification-status/store_order_notification/mail', ['status' => 0])->assertStatus(404);
        $this->send('business-settings/notification-status/store_order_notification/sms', ['status' => 1])->assertStatus(404);
        $this->assertEquals(['inactive', 'active'], array_values((array) DB::table('store_notification_settings')->first(['push_notification_status', 'mail_status'])));
    }

    // -------------------------------------------------------------- the team

    public function test_a_person_is_added_as_in_the_app(): void
    {
        $role = $this->role(['order']);
        $add = fn (array $with = []) => $this->send('employee/add-new', $with + ['name' => 'Omar  Adel Samir', 'phone' => '01022222222', 'role_id' => $role]);
        $add()->assertOk();
        $row = DB::table('vendor_employees')->first();
        $this->assertSame(['Omar', 'Adel Samir', '+201022222222', 'staff-201022222222@staff.waddyapp.com'], [$row->f_name, $row->l_name, $row->phone, $row->email]);
        foreach (['01022222222', '+201022222222', '201022222222', '010 2222 2222'] as $again) {
            $add(['phone' => $again])->assertStatus(422);
        }
        $add(['phone' => '01033333333', 'password' => 'Good-pass-1x'])->assertStatus(422); // a password without an address
        $add(['phone' => '01033333333', 'email' => 'o@x.test', 'password' => 'short'])->assertStatus(422);
        $add(['phone' => '01033333333', 'email' => 'o@x.test', 'password' => 'Good-pass-1x'])->assertOk();
        $this->assertTrue(password_verify('Good-pass-1x', DB::table('vendor_employees')->where('email', 'o@x.test')->value('password')));
        $this->get('/vendor-panel/employee/list')->assertOk()->assertSee('Adel Samir')->assertDontSee('staff.waddyapp.com');
        $this->assertStringContainsString('+201022222222', $this->get('/vendor-panel/employee/list-export?type=csv')->streamedContent());
    }

    public function test_access_off_counts_in_the_app_and_here_at_once(): void
    {
        $id = $this->member($this->role(['order', 'profile']));
        $this->send("employee/status/$id", ['status' => 0])->assertOk();
        $this->assertNull(DB::table('vendor_employees')->where('id', $id)->value('auth_token'));
        $this->signInAs($id);
        $this->get('/vendor-panel/profile/view')->assertRedirect(url('/login'))->assertSessionHas('panel_said', __('panel.sign_no_person'));
        $this->assertFalse(auth('vendor_employee')->check());
    }

    public function test_an_employee_gives_no_more_than_they_have(): void
    {
        [$mine, $less, $more] = [$this->role(['employee', 'role', 'custom_role', 'order'], 'Lead'), $this->role(['order', 'profile'], 'Desk'), $this->role(['order', 'wallet'], 'Money')];
        [$me, $below, $above] = [$this->member($mine), $this->member($less, '+201022222222'), $this->member($more, '+201033333333')];
        $this->signInAs($me);
        $person = fn (int $role) => ['name' => 'New Name', 'phone' => '01044444444', 'role_id' => $role];

        $this->send('employee/add-new', $person($more))->assertStatus(422);
        $this->send("employee/update/$below", $person($more))->assertStatus(422);
        // A new password or number for someone with more access would be a way to that access.
        $this->send("employee/update/$above", $person($less))->assertStatus(403);
        $this->send("employee/delete/$above", [], 'DELETE')->assertStatus(403);
        $this->send("employee/update/$me", $person($less))->assertStatus(403);
        $this->send("custom-role/update/$mine", ['name' => 'Lead', 'parts' => ['orders', 'wallet']])->assertStatus(403);
        $this->send("custom-role/update/$more", ['name' => 'Money', 'parts' => ['orders']])->assertStatus(403);
        $this->send("custom-role/update/$less", ['name' => 'Desk', 'parts' => ['orders', 'wallet']])->assertStatus(422);
        $this->send('custom-role/create', ['name' => 'Boss', 'parts' => ['wallet']])->assertStatus(422);
        $this->send("employee/update/$below", $person($less))->assertOk();
        $this->get('/vendor-panel/employee/list')->assertOk();
        $this->get('/vendor-panel/custom-role/create')->assertOk();
    }

    public function test_single_pages_of_a_role_survive_a_change_in_the_app(): void
    {
        $this->send('custom-role/create', ['name' => 'Shift lead', 'parts' => ['orders', 'items', 'expenses']])->assertOk();
        $role = DB::table('employee_roles')->where('name', 'Shift lead')->first();
        $this->assertEqualsCanonicalizing(['order', 'item', 'expense_report', 'profile'], json_decode($role->modules));

        // The app turns reviews on; it shows orders and menu as on.
        $this->callAs('tok1', 'PUT', "team/roles/$role->id", ['name' => 'Shift lead', 'perms' => ['orders', 'menu', 'reviews']])->assertOk();
        $modules = json_decode(DB::table('employee_roles')->where('id', $role->id)->value('modules'));
        $this->assertEqualsCanonicalizing(['order', 'item', 'expense_report', 'profile', 'reviews'], $modules);
        $this->assertEqualsCanonicalizing(['item', 'expense_report', 'profile'], StoreTeamService::apply(json_decode($role->modules), ['menu']));
        $this->assertContains('disbursement_report', StoreTeamService::apply([], ['payouts']));
    }

    public function test_every_page_of_the_dashboard_belongs_to_one_permission(): void
    {
        $parts = array_map(fn ($pages) => array_merge(...array_values($pages)), StoreTeamService::PARTS);
        foreach (StoreTeamService::PERMS as $perm => $keys) {
            $this->assertEqualsCanonicalizing($keys, $parts[$perm], $perm);
        }
        preg_match_all("/module:([a-z_]+)/", file_get_contents(base_path('routes/vendor.php')), $used);
        $this->assertSame([], array_values(array_diff(array_unique($used[1]), array_merge(...array_values(StoreTeamService::PERMS)), StoreTeamService::ALWAYS)));
    }

    public function test_a_role_in_use_is_not_deleted(): void
    {
        [$used, $free, $starter] = [$this->role(['order'], 'Used'), $this->role(['order'], 'Free'), $this->role(['order'], 'Cashier', 'cashier')];
        $this->member($used);
        $this->send("custom-role/delete/$used", [], 'DELETE')->assertStatus(422);
        $this->send("custom-role/delete/$starter", [], 'DELETE')->assertStatus(422);
        $this->send("custom-role/delete/$free", [], 'DELETE')->assertOk();
        $this->send('custom-role/create', ['name' => 'Used', 'parts' => ['orders']])->assertStatus(422);
        $this->send('custom-role/create', ['name' => 'Empty', 'parts' => []])->assertStatus(422);
    }

    public function test_the_migration_opens_pages_for_roles_made_in_the_app_only(): void
    {
        $app = $this->role(['wallet', 'my_wallet', 'bank_info', 'report'], 'App');
        $hand = $this->role(['wallet', 'report'], 'Hand');
        (require database_path('migrations/2026_12_30_000002_open_dashboard_pages_for_app_roles.php'))->up();
        $modules = fn (int $id) => json_decode(DB::table('employee_roles')->where('id', $id)->value('modules'));
        $this->assertEqualsCanonicalizing(StoreTeamService::toModules(['reports', 'payouts']), $modules($app));
        $this->assertSame(['wallet', 'report'], $modules($hand));
    }

    public function test_your_own_details_and_password(): void
    {
        $mine = ['f_name' => 'Ahmed', 'l_name' => '', 'phone' => '01055555555', 'email' => 'new@x.test'];
        $this->send('profile/update', $mine)->assertOk();
        $this->assertSame(['new@x.test', 'new@x.test'], [DB::table('vendors')->where('id', 1)->value('email'), $this->storeRow()->email]);
        $this->send('profile/update', ['email' => ''] + $mine)->assertStatus(422);
        $this->send('profile/settings-password', ['password' => 'Good-pass-1x', 'confirm_password' => 'Good-pass-1y'])->assertStatus(422);
        $this->send('profile/settings-password', ['password' => 'Good-pass-1x', 'confirm_password' => 'Good-pass-1x'])->assertOk();
        $this->assertTrue(password_verify('Good-pass-1x', DB::table('vendors')->where('id', 1)->value('password')));
    }
}
