<?php

namespace Tests\Unit;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Services\AdminPanel\Frame;
use App\Services\AdminPanel\SettingsBook;
use App\Services\AutomaticPayouts;
use App\Support\AdminMenu;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Settings on short pages (AD-8 part 1). */
class AdminSetupTest extends VendorApiTestCase
{
    /** What the old tabs saved. */
    private const OLD = 'country_picker_status business_name currency timezone logo icon site_direction phone email_address address footer_text cookies_text currency_symbol_position order_confirmation_model rider_business_model
        smart_dispatch_status dispatch_wave_size dispatch_offer_seconds dispatch_auto_decline_seconds dispatch_stack_detour_minutes handover_code_status store_new_order_at_placement partial_payment_status partial_payment_method admin_commission
        country default_location admin_order_notification order_notification_type admin_free_delivery_status free_delivery_over admin_free_delivery_option additional_charge_status additional_charge_name additional_charge guest_checkout_status
        guest_browse_status checkout_auth_sheet_status timeformat toggle_veg_non_veg digit_after_decimal_point delivery_charge_comission subscription_business_model commission_business_model min_amount_to_pay_dm cash_in_hand_overflow_delivery_man
        dm_max_cash_in_hand dm_tips_status dm_maximum_orders canceled_by_deliveryman show_dm_earning toggle_dm_registration dm_picture_upload_status cash_in_hand_overflow_store cash_in_hand_overflow_store_amount min_amount_to_pay_store store_review_reply
        canceled_by_store toggle_store_registration product_approval product_approval_datas access_all_products product_gallery order_cancelation_rate_limit_status order_cancelation_rate_block_limit order_cancelation_rate_warning_limit order_delivery_verification
        schedule_order prescription_order_status home_delivery_status takeaway_status schedule_order_slot_duration_time_format schedule_order_slot_duration extra_packaging_data disbursement_type store_disbursement_time_period store_disbursement_week_start
        store_disbursement_waiting_time store_disbursement_create_time store_disbursement_min_amount dm_disbursement_time_period dm_disbursement_week_start dm_disbursement_waiting_time dm_disbursement_create_time dm_disbursement_min_amount system_php_path
        customer_verification wallet_status loyalty_point_status ref_earning_status wallet_add_refund loyalty_point_exchange_rate ref_earning_exchange_rate loyalty_point_item_purchase_point loyalty_point_minimum_point add_fund_status new_customer_discount_status
        new_customer_discount_amount new_customer_discount_amount_type new_customer_discount_amount_validity new_customer_discount_validity_type refund_active_status refund_window_minutes maintenance_mode ramadan_mode cash_on_delivery
        app_minimum_version_android app_minimum_version_ios app_url_android app_url_ios app_minimum_version_android_store app_url_android_store app_minimum_version_ios_store app_url_ios_store
        app_minimum_version_android_deliveryman app_url_android_deliveryman app_minimum_version_ios_deliveryman app_url_ios_deliveryman';

    /** Nothing of Waddy uses these: rental, parcel, the old dashboard, and the way payouts were timed. */
    private const LEFT_OUT = ['site_direction', 'order_notification_type', 'order_cancelation_rate_limit_status', 'order_cancelation_rate_block_limit', 'order_cancelation_rate_warning_limit', 'prescription_order_status', 'schedule_order_slot_duration_time_format', 'system_php_path'];

