<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Services\AdminPanel\CleanUp;
use App\Support\AdminMenu;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

/** Clean database (AD-8 part 3): old leftovers only, never a table by name. */
class AdminCleanUpTest extends VendorApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $columns = ['admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'delivery_histories' => 'delivery_man_id', 'orders' => 'order_status'];
        foreach (CleanUp::GROUPS as $tables) {
            foreach ($tables as $table => $column) {
                $columns[$table] = ($columns[$table] ?? '') . " $column";
            }
        }
        Schema::hasTable('oauth_access_tokens') || Schema::create('oauth_access_tokens', fn ($t) => [$t->string('id')->primary(), $t->integer('client_id'), $t->boolean('revoked'), $t->timestamps(), $t->dateTime('expires_at')->nullable()]);
        foreach ($columns as $table => $names) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (array_filter(explode(' ', $names)) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        Schema::hasTable('setting_changes') || (require database_path('migrations/2027_01_08_000001_create_setting_changes_table.php'))->up();
        foreach ([1 => null, 2 => ['settings'], 3 => ['order']] as $id => $modules) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => Hash::make('right-one'), 'role_id' => $id, 'is_logged_in' => 1]);
        }
        Cache::flush();
        $this->as(2);
    }

    private function as(int $id): void
    {
        auth('admin')->setUser(Admin::withoutGlobalScopes()->find($id));
        $this->actingAs(auth('admin')->user(), 'admin');
    }

    private function row(string $table, string $column, int $days, array $more = []): int
    {
        return DB::table($table)->insertGetId([$column => now()->subDays($days)->toDateTimeString()] + $more + (Schema::hasColumn($table, 'created_at') ? ['created_at' => now()->subDays($days)] : []));
    }

    private function clean(array $groups, $days = 90, string $password = 'right-one')
    {
        return $this->postJson('/admin/setup/clean', ['groups' => $groups, 'days' => $days, 'current' => $password]);
    }

    public function test_only_old_rows_of_the_chosen_groups_go(): void
    {
        DB::table('user_notifications')->delete();
        foreach ([10, 80, 100, 400] as $days) {
            $this->row('user_notifications', 'updated_at', $days);
            $this->row('failed_jobs', 'failed_at', $days);
        }
        $this->assertSame([30 => 3, 90 => 2, 180 => 1, 365 => 1], CleanUp::counts()['notices']);
        $this->clean(['notices'])->assertOk();
        $this->assertSame(2, DB::table('user_notifications')->count());
        $this->assertSame(4, DB::table('failed_jobs')->count());
        $kept = DB::table('setting_changes')->where('key', 'clean_notices')->first();
        $this->assertSame(['2', '90', '2'], [(string) $kept->admin_id, $kept->old, $kept->new]);
        $this->get('/admin/setup/clean')->assertOk()->assertSee('Admin2');
    }

    public function test_a_lot_of_rows_goes_in_steps(): void
    {
        $old = now()->subDays(200)->toDateTimeString();
        foreach (array_chunk(array_fill(0, 4100, ['failed_at' => $old]), 100) as $rows) {
            DB::table('failed_jobs')->insert($rows);
        }
        $this->clean(['errors'])->assertOk()->assertJson(['message' => __('admin.clean_done', ['many' => '4,100'])]);
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_the_last_place_of_every_rider_stays(): void
    {
        $this->row('delivery_histories', 'updated_at', 300, ['delivery_man_id' => 501]);
        $last = $this->row('delivery_histories', 'updated_at', 200, ['delivery_man_id' => 501]);
        $only = $this->row('delivery_histories', 'updated_at', 400, ['delivery_man_id' => 502]);
        $this->clean(['trail'], 30)->assertOk();
        $this->assertSame([$last, $only], DB::table('delivery_histories')->whereIn('delivery_man_id', [501, 502])->orderBy('id')->pluck('id')->all());
    }

    public function test_a_sign_in_that_still_works_stays(): void
    {
        foreach (['ended' => now()->subDays(60), 'just-ended' => now()->subDays(5), 'live' => now()->addDays(60), 'forever' => null] as $name => $ends) {
            DB::table('oauth_access_tokens')->insert(['id' => $name, 'client_id' => 1, 'revoked' => 0, 'created_at' => now()->subDays(900), 'expires_at' => $ends]);
        }
        $this->clean(['signins'], 30)->assertOk();
        $this->assertSame(['forever', 'just-ended', 'live'], DB::table('oauth_access_tokens')->orderBy('id')->pluck('id')->all());
    }

    public function test_no_other_table_can_be_named(): void
    {
        $orders = DB::table('orders')->count();
        foreach ([['orders'], ['notices', 'admins'], [['carts']], [], 'carts'] as $groups) {
            $this->postJson('/admin/setup/clean', ['groups' => $groups, 'days' => 90, 'current' => 'right-one'])->assertStatus(422);
        }
        foreach ([0, 1, 29, -90, 'x'] as $days) {
            $this->clean(['carts'], $days)->assertStatus(422);
        }
        $this->assertSame($orders, DB::table('orders')->count());
        $tables = array_merge(...array_values(array_map('array_keys', CleanUp::GROUPS)));
        $this->assertSame([], array_intersect($tables, ['orders', 'order_details', 'stores', 'vendors', 'users', 'items', 'zones', 'admins', 'business_settings', 'order_transactions', 'wallet_transactions', 'delivery_men', 'setting_changes']));
        $this->post('/admin/business-settings/db-clean', ['tables' => ['orders']]);
        $this->assertSame($orders, DB::table('orders')->count());
    }

    public function test_it_asks_for_the_password_and_the_settings_right(): void
    {
        $this->row('failed_jobs', 'failed_at', 200);
        RateLimiter::clear('setup-password:2');
        for ($try = 0; $try < 5; $try++) {
            $this->clean(['errors'], 90, 'wrong')->assertStatus(422)->assertJson(['field' => 'current']);
        }
        $this->clean(['errors'])->assertStatus(422); // too many tries
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->as(3);
        $this->clean(['errors']);
        $this->get('/admin/setup/clean')->assertDontSee(__('admin.clean_never'));
        $this->assertSame(1, DB::table('failed_jobs')->count());
    }

    public function test_the_old_address_and_the_search_lead_here(): void
    {
        $this->get('/admin/business-settings/db-index')->assertRedirect('/admin/setup/clean');
        $this->assertStringContainsString('قاعدة', AdminMenu::WORDS['clean']);
        $this->assertContains('/admin/setup/clean', array_map(fn ($url) => parse_url($url, PHP_URL_PATH), array_filter(\Illuminate\Support\Arr::flatten(AdminMenu::entries()), 'is_string')));
        foreach (['en', 'ar'] as $language) {
            foreach (array_keys(CleanUp::GROUPS) as $group) {
                $this->assertTrue(trans()->has("admin.clean_$group", $language, false) && trans()->has("admin.clean_{$group}_about", $language, false));
            }
        }
    }
}
