<?php

namespace Tests\Unit;

use App\CentralLogics\SMS_module;
use App\Mail\TestEmailSender;
use App\Models\Admin;
use App\Services\AdminPanel\ConnectionsBook;
use App\Services\AdminPanel\SettingPlaces;
use App\Services\AdminPanel\SettingsBook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** The settings with keys and doors (AD-8 part 2): a key never leaves the server, and nothing is saved without the password. */
class AdminConnectionsTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'currencies' => 'country currency_code currency_symbol',
        'order_cancel_reasons' => 'reason user_type', 'refund_reasons' => 'reason', 'automated_messages' => 'message', 'store_subscriptions' => 'store_id', 'disbursements' => 'title created_for total_amount', 'orders' => 'order_status user_id store_id zone_id',
        'users' => 'f_name l_name phone', 'delivery_men' => 'f_name l_name phone store_id', 'module_zone' => 'module_id zone_id', 'temp_products' => 'item_id store_id is_rejected',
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
        Schema::dropIfExists('addon_settings'); // the shared one has numbers as ids
        Schema::create('addon_settings', function ($t) {
            $t->string('id')->primary();
            foreach (['key_name', 'live_values', 'test_values', 'settings_type', 'additional_data'] as $column) {
                $t->text($column)->nullable();
            }
            $t->string('mode')->default('live');
            $t->integer('is_active')->default(1);
            $t->timestamps();
        });
        Schema::hasTable('data_settings') || Schema::create('data_settings', fn ($t) => [$t->id(), $t->string('key')->nullable(), $t->text('value')->nullable(), $t->string('type')->nullable(), $t->timestamps()]);
        foreach (['admin' => 'admin', 'admin_employee' => 'admin-employee', 'store' => 'vendor', 'store_employee' => 'vendor-employee'] as $who => $address) {
            DB::table('data_settings')->insert(['key' => "{$who}_login_url", 'type' => "login_$who", 'value' => $address]);
        }
        Schema::hasColumn('stores', 'store_business_model') || Schema::table('stores', fn ($t) => $t->string('store_business_model')->default('commission'));
        Schema::hasTable('setting_changes') || (require database_path('migrations/2027_01_08_000001_create_setting_changes_table.php'))->up();
        DB::table('currencies')->insert([['country' => 'Egyptian Pound', 'currency_code' => 'EGP', 'currency_symbol' => 'E£'], ['country' => 'US Dollar', 'currency_code' => 'USD', 'currency_symbol' => '$']]);
        // 1 owner, 2 settings, 3 orders only
        foreach ([1 => null, 2 => ['settings'], 3 => ['order']] as $id => $modules) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => Hash::make('right-one'), 'role_id' => $id, 'is_logged_in' => 1]);
        }
        Schema::hasTable('offline_payment_methods') || (require database_path('migrations/2023_08_10_131937_create_offline_payment_methods_table.php'))->up();
        DB::table('offline_payment_methods')->insert(['method_name' => 'InstaPay', 'method_fields' => '[]', 'method_informations' => '[]', 'status' => 1]);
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

        return $this->postJson("/admin/setup/$page", $new + $more + ['current' => 'right-one'] + array_filter($all, $shown, ARRAY_FILTER_USE_KEY) + ['was' => json_encode($was)]);
    }

    private function gateway(string $name, string $type = 'payment_config'): array
    {
        $row = DB::table('addon_settings')->where(['key_name' => $name, 'settings_type' => $type])->first();
        $this->assertSame(json_decode($row->live_values, true), json_decode($row->test_values, true));

        return json_decode($row->live_values, true) + ['is_active' => (int) $row->is_active, 'column' => $row->mode];
    }

    private const NOON = ['noon_status' => '1', 'noon_mode' => 'live', 'noon_business_identifier' => 'waddy', 'noon_application_identifier' => 'app', 'noon_application_key' => 'noon-key-0123456789', 'noon_order_category' => 'pay', 'noon_webhook_key_id' => 'k1', 'noon_webhook_secret' => 'noon-secret-987654'];

    // --------------------------------------------------------------- the pages

    public function test_every_page_opens_in_both_languages_and_is_found(): void
    {
        foreach (['en', 'ar'] as $language) {
            app()->setLocale($language);
            session(['local' => $language]);
            foreach (ConnectionsBook::PAGES as $page) {
                $this->get("/admin/setup/$page")->assertOk()->assertSee(__("admin.page_set_$page"))->assertSee('name="current"', false)->assertDontSee('admin.st_')->assertDontSee('admin.page_');
            }
            foreach (SettingsBook::all() as $key => $about) {
                foreach ([...array_map(fn ($one) => ($about['names'] ?? "admin.st_{$key}_") . $one, is_array($about['of'] ?? null) && ($about[0] === 'choice' || isset($about['names'])) ? $about['of'] : []), "admin.st_$key"] as $word) {
                    $this->assertTrue(trans()->has($word, $language, false), "$language $word");
                }
            }
        }
        $this->as(3)->get('/admin/setup/cards')->assertDontSee('noon_application_key');
        $this->postJson('/admin/setup/cards', ['digital_payment' => '1', 'current' => 'right-one'])->assertForbidden();
        $this->postJson('/admin/setup/mail/test', ['to' => 'a@x.test'])->assertForbidden();
    }

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        foreach ([
            'login-settings/login-setup' => 'signin', 'login-url-setup' => 'doors', 'fcm-config' => 'firebase', 'business-setup/websocket' => 'live', 'third-party/sms-module' => 'codes', 'third-party/firebase-otp' => 'codes', 'third-party/payment-method' => 'cards',
            'third-party/config-setup' => 'maps', 'third-party/mail-config' => 'mail', 'third-party/social-login/view' => 'social', 'third-party/recaptcha' => 'robots', 'third-party/meta-capi' => 'meta', 'third-party/storage-connection' => 'files',
        ] as $before => $now) {
            $this->get("/admin/business-settings/$before")->assertRedirect("/admin/setup/$now");
        }
        $this->get('/admin/business-settings/toggle-settings/maintenance_mode/1')->assertNotFound(); // any setting could be changed by opening a link
        $this->assertNull($this->get_('maintenance_mode'));
    }

    // ---------------------------------------------------------------- the keys

    public function test_a_key_is_never_shown_and_an_empty_field_keeps_it(): void
    {
        $this->set(['digital_payment' => '{"status":"1"}']);
        $this->change('cards', self::NOON)->assertOk();
        $this->assertSame(['noon-key-0123456789', 'live', '1', 1, 'live', 'eg'], [($now = $this->gateway('noon'))['application_key'], $now['mode'], $now['status'], $now['is_active'], $now['column'], $now['region']]);
        $page = $this->get('/admin/setup/cards')->assertOk()->assertSee('•••• 6789')->getContent();
        $this->assertStringNotContainsString('noon-key', $page);
        $this->assertStringNotContainsString('noon-secret', $page);
        $written = DB::table('setting_changes')->get()->toJson();
        $this->assertStringNotContainsString('noon-key', $written);
        $this->assertStringNotContainsString('noon-secret', $written);
        $this->assertStringNotContainsString('noon-secret', json_encode(SettingsBook::values('cards')));

        // The form sends empty fields for the keys.
        $this->change('cards', ['noon_application_key' => '', 'noon_webhook_secret' => '', 'noon_order_category' => 'food'])->assertOk();
        $this->assertSame(['noon-key-0123456789', 'noon-secret-987654', 'food'], [$this->gateway('noon')['application_key'], $this->gateway('noon')['webhook_secret'], $this->gateway('noon')['order_category']]);
        // A key that is needed cannot be taken away, others can.
        $this->change('cards', ['noon_application_key' => ''], ['remove' => ['noon_application_key']])->assertStatus(422)->assertJson(['field' => 'noon_application_key']);
        $this->set(['map_api_key' => 'maps-key-0000001234']);
        $this->change('maps', ['map_api_key' => ''])->assertJson(['message' => __('admin.st_same')]);
        $this->change('maps', ['map_api_key' => ''], ['remove' => ['map_api_key']])->assertOk();
        $this->assertNull($this->get_('map_api_key'));
    }

    public function test_nothing_is_saved_without_the_password(): void
    {
        foreach (ConnectionsBook::PAGES as $page) {
            RateLimiter::clear('setup-password:1');
            $this->change($page, [], ['current' => 'wrong'])->assertStatus(422)->assertJson(['field' => 'current']);
        }
        $this->change('live', ['websocket_status' => '1', 'websocket_url' => 'ws.waddy.test'], ['current' => 'wrong'])->assertStatus(422);
        $this->assertNull($this->get_('websocket_url'));
        $this->assertSame(0, DB::table('setting_changes')->count());
    }

    // ------------------------------------------------------------------ payment

    public function test_paying_online_needs_a_noon_that_is_complete(): void
    {
        $this->change('cards', ['digital_payment' => '1'])->assertStatus(422)->assertJson(['field' => 'noon_status']);
        $this->change('cards', ['digital_payment' => '1', 'noon_application_key' => ''] + self::NOON)->assertStatus(422)->assertJson(['field' => 'noon_application_key']);
        $this->assertNull($this->get_('digital_payment'));
        DB::table('offline_payment_methods')->update(['status' => 0]);
        $this->change('cards', ['offline_payment_status' => '1'])->assertStatus(422)->assertJson(['field' => 'offline_payment_status']); // nowhere to send the money
        DB::table('offline_payment_methods')->update(['status' => 1]);
        $this->change('cards', ['digital_payment' => '1', 'offline_payment_status' => '1', 'noon_title' => 'Card'] + self::NOON)->assertOk();
        $this->assertSame(['{"status":"1"}', '1'], [$this->get_('digital_payment'), $this->get_('offline_payment_status')]);
        $this->assertSame('Card', json_decode(DB::table('addon_settings')->where('key_name', 'noon')->value('additional_data'))->gateway_title);
        $this->change('cards', ['noon_status' => '0'])->assertStatus(422);
        // The address for Noon's portal is only shown.
        $this->change('cards', ['noon_webhook' => 'https://elsewhere.test'])->assertJson(['message' => __('admin.st_same')]);
    }

    public function test_a_card_logo_is_kept_with_the_service(): void
    {
        $this->post('/admin/setup/cards', ['noon_logo' => UploadedFile::fake()->image('v.png', 90, 30), 'was' => '{}', 'current' => 'right-one'], ['Accept' => 'application/json'])->assertOk();
        $look = json_decode(DB::table('addon_settings')->where('key_name', 'noon')->value('additional_data'));
        Storage::disk('public')->assertExists("payment_modules/gateway_image/$look->gateway_image");
        $this->assertSame('public', $look->storage);
        $this->get('/admin/setup/cards')->assertOk()->assertSee($look->gateway_image);
    }

    // ------------------------------------------------------------ codes and mail

    public function test_one_service_sends_the_codes_and_the_others_keep_their_keys(): void
    {
        $this->change('codes', ['sms_gateway' => 'twilio', 'sms_twilio_sid' => 'AC1', 'sms_twilio_token' => 'twilio-token-0001', 'sms_twilio_messaging_service_sid' => 'MG1', 'sms_twilio_otp_template' => 'No code here'])->assertStatus(422)->assertJson(['field' => 'sms_twilio_otp_template']);
        $this->change('codes', ['sms_gateway' => 'twilio', 'sms_twilio_sid' => 'AC1', 'sms_twilio_token' => 'twilio-token-0001', 'sms_twilio_messaging_service_sid' => 'MG1'])->assertOk();
        $this->assertSame(['1', 'Your code is #OTP#', ''], [($now = $this->gateway('twilio', 'sms_config'))['status'], $now['otp_template'], $now['from']]); // the text nobody changed is there too
        $this->change('codes', ['sms_gateway' => 'akedly', 'sms_akedly_api_key' => 'akedly-key-00001', 'sms_akedly_pipeline_id' => 'p1'])->assertOk();
        $this->assertSame(['0', 0, 'twilio-token-0001'], [($now = $this->gateway('twilio', 'sms_config'))['status'], $now['is_active'], $now['token']]);
        $this->assertSame('akedly-key-00001', SMS_module::get_settings('akedly')['api_key']);
        $this->assertSame('akedly', SettingsBook::values('codes')['sms_gateway']);
        $this->assertSame(1, DB::table('addon_settings')->where('settings_type', 'sms_config')->where('is_active', 1)->count());
        $this->set(['otp_login_status' => '1']);
        $this->change('codes', ['sms_gateway' => 'none'])->assertStatus(422)->assertJson(['field' => 'sms_gateway']);
        $this->change('codes', ['sms_gateway' => 'none', 'firebase_otp_verification' => '1', 'firebase_web_api_key' => 'firebase-web-0001'])->assertOk();
        $this->assertSame('none', SettingsBook::values('codes')['sms_gateway']);
    }

    public function test_the_mail_server_is_saved_whole_and_can_be_tried(): void
    {
        $this->change('mail', ['mail_host' => 'smtp.waddy.test', 'mail_name' => 'Waddy', 'mail_email_id' => 'hi@waddy.test'])->assertOk();
        // The program reads all of them at once and stops at the first that is missing.
        $this->assertEquals(['status' => '1', 'name' => 'Waddy', 'host' => 'smtp.waddy.test', 'driver' => 'smtp', 'port' => '587', 'username' => '', 'email_id' => 'hi@waddy.test', 'encryption' => 'tls', 'password' => ''], json_decode($this->get_('mail_config'), true));
        $this->change('mail', ['mail_password' => 'mail-password-01'])->assertOk();
        $this->assertStringNotContainsString('mail-password', $this->get('/admin/setup/mail')->getContent());
        $this->set(['email_verification_status' => '1']);
        $this->change('mail', ['mail_status' => '0'])->assertStatus(422);

        Mail::fake();
        $this->postJson('/admin/setup/mail/test', ['to' => 'nobody'])->assertStatus(422);
        $this->postJson('/admin/setup/mail/test', ['to' => 'team@waddy.test'])->assertOk();
        Mail::assertSent(TestEmailSender::class, fn ($mail) => $mail->hasTo('team@waddy.test'));
        foreach (range(1, 4) as $again) {
            $this->postJson('/admin/setup/mail/test', ['to' => 'team@waddy.test'])->assertOk();
        }
        $this->postJson('/admin/setup/mail/test', ['to' => 'team@waddy.test'])->assertStatus(422);
    }

    // ------------------------------------------------------------------- doors

    public function test_customers_always_keep_a_way_in(): void
    {
        $this->set(['manual_login_status' => '1']);
        $this->change('signin', ['manual_login_status' => '0', 'otp_login_status' => '0', 'social_login_status' => '0'])->assertStatus(422);
        $this->change('signin', ['otp_login_status' => '1'])->assertStatus(422); // nothing sends codes
        $this->change('signin', ['manual_login_status' => '1', 'social_login_status' => '1', 'google_login_status' => '1'])->assertStatus(422)->assertJson(['message' => __('admin.st_together_signin_google')]);
        $this->set(['social_login' => '[{"login_medium":"google","client_id":"g1","client_secret":"google-secret-01","status":"1"},{"login_medium":"facebook","client_id":"","client_secret":"","status":""}]']);
        $this->change('signin', ['manual_login_status' => '1', 'social_login_status' => '1', 'google_login_status' => '1'])->assertOk();
        $this->change('social', ['google_status' => '0'])->assertStatus(422)->assertJson(['field' => 'google_status']);
        $this->change('signin', ['email_verification_status' => '1'])->assertOk(); // the mail server counts as on until it is switched off
        $this->change('signin', ['social_login_status' => '0'])->assertOk();
        $this->assertSame('0', $this->get_('google_login_status'));
        $this->change('social', ['google_status' => '0'])->assertOk();
    }

    public function test_sign_in_connections_keep_the_form_the_apps_read(): void
    {
        $this->set(['social_login' => '[{"login_medium":"google","client_id":"g1","client_secret":"google-secret-01","status":"1"},{"login_medium":"facebook","client_id":"f1","client_secret":"","status":""}]']);
        $this->change('social', ['google_client_id' => 'g2'])->assertOk();
        $rows = json_decode($this->get_('social_login'), true);
        $this->assertSame(['google', 'g2', 'google-secret-01', '1'], [$rows[0]['login_medium'], $rows[0]['client_id'], $rows[0]['client_secret'], $rows[0]['status']]);
        $this->assertSame('f1', $rows[1]['client_id']);

        $key = fn (string $inside) => UploadedFile::fake()->createWithContent('AuthKey.p8', $inside);
        $send = fn ($file) => $this->post('/admin/setup/social', ['apple_status' => '1', 'apple_team_id' => 'T1', 'apple_key_id' => 'K1', 'apple_client_id' => 'com.waddy', 'apple_service_file' => $file, 'was' => '{}', 'current' => 'right-one'], ['Accept' => 'application/json']);
        $send($key('hello'))->assertStatus(422)->assertJson(['field' => 'apple_service_file']);
        $send($key("-----BEGIN PRIVATE KEY-----\nabc\n-----END PRIVATE KEY-----"))->assertOk();
        $apple = json_decode($this->get_('apple_login'), true)[0];
        $this->assertSame(['apple', 'T1', 'com.waddy', '', ''], [$apple['login_medium'], $apple['team_id'], $apple['client_id'], $apple['client_id_app'], $apple['redirect_url_react']]);
        Storage::disk('public')->assertExists("apple-login/$apple[service_file]");
        $this->assertStringNotContainsString($apple['service_file'], $this->get('/admin/setup/social')->getContent());
    }

    public function test_sign_in_addresses_are_different_and_simple(): void
    {
        $this->change('doors', ['admin_login_url' => 'vendor'])->assertStatus(422);
        $this->change('doors', ['admin_login_url' => 'a b'])->assertStatus(422)->assertJson(['field' => 'admin_login_url']);
        $this->change('doors', ['admin_login_url' => ''])->assertStatus(422);
        $this->change('doors', ['admin_login_url' => 'waddy-team-7'])->assertOk();
        $this->assertSame('waddy-team-7', DB::table('data_settings')->where(['key' => 'admin_login_url', 'type' => 'login_admin'])->value('value'));
        $this->assertSame(4, DB::table('data_settings')->count());
    }

    // --------------------------------------------------------------- the others

    public function test_firebase_takes_the_whole_file_of_the_right_project(): void
    {
        $file = fn (string $project) => json_encode(['type' => 'service_account', 'project_id' => $project, 'private_key_id' => 'abcdef123456', 'private_key' => "-----BEGIN PRIVATE KEY-----\nxyz\n-----END PRIVATE KEY-----", 'client_email' => 'x@waddy.test']);
        File::partialMock()->shouldReceive('put')->once()->withArgs(fn ($path, $text) => str_ends_with($path, 'firebase-messaging-sw.js') && str_contains($text, '"projectId": "waddy-1"') && !str_contains($text, 'PRIVATE'))->andReturn(1);
        $this->change('firebase', ['push_notification_service_file_content' => '{"type":"service_account"}'])->assertStatus(422);
        $this->change('firebase', ['push_notification_service_file_content' => $file('other'), 'fcm_projectId' => 'waddy-1'])->assertStatus(422)->assertJson(['field' => 'push_notification_service_file_content']);
        $this->change('firebase', ['push_notification_service_file_content' => $file('waddy-1'), 'fcm_projectId' => 'waddy-1', 'fcm_apiKey' => 'web-api-key-0001'])->assertOk();
        $this->assertSame(['waddy-1', $file('waddy-1')], [$this->get_('fcm_project_id'), $this->get_('push_notification_service_file_content')]);
        $this->assertCount(7, json_decode($this->get_('fcm_credentials'), true));
        $this->get('/admin/setup/firebase')->assertOk()->assertSee('•••• waddy-1 3456')->assertDontSee('PRIVATE KEY')->assertDontSee('web-api-key');
        $this->assertStringNotContainsString('PRIVATE', DB::table('setting_changes')->get()->toJson());
    }

    public function test_storage_robots_and_meta_are_saved_whole(): void
    {
        $this->change('files', ['local_storage' => '0', 's3_key' => 'AK', 's3_secret' => 's3-secret-000001', 's3_region' => 'eu', 's3_bucket' => 'b', 's3_url' => 'https://f.waddy.test'])->assertStatus(422)->assertJson(['field' => 's3_end_point']);
        $this->assertNull($this->get_('local_storage'));
        $this->change('files', ['local_storage' => '0', 's3_key' => 'AK', 's3_secret' => 's3-secret-000001', 's3_region' => 'eu', 's3_bucket' => 'b', 's3_url' => 'https://f.waddy.test', 's3_end_point' => 'https://s3.waddy.test'])->assertOk();
        $this->assertSame(['0', '1'], [$this->get_('local_storage'), $this->get_('3rd_party_storage')]);
        $this->assertEqualsCanonicalizing(['key', 'secret', 'region', 'bucket', 'url', 'end_point'], array_keys(json_decode($this->get_('s3_credential'), true)));
        $this->change('robots', ['robots_status' => '1', 'robots_site_key' => 'site', 'robots_secret_key' => 'robot-secret-0001'])->assertOk();
        $this->assertEquals(['status' => '1', 'site_key' => 'site', 'secret_key' => 'robot-secret-0001'], json_decode($this->get_('recaptcha'), true));
        $this->change('meta', ['meta_status' => '1', 'meta_dataset_id' => '123'])->assertOk();
        $this->assertEquals(['status' => '1', 'dataset_id' => '123', 'access_token' => ''], json_decode($this->get_('meta_capi'), true));
    }
}