    private const TABLES_TOO = [
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'currencies' => 'country currency_code currency_symbol',
        'order_cancel_reasons' => 'reason user_type', 'refund_reasons' => 'reason', 'automated_messages' => 'message', 'store_subscriptions' => 'store_id', 'disbursements' => 'title created_for total_amount', 'orders' => 'order_status user_id store_id zone_id',
        'priority_lists' => 'name type value', 'users' => 'f_name l_name phone', 'delivery_men' => 'f_name l_name phone store_id', 'module_zone' => 'module_id zone_id', 'temp_products' => 'item_id store_id is_rejected',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        foreach (['order_cancel_reasons', 'refund_reasons', 'automated_messages', 'store_subscriptions'] as $table) {
            Schema::hasColumn($table, 'status') || Schema::table($table, fn ($t) => $t->integer('status')->default(1));
        }
        Schema::hasColumn('stores', 'store_business_model') || Schema::table('stores', fn ($t) => $t->string('store_business_model')->default('commission'));
        Schema::hasTable('setting_changes') || (require database_path('migrations/2027_01_08_000001_create_setting_changes_table.php'))->up();
        DB::table('currencies')->insert([['country' => 'Egyptian Pound', 'currency_code' => 'EGP', 'currency_symbol' => 'E£'], ['country' => 'US Dollar', 'currency_code' => 'USD', 'currency_symbol' => '$']]);
        // 1 owner, 2 settings, 3 orders only
        foreach ([1 => null, 2 => ['settings'], 3 => ['order']] as $id => $modules) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => Hash::make('right-one'), 'role_id' => $id, 'is_logged_in' => 1]);
        }
        Http::fake(['*' => Http::response('')]);
        Storage::fake('public');
        Cache::flush();
        Model::clearBootedModels();
        $this->as(1);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function as(int $id): self
    {
        auth('admin')->setUser(Admin::withoutGlobalScopes()->find($id));

        return $this->actingAs(auth('admin')->user(), 'admin');
    }

    private function set(array $values): void
    {
        foreach ($values as $key => $value) {
            DB::table('business_settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
        Cache::flush();
    }

    private function get_(string $key): ?string
    {
        return DB::table('business_settings')->where('key', $key)->value('value');
    }

    /** Saves a page as its form does: all values, with some changed. */
    private function change(string $page, array $new, array $more = [])
    {
        $was = SettingsBook::values($page);
        $all = $new + $was;
        $fields = SettingsBook::all($page);
        $shown = function (string $key) use ($all, $fields, &$shown) {
            [$on, $values] = isset($fields[$key]['when']) ? explode(' ', $fields[$key]['when'], 2) : [null, ''];

            return !$on || (in_array($all[$on], explode(' ', $values), true) && $shown($on));
        };

        return $this->postJson("/admin/setup/$page", $new + $more + array_filter($all, $shown, ARRAY_FILTER_USE_KEY) + ['was' => json_encode($was)]);
    }

    // ------------------------------------------------------------- nothing is lost

    public function test_every_old_setting_has_its_place_and_is_found(): void
    {
        $here = collect(SettingsBook::all())->map(fn ($about, $key) => $about['in'][0] ?? $key)->values()->unique()->all();
        $this->assertSame([], array_values(array_diff(preg_split('/\s+/', self::OLD), $here, self::LEFT_OUT)));
        foreach (SettingsBook::all() as $key => $about) {
            foreach (['en', 'ar'] as $language) {
                foreach (["st_$key", ...array_map(fn ($one) => "st_{$key}_$one", $about[0] === 'choice' ? $about['of'] : [])] as $word) {
                    $this->assertTrue(trans()->has("admin.$word", $language, false), "$language $word");
                }
                $this->assertContains($key, array_column(SettingsBook::find(__("admin.st_$key", [], $language), 200), 'key'), "$language $key");
            }
        }
        foreach (['en', 'ar'] as $language) {
            foreach (SettingsBook::PAGES as $page) {
                foreach (["page_set_$page", "st_page_$page", ...array_map(fn ($card) => "st_card_$card", array_keys(SettingsBook::page($page)))] as $word) {
                    $this->assertTrue(trans()->has("admin.$word", $language, false), "$language $word");
                }
            }
        }
    }

    public function test_the_search_leads_to_the_setting_itself(): void
    {
        $this->assertStringEndsWith('/admin/setup/careful#maintenance_mode', Frame::find('maintenance')[0]['url']);
        $this->assertStringEndsWith('/admin/setup/fees#free_delivery_over', collect(Frame::find('free delivery over'))->first()['url']);
        $this->assertNotEmpty(Frame::find('عموله'), 'Letters that people write in more than one way');
        $this->as(3);
        $this->assertSame([], array_filter(Frame::find('maintenance'), fn ($row) => $row['icon'] === 'settings'));
    }

    public function test_every_page_opens_in_both_languages_for_settings_people_only(): void
    {
        foreach (['en', 'ar'] as $language) {
            app()->setLocale($language);
            foreach ([...SettingsBook::PAGES, 'reasons'] as $page) {
                $html = $this->as(2)->withSession(['local' => $language])->get("/admin/setup/$page")->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/admin\.(st|page)_\w+/', $html, $page);
            }
        }
        $this->as(2)->get('/admin/setup/nothing')->assertNotFound();
        $this->as(3);
        $this->postJson('/admin/setup/fees', ['admin_commission' => '1'])->assertStatus(403);
    }

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        foreach (['business-settings/business-setup' => 'company', 'business-settings/business-setup/order' => 'orders', 'business-settings/business-setup?tab=store' => 'stores', 'business-settings/business-setup/deliveryman' => 'riders', 'business-settings/business-setup/disbursement' => 'payouts',
            'business-settings/business-setup/refund-settings' => 'complaints', 'business-settings/business-setup/automated-message' => 'reasons', 'business-settings/app-settings' => 'versions', 'panel/settings' => 'company', 'refund/settings' => 'complaints', 'customer/settings' => 'customers'] as $old => $new) {
            $this->get("/admin/$old")->assertRedirect("/admin/setup/$new");
        }
        $this->get('/admin/setup/fees');
        $this->assertSame('Fees and payment', AdminMenu::title());
    }

    // ------------------------------------------------------------------- saving

    public function test_only_what_changed_is_saved_and_written_down(): void
    {
        $this->set(['admin_commission' => '13', 'delivery_charge_comission' => '0', 'cash_on_delivery' => '{"status":"1"}']);
        $before = DB::table('business_settings')->count();
        $this->as(2)->change('fees', ['admin_commission' => '15,5'])->assertOk()->assertJson(['message' => __('admin.st_saved')]);
        $this->assertSame('15.5', $this->get_('admin_commission'));
        $this->assertSame($before, DB::table('business_settings')->count(), 'Settings nobody touched are not written');
        $this->assertSame([['admin_commission', '13', '15.5', 2]], DB::table('setting_changes')->get()->map(fn ($row) => [$row->key, $row->old, $row->new, (int) $row->admin_id])->all());
        $this->change('fees', [])->assertJson(['message' => __('admin.st_same')]);
        $this->get('/admin/setup/fees')->assertSee('Admin2')->assertSee('15.5%');
        // Somebody else changed another setting while this form was open.
        $was = SettingsBook::values('fees');
        $this->set(['delivery_charge_comission' => '7']);
        $this->postJson('/admin/setup/fees', ['admin_commission' => '20', 'delivery_charge_comission' => '0', 'was' => json_encode($was)])->assertOk();
        $this->assertSame(['20', '7'], [$this->get_('admin_commission'), $this->get_('delivery_charge_comission')]);
    }

    public function test_wrong_values_are_refused_and_nothing_is_half_saved(): void
    {
        $this->set(['admin_commission' => '13', 'home_delivery_status' => '1', 'takeaway_status' => '1']);
        $this->change('fees', ['delivery_charge_comission' => '5', 'admin_commission' => '120'])->assertStatus(422)->assertJson(['field' => 'admin_commission']);
        $this->assertNull($this->get_('delivery_charge_comission'));
        foreach ([['company', 'business_name', ''], ['company', 'email_address', 'x@'], ['company', 'country', 'QQ'], ['company', 'default_location', '100, 20'], ['orders', 'schedule_order_slot_duration', '1.5'], ['riders', 'dispatch_wave_size', '11'], ['riders', 'dispatch_offer_seconds', '5'],
            ['riders', 'rider_business_model', 'robots'], ['versions', 'app_url_ios', 'javascript:alert(1)'], ['versions', 'app_minimum_version_android', 'v3'], ['payouts', 'store_disbursement_create_time', '25:00'], ['customers', 'loyalty_point_exchange_rate', '0'], ['fees', 'admin_commission', ['1']]] as [$page, $key, $value]) {
            $this->change($page, [$key => $value], $page === 'company' && $key !== 'business_name' ? ['business_name' => 'Waddy'] : [])->assertStatus(422)->assertJson(['field' => $key]);
        }
        $this->change('orders', ['home_delivery_status' => '0', 'takeaway_status' => '0'])->assertStatus(422);
        $this->assertSame('1', $this->get_('takeaway_status'));
        $this->assertSame(0, DB::table('setting_changes')->count());
    }

    public function test_settings_that_are_kept_together(): void
    {
        $this->set(['extra_packaging_data' => '{"grocery":0,"food":0,"parcel":1}', 'cash_on_delivery' => '{"status":"1"}', 'default_location' => '{"lat":"29.958347944495326","lng":"31.25908482123954"}', 'business_name' => 'Waddy', 'country' => 'EG']);
        $this->change('orders', ['packing_food' => '1', 'home_delivery_status' => '1'])->assertOk();
        $this->assertEquals(['grocery' => 0, 'food' => 1, 'parcel' => 1], json_decode($this->get_('extra_packaging_data'), true));
        $this->change('fees', ['cash_on_delivery' => '0'])->assertOk();
        $this->assertSame('{"status":"0"}', $this->get_('cash_on_delivery'));
        $this->change('company', ['address' => 'Maadi'], ['latitude' => '29.958348', 'longitude' => '31.259085'])->assertOk();
        $this->assertStringContainsString('29.958347944495326', $this->get_('default_location'), 'A pin nobody moved stays as exact as it was');
        $this->change('company', [], ['latitude' => '30.05', 'longitude' => '31.25'])->assertOk();
        $this->assertSame('{"lat":"30.050000","lng":"31.250000"}', $this->get_('default_location'));
        $this->change('stores', ['product_approval' => '1'])->assertStatus(422);
        $this->change('stores', ['product_approval' => '1', 'approve_price' => '1'])->assertOk();
        $this->assertSame(1, json_decode($this->get_('product_approval_datas'), true)['Update_product_price']);
    }

    public function test_free_delivery_leaves_no_amount_behind(): void
    {
        $this->change('fees', ['admin_free_delivery_status' => '1', 'free_delivery_over' => ''])->assertStatus(422)->assertJson(['field' => 'free_delivery_over']);
        $this->change('fees', ['admin_free_delivery_status' => '1', 'free_delivery_over' => '400'])->assertOk();
        $this->assertSame(['1', 'free_delivery_by_order_amount', '400'], array_map($this->get_(...), ['admin_free_delivery_status', 'admin_free_delivery_option', 'free_delivery_over']));
        // The hidden settings are not sent.
        $this->postJson('/admin/setup/fees', ['admin_free_delivery_status' => '0', 'was' => json_encode(SettingsBook::values('fees'))])->assertOk();
        $this->assertSame(['0', null, null], array_map($this->get_(...), ['admin_free_delivery_status', 'admin_free_delivery_option', 'free_delivery_over']), 'Changing an order reads the amount alone');
    }

    public function test_a_logo_is_a_picture(): void
    {
        $this->set(['business_name' => 'Waddy']);
        $base = ['was' => json_encode(SettingsBook::values('company'))];
        $this->post('/admin/setup/company', $base + ['logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post('/admin/setup/company', $base + ['logo' => UploadedFile::fake()->image('logo.png', 300, 100)], ['Accept' => 'application/json'])->assertOk();
        $this->assertNotNull($this->get_('logo'));
        Storage::disk('public')->assertExists('business/' . $this->get_('logo'));
    }

    // ------------------------------------------------------------- with the password

    public function test_careful_settings_ask_for_the_password(): void
    {
        RateLimiter::clear('setup-password:1');
        $this->change('careful', ['maintenance_mode' => '1'])->assertStatus(422)->assertJson(['field' => 'current']);
        $this->change('careful', ['maintenance_mode' => '1', 'current' => 'wrong'])->assertStatus(422);
        $this->assertNull($this->get_('maintenance_mode'));
        $this->change('careful', ['maintenance_mode' => '1', 'current' => 'right-one'])->assertOk();
        $this->assertSame('1', $this->get_('maintenance_mode'));
        $this->assertStringNotContainsString('right-one', json_encode(DB::table('setting_changes')->get()));
        foreach (range(1, 5) as $try) {
            $this->change('careful', ['maintenance_mode' => '0', 'current' => 'wrong']);
        }
        $this->change('careful', ['maintenance_mode' => '0', 'current' => 'right-one'])->assertStatus(422)->assertJson(['message' => __('admin.st_wrong_tries')]);
        $this->assertFalse(app('router')->has('admin.maintenance-mode'), 'No address that closes the apps by itself');
    }

    public function test_how_stores_pay_cannot_leave_a_store_without_a_way(): void
    {
        $password = ['current' => 'right-one'];
        $this->set(['commission_business_model' => '1', 'subscription_business_model' => '1']);
        $this->change('careful', ['commission_business_model' => '0', 'subscription_business_model' => '0'], $password)->assertStatus(422);
        DB::table('store_subscriptions')->insert(['store_id' => 1, 'status' => 1]);
        $this->change('careful', ['subscription_business_model' => '0'], $password)->assertStatus(422)->assertJson(['field' => 'subscription_business_model']);
        DB::table('store_subscriptions')->delete();
        DB::table('stores')->limit(1)->update(['store_business_model' => 'subscription']);
        $this->change('careful', ['subscription_business_model' => '0'], $password)->assertOk();
        $this->assertSame(['commission'], DB::table('stores')->distinct()->pluck('store_business_model')->all());
        $this->change('careful', ['currency' => 'XXX'], $password)->assertStatus(422);
        $this->change('careful', ['currency' => 'USD'], $password)->assertOk();
        $this->assertSame('USD', $this->get_('currency'));
    }

    // -------------------------------------------------------- reasons and messages

    public function test_reasons_in_both_languages(): void
    {
        $this->get('/admin/setup/reasons')->assertSee(__('admin.st_cancel_customer_none'));
        $this->postJson('/admin/setup/reasons/cancel', ['who' => 'customer'])->assertStatus(422);
        $this->postJson('/admin/setup/reasons/cancel', ['who' => 'nobody', 'text_en' => 'x'])->assertStatus(422);
        $this->postJson('/admin/setup/reasons/cancel', ['who' => 'customer', 'text_en' => 'Too late', 'text_ar' => 'تأخر'])->assertOk();
        $this->postJson('/admin/setup/reasons/refund', ['text_ar' => 'ناقص'])->assertOk();
        $this->postJson('/admin/setup/reasons/ready', ['text_en' => 'Where is it?'])->assertOk();
        $this->assertSame('Too late', DB::table('order_cancel_reasons')->value('reason'));
        $this->assertSame('ناقص', DB::table('refund_reasons')->value('reason'));
        $this->assertSame(['ar' => 'تأخر', 'en' => 'Too late'], DB::table('translations')->where('translationable_type', 'App\Models\OrderCancelReason')->orderBy('locale')->pluck('value', 'locale')->all());
        $this->get('/admin/setup/reasons')->assertSee('Too late')->assertDontSee(__('admin.st_cancel_customer_none'));
        $id = DB::table('order_cancel_reasons')->value('id');
        $this->postJson("/admin/setup/reasons/cancel/$id/turn", ['status' => 0])->assertOk();
        $this->get('/admin/setup/reasons')->assertSee(__('admin.st_cancel_customer_none'), false);
        $this->postJson("/admin/setup/reasons/cancel/$id", ['who' => 'store', 'text_en' => 'Closed', 'text_ar' => ''])->assertOk();
        $this->assertSame(['store', 'Closed', 1], [DB::table('order_cancel_reasons')->value('user_type'), DB::table('order_cancel_reasons')->value('reason'), DB::table('translations')->where('translationable_type', 'App\Models\OrderCancelReason')->count()]);
        $this->deleteJson("/admin/setup/reasons/cancel/$id")->assertOk();
        $this->assertSame(0, DB::table('translations')->where('translationable_type', 'App\Models\OrderCancelReason')->count());
        $this->postJson('/admin/setup/reasons/other', ['text_en' => 'x'])->assertNotFound();
    }

    // ------------------------------------------------------------- automatic payouts

    public function test_automatic_payouts_come_on_their_day_and_once(): void
    {
        $due = function (string $when, array $settings) {
            Carbon::setTestNow(Carbon::parse($when, 'Africa/Cairo'));
            $this->set($settings + ['store_disbursement_made_on' => null, 'disbursement_type' => 'automated', 'store_disbursement_create_time' => '12:00']);
            AutomaticPayouts::makeDue('store');

            return $this->get_('store_disbursement_made_on');
        };
        $this->assertNull($due('2026-12-28 12:05', ['disbursement_type' => 'manual']));
        $this->assertNull($due('2026-12-28 11:59', ['store_disbursement_time_period' => 'daily']));
        $this->assertSame('2026-12-28', $due('2026-12-28 12:00', []));
        $this->assertSame('2026-12-28', $due('2026-12-28 12:59', []), 'A little late still counts');
        $this->assertNull($due('2026-12-28 13:00', []));
        $this->assertNull($due('2026-12-28 12:00', ['store_disbursement_time_period' => 'weekly', 'store_disbursement_week_start' => 'sunday']), 'A Monday');
        $this->assertSame('2026-12-27', $due('2026-12-27 12:00', []));
        $this->assertNull($due('2026-12-30 12:00', ['store_disbursement_time_period' => 'monthly']));
        $this->assertSame('2026-12-31', $due('2026-12-31 12:00', []));
        $this->assertSame('2027-02-28', $due('2027-02-28 12:00', []));
        $this->artisan('store:disbursement')->expectsOutputToContain('Nothing is due')->assertSuccessful();
    }
}
