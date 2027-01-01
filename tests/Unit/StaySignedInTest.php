<?php

namespace Tests\Unit;

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Nobody has to sign in again because time passed, or because of the other dashboard. */
class StaySignedInTest extends VendorApiTestCase
{
    private const GOOD = 'Right-pass-1';

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('')]);
        foreach (['admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status'] as $name => $columns) {
            Schema::create($name, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        foreach (['password', 'remember_token', 'login_remember_token'] as $column) {
            Schema::table('vendors', fn ($t) => $t->string($column)->nullable());
        }
        DB::table('data_settings')->insert([
            ['key' => 'store_login_url', 'value' => 'vendor', 'type' => 'login_store'], ['key' => 'store_employee_login_url', 'value' => 'vendor-employee', 'type' => 'login_store_employee'],
            ['key' => 'admin_login_url', 'value' => 'secret-door', 'type' => 'login_admin'], ['key' => 'admin_employee_login_url', 'value' => 'team-door', 'type' => 'login_admin_employee'],
        ]);
        DB::table('business_settings')->insert(['key' => 'system_language', 'value' => json_encode([['id' => 1, 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => true], ['id' => 2, 'code' => 'ar', 'direction' => 'rtl', 'status' => 1, 'default' => false]])]);
        DB::table('admin_roles')->insert(['id' => 1, 'name' => 'Main', 'status' => 1]);
        DB::table('admins')->insert(['id' => 1, 'f_name' => 'A', 'email' => 'a1@x.test', 'phone' => '01000000001', 'password' => bcrypt(self::GOOD), 'role_id' => 1, 'is_logged_in' => 0]);
        DB::table('vendors')->update(['password' => bcrypt(self::GOOD)]);
    }

    private function admin(array $more = ['remember' => 'on'])
    {
        return $this->post('/login_submit', ['role' => 'admin', 'email' => 'a1@x.test', 'password' => self::GOOD] + $more);
    }

    private function store()
    {
        return $this->postJson('/vendor-panel/sign-in', ['who' => 'v1@x.test', 'password' => self::GOOD, 'stay' => 1])->assertOk();
    }

    /** Hours later, in the same browser: only these cookies are left. */
    private function later(array $cookies = []): self
    {
        Auth::forgetGuards();
        session()->flush();
        $this->defaultCookies = [];

        return $this->withCookies($cookies);
    }

    /** @return array<string, string> */
    private function kept($answer, string $guard = 'admin'): array
    {
        $name = Auth::guard($guard)->getRecallerName();

        return [$name => $answer->getCookie($name)->getValue()];
    }

    /** What the gate of the admin does with this browser. A small page is enough. */
    private function opens(string $guard = 'admin')
    {
        Auth::forgetGuards();

        return $this->get($guard === 'admin' ? '/_gate/admin' : '/_gate/store');
    }

    private function defineGates(): void
    {
        \Illuminate\Support\Facades\Route::middleware(['web', 'admin'])->get('/_gate/admin', fn () => 'in')->name('admin.dashboard.gate');
        \Illuminate\Support\Facades\Route::middleware(['web', 'vendor'])->get('/_gate/store', fn () => 'in');
    }

    private function signedIn(string $guard): bool
    {
        $this->opens($guard);

        return Auth::guard($guard)->check();
    }

    public function test_the_admin_comes_back_without_signing_in(): void
    {
        $this->defineGates();
        $answer = $this->admin()->assertRedirect();
        $kept = $this->kept($answer);
        foreach (['e_token', 'p_token'] as $name) {
            $this->assertTrue($answer->getCookie($name, false) === null || $answer->getCookie($name, false)->getExpiresTime() < time(), $name);
        }
        $this->later($kept);
        $this->assertTrue($this->signedIn('admin'));
        $this->assertTrue($this->signedIn('admin')); // and the page after that

        // First seen by the sign-in page, then by the dashboard.
        $this->later($kept)->get('/login/secret-door')->assertRedirect(route('admin.panel.index'));
        $this->assertTrue($this->signedIn('admin'));
    }

    public function test_a_store_comes_back_by_way_of_the_sign_in_page(): void
    {
        $this->defineGates();
        $kept = $this->kept($this->store(), 'vendor');
        $this->later($kept)->get('/login/vendor')->assertRedirect(route('vendor.dashboard'));
        $this->assertTrue($this->signedIn('vendor'));
        $this->assertTrue($this->signedIn('vendor'));
    }

    public function test_without_remember_me_the_browser_keeps_nothing(): void
    {
        $name = Auth::guard('admin')->getRecallerName();
        $this->assertNull($this->admin([])->getCookie($name, false));
        $this->later()->get('/admin/team')->assertRedirect(route('home')); // the address stays a secret
    }

    public function test_a_new_password_or_being_signed_out_by_the_boss_ends_it(): void
    {
        $this->defineGates();
        $kept = $this->kept($this->admin());
        DB::table('admins')->update(['password' => bcrypt('Other-pass-2'), 'login_remember_token' => 'new']);
        $this->later($kept);
        $this->assertFalse($this->signedIn('admin'));

        DB::table('admins')->update(['password' => bcrypt(self::GOOD)]);
        $this->later();
        $kept = $this->kept($this->admin());
        \App\Services\AdminPanel\TeamDesk::signOut(\App\Models\Admin::withoutGlobalScopes()->find(1));
        $this->later($kept);
        $this->assertFalse($this->signedIn('admin'));
    }

    public function test_changing_the_own_password_keeps_this_device_only(): void
    {
        $this->defineGates();
        $phone = $this->kept($this->admin());
        Auth::forgetGuards();
        $answer = $this->withCredentials()->withCookies($phone)->withHeaders(['Sec-Fetch-Site' => 'same-origin'])
            ->postJson(route('admin.settings-password'), ['current' => self::GOOD, 'password' => 'Brand-New-pass-7!', 'confirm_password' => 'Brand-New-pass-7!'])->assertOk();
        $this->assertTrue($this->signedIn('admin'));
        $this->later($this->kept($answer));
        $this->assertTrue($this->signedIn('admin'));
        $this->later($phone);
        $this->assertFalse($this->signedIn('admin'));
    }

    public function test_signing_out_here_leaves_the_other_devices_signed_in(): void
    {
        $this->defineGates();
        $phone = $this->kept($this->admin());
        $this->later();
        $this->admin();
        $this->get('/logout?from=admin')->assertRedirect(route('login', ['secret-door']));
        $this->later($phone);
        $this->assertTrue($this->signedIn('admin'));
    }

    public function test_both_dashboards_in_one_browser(): void
    {
        $this->defineGates();
        $this->admin();
        $this->store();
        $this->assertTrue($this->signedIn('admin'));
        $this->assertTrue($this->signedIn('vendor'));
        $this->get('/login/vendor')->assertRedirect(route('vendor.dashboard'));

        $this->get('/logout?from=admin');
        $this->assertFalse($this->signedIn('admin'));
        $this->assertTrue($this->signedIn('vendor'));
        $this->admin();
        $this->get('/logout?from=store')->assertRedirect(route('login', ['vendor']));
        $this->assertFalse($this->signedIn('vendor'));
        $this->assertTrue($this->signedIn('admin'));
    }

    public function test_an_ended_sign_in_leads_back_to_the_same_page(): void
    {
        $door = ['admin_door' => 'admin_login_url'];
        $this->later($door)->get('/admin/team?q=sara')->assertRedirect(route('login', ['secret-door']));
        $this->admin()->assertRedirect(url('/admin/team?q=sara'));

        $this->later($door)->getJson('/admin/team')->assertStatus(401);
        $this->assertNull(session('url.intended'));
        $this->later($door);
        session(['url.intended' => 'https://elsewhere.test/admin/']);
        $this->admin()->assertRedirect(route('admin.panel.index'));
    }

    public function test_people_signed_in_before_this_was_built_stay_signed_in(): void
    {
        $this->defineGates();
        $this->admin();
        $token = DB::table('admins')->value('login_remember_token');
        session()->forget('signed_in_admin');
        session(['login_remember_token' => $token]);
        $this->assertTrue($this->signedIn('admin'));
    }

    public function test_a_page_left_open_can_still_save_and_other_sites_cannot(): void
    {
        $match = function (array $headers) {
            $request = Request::create('/admin/x', 'POST', ['_token' => 'old'], [], [], $headers);
            $request->setLaravelSession(app('session.store'));

            return (new \ReflectionMethod(VerifyCsrfToken::class, 'tokensMatch'))->invoke(app(VerifyCsrfToken::class), $request);
        };
        $this->assertTrue($match(['HTTP_SEC_FETCH_SITE' => 'same-origin']));
        foreach (['cross-site', 'same-site', 'none', ''] as $site) {
            $this->assertFalse($match(['HTTP_SEC_FETCH_SITE' => $site]), $site);
        }
        $this->assertFalse($match([]));
    }

    public function test_the_admins_language_comes_back(): void
    {
        $this->later(['admin_language' => 'ar rtl'])->get('/admin/team');
        $this->assertSame(['ar', 'rtl'], [session('local'), session('site_direction')]);
        $this->later(['admin_language' => '../x rtl'])->get('/admin/team');
        $this->assertNull(session('local'));
    }
}
