<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Models\Admin;
use App\Services\Payouts;
use App\Support\AdminAccess;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Who may open what in the admin, and money that is booked once (AD-0). */
class AdminAccessTest extends VendorApiTestCase
{
    private const OWN = ['Sec-Fetch-Site' => 'same-origin', 'Sec-Fetch-Dest' => 'document'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([
            'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in',
            'admin_roles' => 'name modules status',
            'store_wallets' => 'vendor_id', 'delivery_man_wallets' => 'delivery_man_id',
            'withdraw_requests' => 'vendor_id approved transaction_note withdrawal_method_id withdrawal_method_fields type delivery_man_id',
            'provide_d_m_earnings' => 'delivery_man_id method ref',
            'disbursements' => 'title status created_for',
            'disbursement_details' => 'disbursement_id store_id delivery_man_id payment_method status',
        ] as $name => $columns) {
            Schema::create($name, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                foreach (['amount', 'disbursement_amount', 'total_amount', 'total_earning', 'total_withdrawn', 'pending_withdraw', 'collected_cash'] as $column) {
                    $t->float($column)->default(0);
                }
                $t->timestamps();
            });
        }
        Schema::table('disbursement_withdrawal_methods', fn ($t) => $t->string('method_fields')->nullable());
        Schema::table('delivery_men', fn ($t) => $t->string('application_status')->nullable());
        DB::table('data_settings')->insert([['key' => 'admin_login_url', 'value' => 'admin', 'type' => 'login_admin'], ['key' => 'admin_employee_login_url', 'value' => 'admin-employee', 'type' => 'login_admin_employee']]);
        DB::table('admin_roles')->insert([
            ['id' => 1, 'name' => 'Main', 'modules' => null, 'status' => 1],
            ['id' => 2, 'name' => 'Banners', 'modules' => '["banner"]', 'status' => 1],
            ['id' => 3, 'name' => 'People', 'modules' => '["banner","employee"]', 'status' => 1],
            ['id' => 4, 'name' => 'Money', 'modules' => '["withdraw_list","report"]', 'status' => 1],
        ]);
        foreach ([1, 2, 3, 4] as $id) {
            DB::table('admins')->insert(['id' => $id, 'f_name' => "A$id", 'email' => "a$id@x.test", 'phone' => "0100000000$id", 'password' => "hash$id", 'role_id' => $id, 'is_logged_in' => 1]);
        }
        DB::table('store_wallets')->insert(['vendor_id' => 1, 'total_earning' => 1000, 'total_withdrawn' => 100, 'pending_withdraw' => 300]);
        DB::table('delivery_man_wallets')->insert(['delivery_man_id' => 1, 'total_earning' => 500, 'pending_withdraw' => 200]);
    }

    private function as(int $id): self
    {
        app('auth')->forgetGuards();
        app('toastr')->clear();

        return $this->actingAs(Admin::withoutGlobalScopes()->find($id), 'admin');
    }

    /** @return \Illuminate\Routing\Route[] */
    private function adminRoutes(): array
    {
        return array_filter(iterator_to_array(Route::getRoutes()), fn ($r) => in_array('admin', (array) $r->middleware(), true));
    }

    private function wallet(): array
    {
        $w = DB::table('store_wallets')->where('vendor_id', 1)->first();

        return [(float) $w->total_withdrawn, (float) $w->pending_withdraw];
    }

    public function test_every_admin_address_has_a_decision(): void
    {
        $open = [];
        foreach ($this->adminRoutes() as $route) {
            if (AdminAccess::isUndecided($route)) {
                $open[] = $route->getName() . ' ' . $route->uri();
            }
        }
        $this->assertSame([], $open, 'Give these a module: permission or a line in AdminAccess::RULES');
        $this->assertGreaterThan(700, count($this->adminRoutes()));
    }

    /** Really asks for each address: somebody with one unrelated permission is turned away before anything runs. */
    public function test_an_employee_is_refused_everywhere_else(): void
    {
        $this->withoutMiddleware(SubstituteBindings::class);
        // Their constructors speak MySQL, and the router builds them before asking who is there.
        $this->app->bind(DashboardController::class, fn () => new class extends DashboardController { public function __construct() {} });
        $this->app->bind(CustomerController::class, fn () => new class extends CustomerController { public function __construct() {} });
        $this->as(2);
        $asked = 0;
        $passed = [];
        foreach ($this->adminRoutes() as $route) {
            $own = array_filter((array) $route->middleware(), fn ($m) => is_string($m) && str_starts_with($m, 'module:'));
            if ($own || AdminAccess::needs($route) === null) {
                continue;
            }
            $asked++;
            $uri = trim(preg_replace('/\{[^}]+\}/', '1', $route->uri()));
            $response = $this->withHeaders(self::OWN)->json($route->methods()[0], '/' . $uri);
            if ($response->getStatusCode() !== 403) {
                $passed[] = $route->getName() . ' ' . $response->getStatusCode();
            }
        }
        $this->assertSame([], $passed);
        $this->assertGreaterThan(130, $asked);
    }

    public function test_the_main_admin_may_open_all_of_them(): void
    {
        $this->as(1);
        foreach ($this->adminRoutes() as $route) {
            $this->assertTrue(AdminAccess::allows($route), (string) $route->getName());
        }
    }

    public function test_links_follow_the_permissions(): void
    {
        $this->as(4);
        $this->assertTrue(AdminAccess::can('admin.transactions.store.withdraw_list'));
        $this->assertTrue(AdminAccess::can('admin.transactions.report.day-wise-report'));
        $this->assertFalse(AdminAccess::can('admin.banner.add-new'));
        $this->assertFalse(AdminAccess::can('admin.places.index'));
        $this->as(2);
        $this->assertTrue(AdminAccess::can('admin.banner.add-new'));
        $this->assertNull(AdminAccess::first(['admin.transactions.store.withdraw_list', 'admin.places.index']));
    }

    public function test_a_change_needs_a_click_on_our_own_page(): void
    {
        DB::table('business_settings')->insert(['key' => 'maintenance_mode', 'value' => '0']);
        $mode = fn () => DB::table('business_settings')->where('key', 'maintenance_mode')->value('value');
        $url = '/admin/maintenance-mode';
        foreach ([
            'a link in a mail' => ['Sec-Fetch-Site' => 'none', 'Sec-Fetch-Dest' => 'document'],
            'another site' => ['Sec-Fetch-Site' => 'cross-site', 'Sec-Fetch-Dest' => 'document'],
            'a picture address' => ['Sec-Fetch-Site' => 'same-origin', 'Sec-Fetch-Dest' => 'image'],
            'loading ahead' => self::OWN + ['Sec-Purpose' => 'prefetch'],
            'an old browser from elsewhere' => ['referer' => 'https://elsewhere.test/x'],
            'an old browser without a page' => [],
        ] as $what => $headers) {
            $this->flushHeaders();
            $this->as(1)->withHeaders($headers)->get($url)->assertRedirect();
            $this->assertSame('0', $mode(), $what);
        }
        $this->flushHeaders();
        $this->as(1)->withHeaders(self::OWN)->get($url);
        $this->assertSame('1', $mode());
        $this->flushHeaders();
        $this->as(1)->withHeaders(['referer' => url('/admin/business-settings/business-setup')])->get($url);
        $this->assertSame('0', $mode());
    }

    public function test_a_withdrawal_is_decided_once(): void
    {
        DB::table('withdraw_requests')->insert(['id' => 9, 'vendor_id' => 1, 'amount' => 300, 'approved' => 0, 'type' => 'manual']);
        $this->as(4);
        $this->assertSame(Payouts::DONE, Payouts::decide(9, 1, 'ok'));
        $this->assertSame([400.0, 0.0], $this->wallet());
        $this->assertSame(Payouts::DECIDED, Payouts::decide(9, 1, 'again'));
        $this->assertSame(Payouts::DECIDED, Payouts::decide(9, 2, 'no'));
        $this->post('/admin/transactions/store/withdraw-status/9', ['approved' => 1, 'note' => 'x'])->assertRedirect(route('admin.transactions.store.withdraw_list'));
        $this->assertSame([400.0, 0.0], $this->wallet());
        $this->assertSame('ok', DB::table('withdraw_requests')->where('id', 9)->value('transaction_note'));
        $this->assertSame(Payouts::MISSING, Payouts::decide(77, 1, null));
    }

    public function test_a_short_wallet_can_refuse_but_not_pay(): void
    {
        DB::table('withdraw_requests')->insert(['id' => 9, 'vendor_id' => 1, 'amount' => 300, 'approved' => 0]);
        DB::table('store_wallets')->update(['total_earning' => 200]);
        $this->assertSame(Payouts::SHORT, Payouts::decide(9, 1, null));
        $this->assertSame([100.0, 300.0], $this->wallet());
        $this->assertSame(Payouts::DONE, Payouts::decide(9, 2, null));
        $this->assertSame([100.0, 0.0], $this->wallet());
    }

    public function test_an_automatic_payout_moves_the_money_once(): void
    {
        DB::table('disbursements')->insert(['id' => 1001, 'title' => 'D', 'status' => 'pending']);
        DB::table('disbursement_details')->insert([
            ['id' => 5, 'disbursement_id' => 1001, 'store_id' => 1, 'delivery_man_id' => null, 'disbursement_amount' => 300, 'payment_method' => 1, 'status' => 'pending'],
            ['id' => 6, 'disbursement_id' => 1002, 'store_id' => null, 'delivery_man_id' => 1, 'disbursement_amount' => 200, 'payment_method' => 1, 'status' => 'pending'],
        ]);
        $records = fn () => DB::table('withdraw_requests')->where('type', 'disbursement')->count();
        $steps = [
            ['completed', Payouts::DONE, [400.0, 0.0], 1], ['completed', Payouts::DONE, [400.0, 0.0], 1],
            ['canceled', Payouts::DECIDED, [400.0, 0.0], 1],
            ['pending', Payouts::DONE, [100.0, 300.0], 0], ['pending', Payouts::DONE, [100.0, 300.0], 0],
            ['canceled', Payouts::DONE, [100.0, 0.0], 0], ['canceled', Payouts::DONE, [100.0, 0.0], 0],
            ['pending', Payouts::DONE, [100.0, 300.0], 0], ['canceled', Payouts::DONE, [100.0, 0.0], 0],
            ['completed', Payouts::DONE, [400.0, 0.0], 1], ['nonsense', Payouts::MISSING, [400.0, 0.0], 1],
        ];
        foreach ($steps as $i => [$to, $result, $wallet, $count]) {
            $this->assertSame($result, Payouts::mark([5], $to)[0], "step $i");
            $this->assertSame($wallet, $this->wallet(), "step $i");
            $this->assertSame($count, $records(), "step $i");
        }

        foreach (['completed', 'completed'] as $to) {
            Payouts::mark([6], $to);
            $rider = DB::table('delivery_man_wallets')->first();
            $this->assertEquals([200, 0, 1], [$rider->total_withdrawn, $rider->pending_withdraw, DB::table('provide_d_m_earnings')->count()]);
        }
    }

    public function test_a_payout_list_is_booked_whole_or_not_at_all(): void
    {
        DB::table('store_wallets')->insert(['vendor_id' => 2, 'total_earning' => 50, 'total_withdrawn' => 0, 'pending_withdraw' => 80]);
        DB::table('disbursement_details')->insert([
            ['id' => 5, 'disbursement_id' => 1001, 'store_id' => 1, 'disbursement_amount' => 300, 'status' => 'pending'],
            ['id' => 6, 'disbursement_id' => 1001, 'store_id' => 2, 'disbursement_amount' => 80, 'status' => 'pending'],
        ]);
        $this->assertSame([Payouts::SHORT, 'S2'], Payouts::mark([5, 6], 'completed'));
        $this->assertSame([100.0, 300.0], $this->wallet());
        $this->assertSame(2, DB::table('disbursement_details')->where('status', 'pending')->count());
    }

    public function test_a_rider_is_not_given_more_than_the_balance(): void
    {
        $this->assertTrue(Payouts::giveRider(1, 400, 'cash', 'a'));
        $this->assertFalse(Payouts::giveRider(1, 400, 'cash', 'a'));
        $this->assertSame(1, DB::table('provide_d_m_earnings')->count());
    }

    public function test_nobody_gives_out_or_takes_over_more_rights_than_they_have(): void
    {
        $this->as(3);
        $this->assertTrue(AdminAccess::mayGiveRole(2));
        $this->assertFalse(AdminAccess::mayGiveRole(4));
        $this->assertFalse(AdminAccess::mayGiveRole(1));

        $person = fn (int $role) => ['f_name' => 'New', 'email' => 'new@x.test', 'phone' => '01055555555', 'role_id' => $role];
        $this->post('/admin/users/employee/update/1', $person(2))->assertNotFound();
        $this->assertSame(['hash1', '1'], [DB::table('admins')->find(1)->password, DB::table('admins')->find(1)->role_id]);
        foreach ([[4, 2], [2, 4], [3, 4]] as [$who, $role]) {
            $this->post("/admin/users/employee/update/$who", $person($role));
            $this->assertSame((string) $who, DB::table('admins')->find($who)->role_id);
            $this->assertSame("A$who", DB::table('admins')->find($who)->f_name);
        }
        $this->delete('/admin/users/employee/delete/4');
        $this->assertNotNull(DB::table('admins')->find(4));
        $this->as(1);
        $this->assertTrue(AdminAccess::mayGiveRole(4));
    }

    public function test_order_staff_get_order_pictures_only(): void
    {
        DB::table('admin_roles')->insert(['id' => 5, 'name' => 'Orders', 'modules' => '["order"]', 'status' => 1]);
        DB::table('admins')->where('id', 2)->update(['role_id' => 5]);
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Storage::disk('local')->put('public/order/p.png', 'x');
        \Illuminate\Support\Facades\Storage::disk('local')->put('store-documents/id.png', 'x');
        $this->as(2);
        $this->get('/admin/file-manager/download/' . base64_encode('public/order/p.png'))->assertOk();
        foreach (['store-documents/id.png', 'public/order/../../store-documents/id.png'] as $file) {
            $this->get('/admin/file-manager/download/' . base64_encode($file))->assertForbidden();
        }
    }
}
