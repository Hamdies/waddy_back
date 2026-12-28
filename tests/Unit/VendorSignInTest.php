<?php

namespace Tests\Unit;

use App\CentralLogics\Helpers;
use App\Mail\PasswordResetRequestMail;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Support\VendorLanguage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

/** Signing in to the store dashboard (RD-9). */
class VendorSignInTest extends VendorApiTestCase
{
    private const GOOD = 'Right-pass-1';

    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('vendors', function ($t) {
            foreach (['password', 'remember_token', 'login_remember_token'] as $column) {
                $t->string($column)->nullable();
            }
        });
        Schema::table('vendor_employees', function ($t) {
            foreach (['password', 'remember_token', 'login_remember_token', 'email', 'phone', 'f_name', 'l_name', 'is_logged_in', 'employee_role_id'] as $column) {
                $t->string($column)->nullable();
            }
        });
        foreach (['password_resets' => 'email token created_by', 'phone_verifications' => 'phone token otp_hit_count is_temp_blocked temp_block_time', 'admins' => 'f_name email password role_id remember_token login_remember_token is_logged_in phone'] as $name => $columns) {
            Schema::create($name, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        DB::table('data_settings')->insert([
            ['key' => 'store_login_url', 'value' => 'vendor', 'type' => 'login_store'], ['key' => 'store_employee_login_url', 'value' => 'vendor-employee', 'type' => 'login_store_employee'],
            ['key' => 'admin_login_url', 'value' => 'admin', 'type' => 'login_admin'], ['key' => 'admin_employee_login_url', 'value' => 'admin-employee', 'type' => 'login_admin_employee'],
        ]);
        DB::table('business_settings')->insert(['key' => 'system_language', 'value' => json_encode([
            ['id' => 1, 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => true], ['id' => 2, 'code' => 'ar', 'direction' => 'rtl', 'status' => 1, 'default' => false],
        ])]);
        DB::table('vendors')->update(['password' => bcrypt(self::GOOD)]);
        DB::table('vendor_employees')->insert(['id' => 5, 'f_name' => 'Mona', 'email' => 'mona@x.test', 'phone' => '01055500005', 'password' => bcrypt(self::GOOD), 'store_id' => 1, 'vendor_id' => 1, 'status' => 1, 'is_logged_in' => 0]);
        config(['mail.status' => true]);
        Mail::fake();
    }

    private function in(string $who, string $password = self::GOOD, array $more = [])
    {
        return $this->postJson('/vendor-panel/sign-in', ['who' => $who, 'password' => $password] + $more);
    }

    /** The same person in a new browser. */
    private function fresh(): void
    {
        Auth::forgetGuards();
        session()->flush();
        $this->defaultCookies = [];
        RateLimiter::clear('store-sign-in:127.0.0.1');
    }

    private function link(string $by, string $email, $made = null): string
    {
        DB::table('password_resets')->insert(['email' => $email, 'token' => $token = str_repeat($by[0], 40) . strlen($email), 'created_by' => $by, 'created_at' => $made ?? now()]);

        return $token;
    }

    public function test_owner_and_team_use_one_page_with_email_or_phone(): void
    {
        foreach (['/login/vendor', '/login/vendor-employee'] as $page) {
            $this->get($page)->assertOk()->assertSee('data-step="code"', false)->assertSee('sign-in.js', false)->assertDontSee('bootstrap', false);
        }
        foreach (['v1@x.test' => 'vendor', '+201000000001' => 'vendor', '01000000001' => 'vendor', 'mona@x.test' => 'vendor_employee', '+20 105 550 0005' => 'vendor_employee'] as $who => $guard) {
            $this->fresh();
            $answer = $this->in($who)->assertOk()->assertJsonPath('url', route('vendor.dashboard'));
            $this->assertTrue(auth($guard)->check(), $who);
            foreach ($answer->headers->getCookies() as $cookie) {
                $this->assertNotContains($cookie->getName(), ['p_token', 'e_token']);
                $this->assertStringNotContainsString('remember_', $cookie->getName());
            }
        }
        $this->assertEquals(1, VendorEmployee::find(5)->is_logged_in);
        $this->get('/login/vendor')->assertRedirect(route('vendor.dashboard'));
    }

    public function test_a_wrong_password_and_an_unknown_address_look_the_same_and_are_limited(): void
    {
        $wrong = $this->in('v1@x.test', 'nope')->assertStatus(422)->json();
        $this->assertSame($wrong, $this->in('nobody@x.test', 'nope')->assertStatus(422)->json());
        $this->in('v1@x.test', '')->assertStatus(422)->assertJsonPath('why', 'sign_empty');
        for ($i = 0; $i < 4; $i++) {
            $this->in('v1@x.test', 'nope')->assertStatus(422);
        }
        $this->in('v1@x.test')->assertStatus(429);
        $this->in('v2@x.test')->assertOk(); // the others of the shop still come in
    }

    public function test_who_may_not_come_in_is_told_why_only_after_the_right_password(): void
    {
        DB::table('stores')->where('id', 1)->update(['status' => 0]);
        $this->in('mona@x.test', 'nope')->assertJsonPath('why', 'sign_wrong');
        $this->in('mona@x.test')->assertStatus(422)->assertJsonPath('why', 'sign_no_open');
        $this->in('v1@x.test')->assertOk();
        $this->fresh();
        DB::table('stores')->where('id', 1)->update(['status' => 1]);
        DB::table('vendor_employees')->update(['status' => 0]);
        $this->in('mona@x.test')->assertJsonPath('why', 'sign_no_person');
        DB::table('vendors')->where('id', 2)->update(['status' => 0]);
        $this->in('v2@x.test')->assertJsonPath('why', 'sign_no_account');
        DB::table('stores')->where('id', 2)->update(['store_business_model' => 'none']);
        $this->in('v2@x.test', 'nope')->assertJsonPath('why', 'sign_wrong');
        $this->in('v2@x.test')->assertOk()->assertJsonPath('url', route('vendor.sign-in.plan'));
        $this->assertFalse(auth('vendor')->check());
    }

    public function test_staying_signed_in_lasts_until_the_password_changes(): void
    {
        $answer = $this->in('v1@x.test', self::GOOD, ['stay' => 1])->assertOk();
        $name = Auth::guard('vendor')->getRecallerName();
        $kept = $answer->getCookie($name)->getValue();
        $this->assertStringNotContainsString(self::GOOD, $kept);

        $this->fresh();
        $this->withCookie($name, $kept)->get('/vendor-panel/lang/ar')->assertRedirect();
        $this->assertTrue(auth('vendor')->check());

        $this->fresh();
        DB::table('vendors')->where('id', 1)->update(['password' => bcrypt('Other-pass-2'), 'login_remember_token' => 'new']);
        $this->withCookie($name, $kept)->get('/vendor-panel/lang/ar')->assertRedirect(route('login', ['vendor']));
        $this->assertFalse(auth('vendor')->check());
    }

    public function test_an_ended_session_comes_back_to_the_same_page_in_the_same_language(): void
    {
        // Somebody who never signed in here is not shown the address.
        $this->get('/vendor-panel/find')->assertRedirect(route('home'));

        $this->withCookie('store_language', 'ar')->get('/vendor-panel/find?q=1')->assertRedirect(route('login', ['vendor']));
        $this->assertSame(trans('panel.sign_ended', [], 'ar'), session('panel_said'));
        $this->get('/login/vendor')->assertSee('dir="rtl"', false)->assertSee(trans('panel.sign_title', [], 'ar'));
        $this->in('v1@x.test')->assertJsonPath('url', url('/vendor-panel/find?q=1'));

        $this->fresh();
        session(['url.intended' => 'https://elsewhere.test/vendor-panel/']);
        $this->in('v1@x.test')->assertJsonPath('url', route('vendor.dashboard'));
        $this->fresh();
        $this->get('/login/vendor?lang=ar')->assertSee('dir="rtl"', false)->assertCookie('store_language', 'ar');
        $this->get('/login/vendor?lang=xx')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_a_code_to_the_phone(): void
    {
        $code = fn ($phone, $code) => $this->postJson('/vendor-panel/sign-in/code', ['phone' => $phone, 'code' => $code]);
        $this->postJson('/vendor-panel/sign-in/send-code', ['phone' => '01099999999'])->assertStatus(422)->assertJsonPath('why', 'sign_no_phone');
        $phone = \App\Services\StoreTeamService::phone('01055500005');
        DB::table('phone_verifications')->insert(['phone' => $phone, 'token' => '123456', 'otp_hit_count' => 0, 'is_temp_blocked' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $code('01055500005', '654321')->assertStatus(422)->assertJsonPath('why', 'sign_code_wrong');
        $code('01000000001', '123456')->assertStatus(422); // somebody else's code
        $this->assertFalse(auth('vendor_employee')->check());
        $code('01055500005', '123456')->assertOk();
        $this->assertTrue(auth('vendor_employee')->check());
        $this->assertSame(0, DB::table('phone_verifications')->where('phone', $phone)->count());

        $this->fresh();
        DB::table('phone_verifications')->insert(['phone' => $phone, 'token' => '222222', 'otp_hit_count' => 0, 'is_temp_blocked' => 0, 'created_at' => now()->subMinutes(11), 'updated_at' => now()]);
        $code('01055500005', '222222')->assertStatus(422)->assertJsonPath('why', 'sign_code_old');
    }

    public function test_a_code_can_be_tried_ten_times_from_all_computers_together(): void
    {
        foreach (range(1, 10) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])->postJson('/vendor-panel/sign-in/code', ['phone' => '01055500005', 'code' => '00000' . $i % 10])->assertStatus(422);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->postJson('/vendor-panel/sign-in/code', ['phone' => '01055500005', 'code' => '123456'])->assertStatus(429);
    }

    public function test_a_forgotten_password(): void
    {
        $forgot = fn ($email) => $this->postJson('/vendor-panel/sign-in/forgot', ['email' => $email]);
        $forgot('nobody@x.test')->assertOk();
        $forgot('mona')->assertStatus(422);
        Mail::assertNothingSent();
        $forgot('mona@x.test')->assertOk();
        Mail::assertSent(PasswordResetRequestMail::class, 1);
        $token = DB::table('password_resets')->value('token');
        $this->assertSame(60, strlen($token));

        DB::table('vendor_employees')->update(['auth_token' => 'app', 'login_remember_token' => 'old']);
        $this->get("/password-reset?token=$token")->assertOk()->assertSee('mona@x.test')->assertSee('new-password', false);
        $save = fn ($token, $password) => $this->postJson('/vendor-panel/sign-in/new-password', ['token' => $token, 'password' => $password]);
        $save($token, 'short')->assertStatus(422)->assertJsonPath('why', 'password_wrong');
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('')]);
        $save($token, 'Brand-new-pass-7')->assertOk()->assertJsonPath('url', route('vendor.dashboard'));
        $mona = VendorEmployee::find(5);
        $this->assertTrue(password_verify('Brand-new-pass-7', $mona->password));
        $this->assertNull($mona->auth_token);
        $this->assertNotSame('old', $mona->login_remember_token);
        $this->assertTrue(password_verify(self::GOOD, Vendor::find(1)->password));
        $this->withCookie('store_language', 'en')->get("/password-reset?token=$token")->assertRedirect(route('login', ['vendor']));
        $save($token, 'Brand-new-pass-8')->assertStatus(422)->assertJsonPath('why', 'sign_link_old');
    }

    public function test_old_and_foreign_links_change_nothing(): void
    {
        $old = $this->link('vendor', 'v1@x.test', now()->subMinutes(61));
        $this->get("/password-reset?token=$old")->assertRedirect(route('login', ['vendor']));
        $this->postJson('/vendor-panel/sign-in/new-password', ['token' => $old, 'password' => 'Brand-new-pass-7'])->assertStatus(422);
        // A customer's code for the same email is no key to the store.
        $customer = $this->link('user', 'v1@x.test');
        $this->get("/password-reset?token=$customer")->assertRedirect(route('home'));
        $this->postJson('/vendor-panel/sign-in/new-password', ['token' => $customer, 'password' => 'Brand-new-pass-7'])->assertStatus(422);
        $this->assertTrue(password_verify(self::GOOD, Vendor::find(1)->password));
    }

    public function test_the_admin_sign_in_is_as_before(): void
    {
        DB::table('admins')->insert(['id' => 1, 'f_name' => 'A', 'email' => 'a@x.test', 'password' => bcrypt(self::GOOD), 'role_id' => 1]);
        $this->get('/login/admin')->assertOk()->assertSee(route('login_post'), false)->assertDontSee('sign-in.js', false);
        $this->get('/login/other')->assertNotFound();
        $submit = fn ($role, $password) => $this->post('/login_submit', ['role' => $role, 'email' => $role === 'admin' ? 'a@x.test' : 'v1@x.test', 'password' => $password]);
        $submit('vendor', self::GOOD)->assertRedirect(route('login', ['vendor']));
        $this->assertFalse(auth('vendor')->check());
        $submit('admin', 'nope-nope')->assertRedirect();
        $this->assertFalse(auth('admin')->check());
        $submit('admin', self::GOOD)->assertRedirect(route('admin.panel.index'));
        $this->assertTrue(auth('admin')->check());
    }
}
