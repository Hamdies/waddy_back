<?php

namespace Tests\Unit;

use App\Models\Vendor;
use App\Models\VendorEmployee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The dashboard's design (RD-0): its menu and the store status button. Store 1 is signed in. */
class VendorNewDesignTest extends VendorApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('stores', function ($t) {
            foreach (['active', 'busy_extra_minutes'] as $column) {
                $t->integer($column)->nullable();
            }
            foreach (['busy_until', 'paused_until', 'reviews_section', 'pos_system'] as $column) {
                $t->string($column)->nullable();
            }
        });
        foreach (['conversations' => 'sender_id receiver_id unread_message_count last_message_id', 'employee_roles' => 'name modules store_id status'] as $table => $columns) {
            Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        Schema::table('vendor_employees', function ($t) {
            foreach (['f_name', 'l_name', 'email', 'employee_role_id', 'is_logged_in'] as $column) {
                $t->string($column)->nullable();
            }
        });
        DB::table('stores')->update(['active' => 1, 'store_business_model' => 'commission', 'reviews_section' => 1]);
        DB::table('business_settings')->insert(['key' => 'system_language', 'value' => json_encode([
            ['id' => 1, 'direction' => 'ltr', 'code' => 'en', 'status' => 1, 'default' => true], ['id' => 2, 'direction' => 'rtl', 'code' => 'ar', 'status' => 1, 'default' => false],
        ])]);
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    private function asEmployee(array $modules): void
    {
        DB::table('employee_roles')->insert(['id' => 1, 'name' => 'R', 'modules' => json_encode($modules), 'store_id' => 1, 'status' => 1]);
        DB::table('vendor_employees')->insert(['id' => 1, 'vendor_id' => 1, 'store_id' => 1, 'f_name' => 'Sara', 'employee_role_id' => 1, 'is_logged_in' => 1, 'status' => 1]);
        auth('vendor')->logout();
        $this->actingAs(VendorEmployee::find(1), 'vendor_employee');
    }

    private function store(int $id = 1): object
    {
        return DB::table('stores')->find($id);
    }

    public function test_every_store_has_the_design_except_rental_providers(): void
    {
        $this->get('/vendor-panel/section/store')->assertOk()->assertSee('wd-nav', false)->assertDontSee('navbar-vertical', false);
        DB::table('modules')->update(['module_type' => 'rental']);
        $this->actingAs(Vendor::find(1), 'vendor')->get('/vendor-panel/section/store')->assertRedirect(route('vendor.dashboard'));
    }

    public function test_the_store_sign_in_pages_have_the_look_and_the_admin_ones_do_not(): void
    {
        $page = fn (string $view, array $data) => view($view, $data + ['site_direction' => 'ltr', 'locale' => 'en', 'email' => '', 'password' => '', 'errors' => new \Illuminate\Support\ViewErrorBag])->render();
        $look = 'assets/vendor/theme.css';
        $this->assertStringContainsString($look, $page('auth.login', ['role' => 'vendor']));
        $this->assertStringContainsString($look, $page('auth.login', ['role' => 'vendor_employee']));
        $this->assertStringNotContainsString($look, $page('auth.login', ['role' => 'admin_employee']));
        $this->assertStringContainsString($look, $page('auth.reset-password', ['token' => 'x']));
        $this->assertStringNotContainsString($look, $page('auth.reset-password', ['token' => 'x', 'admin' => new \App\Models\Admin]));
    }

    public function test_flash_sales_belong_to_grow_only(): void
    {
        $this->app['request']->setRouteResolver(fn () => (new \Illuminate\Routing\Route('GET', 'x', []))->name('vendor.item.flash_sale'));
        $active = array_keys(array_filter(\App\Support\VendorMenu::entries(\App\Models\Store::find(1)), fn ($entry) => $entry['active']));
        $this->assertSame(['grow'], $active);
    }

    public function test_an_employee_sees_only_the_pages_they_may_open(): void
    {
        $this->asEmployee(['order', 'coupon']);
        $this->get('/vendor-panel/section/grow')->assertRedirect(route('vendor.coupon.add-new'));
        \Illuminate\Support\Facades\DB::table('coupons')->delete();
        \Illuminate\Support\Facades\Schema::table('coupons', fn ($t) => array_map(fn ($column) => $t->string($column)->nullable(), ['expire_date', 'total_limit', 'total_uses']));
        $page = $this->get('/vendor-panel/coupon/add-new')->assertOk()->assertSee(route('vendor.coupon.add-new'), false)->assertSee(route('vendor.order.board'), false);
        foreach (['vendor.banner.list', 'vendor.item.list', 'vendor.wallet.index', 'vendor.business-settings.store-setup', 'vendor.message.list'] as $hidden) {
            $page->assertDontSee(route($hidden), false);
        }
        $page->assertDontSee('data-wd-status', false);
        $this->get('/vendor-panel/section/money')->assertRedirect(route('vendor.dashboard'));
        $this->get('/vendor-panel/section/elsewhere')->assertNotFound();
    }

    public function test_the_status_button_changes_only_this_store(): void
    {
        $set = fn (string $status) => $this->postJson('/vendor-panel/store-status', ['status' => $status])->assertOk()->json('status');

        $this->assertSame('extra20', $set('extra20'));
        $this->assertSame([1, 20], [(int) $this->store()->active, (int) $this->store()->busy_extra_minutes]);
        $this->assertSame('paused', $set('pause15'));
        $this->assertSame([0, null], [(int) $this->store()->active, $this->store()->busy_extra_minutes]);
        $this->assertEqualsWithDelta(now()->addMinutes(15)->timestamp, strtotime($this->store()->paused_until), 5);
        $this->assertSame('extra10', $set('extra10'), 'busy opens a paused store');
        $this->assertSame([1, null], [(int) $this->store()->active, $this->store()->paused_until]);
        $this->assertSame('closed', $set('closed'));
        $this->assertSame([0, null, null], [(int) $this->store()->active, $this->store()->paused_until, $this->store()->busy_extra_minutes]);
        $this->assertSame('open', $set('open'), 'a store closed by hand opens too');
        $this->assertSame(1, (int) $this->store()->active);

        $this->postJson('/vendor-panel/store-status', ['status' => 'pause600'])->assertStatus(422);
        $this->assertSame([1, null, null], [(int) $this->store(2)->active, $this->store(2)->paused_until, $this->store(2)->busy_extra_minutes]);
    }

    public function test_an_employee_without_the_permission_cannot_change_the_status(): void
    {
        $this->asEmployee(['order']);
        $this->postJson('/vendor-panel/store-status', ['status' => 'closed'])->assertRedirect();
        $this->assertSame(1, (int) $this->store()->active);
    }

    public function test_both_languages_have_every_text(): void
    {
        [$en, $ar] = [require lang_path('en/panel.php'), require lang_path('ar/panel.php')];
        $this->assertSame(array_keys($en), array_keys($ar));
        $places = fn (string $text) => preg_match_all('/:[a-z]+/', $text, $found) ? array_values(array_unique($found[0])) : []; // Arabic has more plural forms
        foreach ($en as $key => $text) {
            $this->assertSame($places($text), $places($ar[$key]), $key);
        }
    }

    public function test_every_icon_that_a_page_names_is_one_of_the_apps_icons(): void
    {
        $css = file_get_contents(public_path('assets/vendor/icons.css'));
        $names = [];
        foreach (['views/vendor-views', 'views/layouts/vendor', 'views/auth', 'views/errors'] as $folder) {
            foreach (\Illuminate\Support\Facades\File::allFiles(resource_path($folder)) as $file) {
                preg_match_all('/\btio-[a-z0-9-]+/', $file->getContents(), $found);
                $names = [...$names, ...$found[0]];
            }
        }
        $this->assertNotEmpty($names);
        foreach (array_diff(array_unique($names), ['tio-lg']) as $name) {
            $this->assertMatchesRegularExpression('/\.' . $name . '[,{]/', $css, "$name has no icon");
        }
        $this->assertStringNotContainsString('The-Icon-of', file_get_contents(public_path('assets/vendor/theme.css')));
    }

    public function test_both_languages_have_the_same_words(): void
    {
        $this->assertSame(array_keys(require resource_path('lang/en/panel.php')), array_keys(require resource_path('lang/ar/panel.php')));
    }
}
