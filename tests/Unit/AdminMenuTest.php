<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\PanelController;
use App\Models\Admin;
use App\Services\AdminPanel\Frame;
use App\Support\AdminAccess;
use App\Support\AdminMenu;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** The admin's one menu and its search (AD-1). */
class AdminMenuTest extends VendorApiTestCase
{
    /** Pages that are not in the menu on purpose: parcel, pharmacy, e-commerce, rental and the builder's website pages (Ahmed, AD-1). */
    private const HIDDEN = '#parcel|rental|landing|react|addon-activation|system-addon|/test|theme|external|app-download|site_direction|seed#';

    /** Addresses that answer a page or change one thing, and are no pages themselves. */
    private const NO_PAGE = ['admin.get_all_stores', 'admin.get-store-data', 'admin.system_currency', 'admin.lang', 'admin.maintenance-mode', 'admin.ramadan-mode'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([
            'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in',
            'admin_roles' => 'name modules status',
            'users' => 'f_name l_name phone email image status',
            'orders' => 'user_id store_id zone_id module_id order_status order_type delivery_address is_guest',
            'module_zone' => 'module_id zone_id',
        ] as $name => $columns) {
            if (!Schema::hasTable($name)) {
                Schema::create($name, function ($t) use ($columns) {
                    $t->id();
                    foreach (explode(' ', $columns) as $column) {
                        $t->string($column)->nullable();
                    }
                    $t->timestamps();
                });
            }
        }
        DB::table('admin_roles')->insert([
            ['id' => 1, 'name' => 'Main', 'modules' => null, 'status' => 1],
            ['id' => 2, 'name' => 'Banners', 'modules' => '["banner"]', 'status' => 1],
            ['id' => 3, 'name' => 'Orders', 'modules' => '["order","store"]', 'status' => 1],
        ]);
        foreach ([1 => null, 2 => null, 3 => null, 4 => 7] as $id => $zone) {
            DB::table('admins')->insert(['id' => $id, 'f_name' => "A$id", 'email' => "a$id@x.test", 'role_id' => $id === 4 ? 3 : $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        DB::table('modules')->delete();
        DB::table('modules')->insert([
            ['id' => 11, 'module_name' => 'Food', 'module_type' => 'food', 'status' => 1],
            ['id' => 12, 'module_name' => 'Mart', 'module_type' => 'grocery', 'status' => 1],
            ['id' => 13, 'module_name' => 'Pharmacy', 'module_type' => 'pharmacy', 'status' => 1],
        ]);
        DB::table('zones')->insert([['id' => 6, 'name' => 'Six', 'status' => 1], ['id' => 7, 'name' => 'Seven', 'status' => 1]]);
        DB::table('module_zone')->insert(['module_id' => 12, 'zone_id' => 7]);
        DB::table('stores')->insert([
            ['id' => 501, 'name' => 'Falafel One', 'module_id' => 11, 'zone_id' => 6, 'vendor_id' => 1, 'status' => 1],
            ['id' => 502, 'name' => 'Falafel Two', 'module_id' => 12, 'zone_id' => 7, 'vendor_id' => 1, 'status' => 1],
        ]);
    }

    private function as(int $id): self
    {
        app('auth')->forgetGuards();
        request()->attributes->remove('wd-modules');

        return $this->actingAs(Admin::withoutGlobalScopes()->find($id), 'admin');
    }

    /** @return string[] entry.tab.page of all that this person is offered */
    private function offered(): array
    {
        $all = [];
        foreach (AdminMenu::entries() as $entry) {
            foreach ($entry['tabs'] as $tab) {
                foreach ($tab['pages'] as $page) {
                    $all[] = "{$entry['key']}.{$tab['key']}.{$page['key']}";
                }
            }
        }

        return $all;
    }

    public function test_the_main_admin_has_eight_entries_and_every_page_opens_somewhere(): void
    {
        $this->as(1);
        $this->assertSame(['home', 'orders', 'stores', 'products', 'people', 'grow', 'money', 'settings'], array_keys(AdminMenu::entries())); // also: every route exists
        $this->assertGreaterThan(120, count($this->offered()));
        $this->assertSame($this->offered(), array_unique($this->offered()));
    }

    public function test_every_text_is_there_in_both_languages(): void
    {
        $en = require resource_path('lang/en/admin.php');
        $ar = require resource_path('lang/ar/admin.php');
        $this->assertSame(array_keys($en), array_keys($ar));
        $this->assertSame([], array_values(array_diff(AdminMenu::names(), array_keys($en))));
        $this->assertSame([], array_filter($en, fn ($text) => trim($text) === '') + array_filter($ar, fn ($text) => trim($text) === ''));
        $pages = array_map(fn ($name) => "page_$name", array_keys(AdminMenu::WORDS));
        $this->assertSame([], array_values(array_diff($pages, AdminMenu::names())), 'Search words for a page that does not exist');
    }

    /** A new admin page has to be given its place, or its menu shows nothing as open. */
    public function test_every_admin_page_has_a_place_in_the_menu(): void
    {
        $lost = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (!in_array('admin', (array) $route->middleware(), true) || !in_array('GET', $route->methods(), true)
                || str_starts_with($name, 'admin.panel.') || str_starts_with($name, 'admin.frame.') || str_starts_with($name, 'admin.moved.') || in_array($name, self::NO_PAGE, true) || preg_match(self::HIDDEN, $route->uri())) {
                continue;
            }
            if (!AdminMenu::knows($name)) {
                $lost[] = "$name {$route->uri()}";
            }
        }
        $this->assertSame([], $lost);
    }

    public function test_a_role_is_offered_only_what_it_may_open(): void
    {
        $this->as(2);
        $this->assertSame(['home', 'grow'], array_keys(AdminMenu::entries()));
        $this->assertSame(['home.today.today'], array_values(array_filter($this->offered(), fn ($page) => str_starts_with($page, 'home.'))), 'No sales for a role without reports');
        $this->assertFalse(AdminAccess::can('admin.order.details'));

        $this->as(3);
        $offered = $this->offered();
        $this->assertContains('orders.live.map', $offered);
        $this->assertContains('stores.stores.stores_all', $offered);
        $this->assertSame([], array_values(preg_grep('/^(money|settings|people)\./', $offered)));
    }

    public function test_the_live_map_is_for_those_who_handle_orders(): void
    {
        $this->as(2);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(PanelController::class)->live();
    }

    public function test_only_waddys_kinds_of_store_and_those_of_the_persons_zone(): void
    {
        $this->as(1);
        $this->assertSame(['Food', 'Mart'], AdminMenu::modules()->pluck('module_name')->all());
        $this->as(4);
        $this->assertSame(['Mart'], AdminMenu::modules()->pluck('module_name')->all());
    }

    public function test_search_finds_only_what_the_person_may_open(): void
    {
        $names = fn () => array_values(preg_grep('/Falafel/', array_map(fn ($row) => preg_replace('/[\x{2068}\x{2069}]/u', '', $row['text']), Frame::find('falafel'))));
        $this->as(1);
        $this->assertSame(['Falafel Two', 'Falafel One'], $names());
        $this->as(4);
        $this->assertSame(['Falafel Two'], $names(), 'Another zone\'s store was found');
        $this->as(2);
        $this->assertSame([], Frame::find('falafel'));
        $this->assertSame([], Frame::find('100001'));
    }

    public function test_search_does_not_ask_for_one_letter_or_signs(): void
    {
        $this->as(1);
        DB::enableQueryLog();
        foreach (['', ' ', 'a', '+', '--'] as $typed) {
            $this->assertSame([], Frame::find($typed));
        }
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_the_counts_are_nothing_for_a_role_without_them(): void
    {
        $this->as(2);
        $this->assertSame(0, array_sum(Frame::counts()));
    }
}
