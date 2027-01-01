<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\PriorityList;
use App\Services\AdminPanel\SettingsBook;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The order of the lists in the customer app (AD-8 part 3). */
class AdminListOrderTest extends VendorApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'priority_lists' => 'name type value'] as $table => $names) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $names) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        Schema::hasTable('setting_changes') || (require database_path('migrations/2027_01_08_000001_create_setting_changes_table.php'))->up();
        foreach ([2 => ['settings'], 3 => ['order']] as $id => $modules) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => json_encode($modules), 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => 'x', 'role_id' => $id, 'is_logged_in' => 1]);
        }
        Cache::flush();
        $this->as(2);
    }

    private function as(int $id): void
    {
        auth('admin')->forgetUser();
        $this->actingAs(Admin::withoutGlobalScopes()->find($id), 'admin')->withHeaders(['Sec-Fetch-Site' => 'same-origin']);
    }

    private function save(array $with)
    {
        return $this->postJson('/admin/setup/lists', ['was' => json_encode(SettingsBook::values('lists'))] + $with);
    }

    private function usual(string $list): ?string
    {
        return DB::table('business_settings')->where('key', "{$list}_default_status")->value('value');
    }

    private function kept(string $list, string $type): ?string
    {
        return PriorityList::where(['name' => "{$list}_sort_by_$type", 'type' => $type])->value('value');
    }

    public function test_an_order_is_kept_the_way_the_app_reads_it_and_can_go_back(): void
    {
        $this->assertSame(['usual', 'none'], [SettingsBook::one('popular_store_sort_by_general'), SettingsBook::one('popular_store_sort_by_rating')]);
        $this->save(['popular_store_sort_by_general' => 'rating', 'popular_store_sort_by_rating' => 'four_plus', 'popular_store_sort_by_temp_closed' => 'remove', 'popular_store_sort_by_unavailable' => 'none'])->assertOk();
        $this->assertSame(['0', 'rating', 'four_plus', 'remove'], [$this->usual('popular_store'), $this->kept('popular_store', 'general'), $this->kept('popular_store', 'rating'), $this->kept('popular_store', 'temp_closed')]);
        $this->assertSame('rating', SettingsBook::one('popular_store_sort_by_general'));
        $this->assertNull($this->usual('latest_stores')); // the others stay as they were
        $this->get('/admin/setup/lists')->assertOk()->assertSee('4 stars or more')->assertSee('Admin2');
        $this->save(['popular_store_sort_by_general' => 'usual'])->assertOk();
        $this->assertSame(['1', 'usual'], [$this->usual('popular_store'), SettingsBook::one('popular_store_sort_by_general')]);
    }

    public function test_search_has_no_order_only_what_happens_to_closed_and_sold_out(): void
    {
        $this->assertArrayNotHasKey('product_search_sort_by_general', SettingsBook::all('lists'));
        PriorityList::create(['name' => 'product_search_sort_by_temp_closed', 'type' => 'temp_closed', 'value' => 'remove']); // left from before, not used
        $this->assertSame('none', SettingsBook::one('product_search_sort_by_temp_closed'));
        $this->save(['product_search_sort_by_unavailable' => 'last'])->assertOk();
        $this->assertSame(['0', 'last', null], [$this->usual('product_search'), $this->kept('product_search', 'unavailable'), $this->kept('product_search', 'temp_closed')]);
        $this->save(['product_search_sort_by_unavailable' => 'none'])->assertOk();
        $this->assertSame('1', $this->usual('product_search'));
    }

    public function test_only_orders_the_app_obeys_are_taken_and_every_one_has_a_name(): void
    {
        $this->save(['item_campaign_sort_by_general' => 'rating'])->assertStatus(422);
        $this->assertNull($this->usual('item_campaign'));
        $this->assertArrayNotHasKey('latest_items_sort_by_general', SettingsBook::all('lists')); // the app always shows the newest
        foreach (SettingsBook::all('lists') as $key => $about) {
            foreach (['en', 'ar'] as $language) {
                foreach (["admin.st_$key", ...array_map(fn ($one) => $about['names'] . $one, $about['of'])] as $word) {
                    $this->assertTrue(trans()->has($word, $language, false), "$language $word");
                }
            }
        }
    }

    public function test_who_may_and_where_the_old_page_leads(): void
    {
        $this->get('/admin/business-settings/business-setup/priority')->assertRedirect('/admin/setup/lists');
        $this->assertContains('popular_store_sort_by_general', array_column(SettingsBook::find('الأشهر', 20), 'key'));
        $this->as(3);
        $this->getJson('/admin/setup/lists')->assertStatus(403);
    }
}
