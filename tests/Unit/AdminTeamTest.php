<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Services\AdminPanel\TeamDesk;
use App\Support\AdminAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Waddy's own team, roles, and everybody's own account (AD-6). */
class AdminTeamTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'storages' => 'data_type data_id key value',
        'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id last_message_time resolved_at assignee_admin_id', 'messages' => 'conversation_id message sender_id', 'contacts' => 'name seen', 'module_zone' => 'module_id zone_id',
        'orders' => 'order_status store_id zone_id module_id', 'offline_payments' => 'order_id status', 'refunds' => 'order_id refund_status', 'store_documents' => 'store_id type status', 'currencies' => 'currency_code currency_symbol',
    ];

    private const PASSWORD = 'Team#2026x';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        Schema::hasColumn('zones', 'display_name') || Schema::table('zones', fn ($t) => $t->string('display_name')->nullable());
        Schema::hasColumn('modules', 'variant') || Schema::table('modules', fn ($t) => $t->string('variant')->nullable());
        DB::table('zones')->insert(['id' => 2, 'name' => 'Z2', 'status' => 1]);
        DB::table('data_settings')->insert(['key' => 'admin_employee_login_url', 'value' => 'staff-door', 'type' => 'login_admin_employee']);
        // 1 owner, 2 support, 3 leads the team, 4 leads the team of zone 1, 5 has more rights than 3, 6 is a second owner
        foreach ([1 => null, 2 => ['customer_management'], 3 => ['customer_management', 'order', 'employee', 'custom_role', 'parcel'], 4 => ['customer_management', 'employee', 'custom_role'], 5 => ['withdraw_list', 'order']] as $id => $modules) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
        }
        foreach ([1 => [1, null], 2 => [2, 2], 3 => [3, null], 4 => [4, 1], 5 => [5, null], 6 => [1, null], 7 => [2, 1]] as $id => [$role, $zone]) {
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'l_name' => 'X', 'email' => "a$id@x.test", 'phone' => "+20100000000$id", 'password' => bcrypt("Old#pass$id"), 'role_id' => $role, 'zone_id' => $zone, 'is_logged_in' => 1, 'login_remember_token' => "t$id", 'remember_token' => 'r']);
        }
        Http::fake(['*' => Http::response('')]);
        Mail::fake();
        Storage::fake('public');
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        Model::clearBootedModels();
        $this->as(1);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function as(int $id): self
    {
        auth('admin')->forgetUser();
        $this->actingAs(Admin::withoutGlobalScopes()->find($id), 'admin')->withSession(['login_remember_token' => "t$id"])->withHeaders(['Sec-Fetch-Site' => 'same-origin']);

        return $this;
    }

    private function shown(string $query = ''): array
    {
        return $this->get("/admin/team$query")->assertOk()->viewData('rows')->pluck('id')->all();
    }

    private function said(array $more = []): array
    {
        return $more + ['name' => 'Mona Ali Hassan', 'phone' => '٠١٠ ٥٥٥٥ ٦٦٦٦', 'email' => 'mona@x.test', 'role_id' => 2, 'zone_id' => '', 'password' => self::PASSWORD];
    }

    private function row(int $id): object
    {
        return DB::table('admins')->find($id);
    }

    private function words(int $role): array
    {
        return json_decode(DB::table('admin_roles')->find($role)->modules, true);
    }

    public function test_every_page_opens_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $language) {
            foreach ([1, 3, 4] as $who) {
                foreach (['team', 'team?add=1', 'team?q=nobody', 'team/roles', 'settings'] as $page) {
                    $this->as($who)->withSession(['local' => $language])->get("/admin/$page")->assertOk()->assertDontSee('admin.team_')->assertDontSee('admin.may_')->assertDontSee('admin.role')->assertDontSee('admin.me_')->assertDontSee('panel.');
                }
            }
        }
        $this->as(1)->get('/admin/team')->assertSee('/login/staff-door');
        $this->assertStringContainsString('a2@x.test', $this->get('/admin/team/file?as=csv')->assertOk()->streamedContent());
        $this->as(2)->get('/admin/team')->assertRedirect();
        $this->get('/admin/team/roles')->assertRedirect();
        $this->get('/admin/settings')->assertOk();
        foreach (['users/employee', 'users/employee/store', 'users/employee/edit/4', 'panel/admins', 'users/custom-role/create', 'users/custom-role/edit/2'] as $old) {
            $this->assertStringContainsString('/admin/team', $this->as(1)->get("/admin/$old")->assertRedirect()->headers->get('Location'));
        }
    }

    public function test_the_list_filters_and_a_person_of_one_zone_sees_that_zone(): void
    {
        $this->assertSame([1, 6, 2, 3, 4, 5, 7], $this->shown());
        $this->assertSame([2, 7], $this->shown('?role=2'));
        $this->assertSame([7], $this->shown('?role=2&zone=1'));
        $this->assertSame([5], $this->shown('?q=0100 000 0005'));
        $this->assertSame([3], $this->shown('?q=a3@x'));
        $this->assertSame([4, 7], $this->as(4)->shown());
        $this->assertSame([], $this->shown('?zone=2'));
    }

    public function test_adding_and_changing_a_person(): void
    {
        $this->postJson('/admin/team', $this->said(['image' => UploadedFile::fake()->image('m.png', 40, 40)]))->assertOk();
        $new = DB::table('admins')->where('email', 'mona@x.test')->first();
        $this->assertSame(['Mona', 'Ali Hassan', '+201055556666', '2', null], [$new->f_name, $new->l_name, $new->phone, (string) $new->role_id, $new->zone_id]);
        $this->assertTrue(Hash::check(self::PASSWORD, $new->password));
        Storage::disk('public')->assertExists("admin/$new->image");
        foreach ([['name' => ''], ['phone' => '12'], ['phone' => '01055556666', 'email' => 'other@x.test'], ['email' => 'no'], ['email' => 'a2@x.test'], ['role_id' => 1], ['role_id' => 99], ['zone_id' => 77], ['password' => 'weak'], ['password' => '']] as $bad) {
            $field = array_key_first($bad);
            $this->postJson('/admin/team', $this->said($bad + ['phone' => '01077778888', 'email' => 'x@x.test']))->assertStatus(422)->assertJson(['field' => $field]);
        }
        // Without a password they stay signed in; a new one signs them out.
        $change = ['name' => 'Sara', 'phone' => '01000000002', 'email' => 'a2@x.test', 'role_id' => 5, 'zone_id' => 1, 'password' => ''];
        $this->postJson('/admin/team/2', $change)->assertOk();
        $this->assertSame(['Sara', null, '5', '1', 't2', '1'], [$this->row(2)->f_name, $this->row(2)->l_name, (string) $this->row(2)->role_id, (string) $this->row(2)->zone_id, $this->row(2)->login_remember_token, (string) $this->row(2)->is_logged_in]);
        $this->postJson('/admin/team/2', ['password' => self::PASSWORD] + $change)->assertOk();
        $this->assertSame([null, null, '0'], [$this->row(2)->login_remember_token, $this->row(2)->remember_token, (string) $this->row(2)->is_logged_in]);
        $this->as(2)->get('/admin/settings')->assertRedirect();
    }

    public function test_nobody_changes_themselves_an_owner_or_somebody_with_more_rights(): void
    {
        $this->as(3);
        $same = fn (int $id) => ['name' => 'Taken', 'phone' => "0100000000$id", 'email' => "a$id@x.test", 'role_id' => 2, 'zone_id' => '', 'password' => self::PASSWORD];
        foreach ([1, 3, 5, 6] as $id) {
            $this->postJson("/admin/team/$id", $same($id))->assertForbidden();
            $this->postJson("/admin/team/$id/out")->assertForbidden();
            $this->deleteJson("/admin/team/$id")->assertForbidden();
            $this->assertSame(["Admin$id", "t$id"], [$this->row($id)->f_name, $this->row($id)->login_remember_token]);
        }
        $this->postJson('/admin/team', $this->said(['role_id' => 5]))->assertStatus(422)->assertJson(['field' => 'role_id']);
        $this->postJson('/admin/team/2', $same(2))->assertOk();
        // Also an owner does not change another owner here.
        $this->as(1)->postJson('/admin/team/6', $same(6))->assertForbidden();
    }

    public function test_a_person_of_one_zone_keeps_to_that_zone(): void
    {
        $this->as(4);
        $this->postJson('/admin/team', $this->said(['zone_id' => '']))->assertOk();
        $this->assertSame('1', (string) DB::table('admins')->where('email', 'mona@x.test')->value('zone_id'));
        $this->postJson('/admin/team', $this->said(['zone_id' => 2, 'email' => 'b@x.test', 'phone' => '01066667777']))->assertOk();
        $this->assertSame('1', (string) DB::table('admins')->where('email', 'b@x.test')->value('zone_id'));
        $this->postJson('/admin/team/2', $this->said())->assertNotFound();
        $this->deleteJson('/admin/team/2')->assertNotFound();
        $this->postJson('/admin/team/roles', ['name_en' => 'Mine', 'parts' => ['customers']])->assertForbidden();
        $this->postJson('/admin/team/roles/2', ['name_en' => 'Mine', 'parts' => ['customers', 'team']])->assertForbidden();
        $this->assertSame(['customer_management'], $this->words(2));
    }

    public function test_signing_out_and_removing(): void
    {
        $this->postJson('/admin/team/2/out')->assertOk();
        $this->assertNull($this->row(2)->login_remember_token);
        $this->as(1);
        DB::table('conversations')->insert([['id' => 1, 'assignee_admin_id' => 7], ['id' => 2, 'assignee_admin_id' => 3]]);
        $this->deleteJson('/admin/team/7')->assertOk();
        $this->assertNull(DB::table('admins')->find(7));
        $this->assertSame([null, '3'], DB::table('conversations')->orderBy('id')->pluck('assignee_admin_id')->map(fn ($id) => $id === null ? null : (string) $id)->all());
    }

    public function test_making_changing_and_deleting_a_role(): void
    {
        $this->postJson('/admin/team/roles', ['name_en' => 'Night', 'name_ar' => 'الليل', 'parts' => ['orders', 'settings', 'payouts_auto', 'nothing', ['x']]])->assertOk();
        $role = AdminRole::orderByDesc('id')->first();
        $this->assertSame(['order', 'disbursement', 'account', 'settings', 'business_settings'], $this->words($role->id));
        $this->assertSame('Night', $role->getRawOriginal('name'));
        app()->setLocale('ar');
        $this->assertSame('الليل', AdminRole::find($role->id)->name);
        app()->setLocale('en');
        foreach ([['name_en' => 'night'], ['name_ar' => 'الليل'], ['name_en' => 'N'], ['name_en' => ''], ['name_en' => str_repeat('n', 61)]] as $bad) {
            $this->postJson('/admin/team/roles', $bad + ['parts' => ['orders']])->assertStatus(422)->assertJson(['field' => array_key_first($bad)]);
        }
        $this->postJson('/admin/team/roles', ['name_en' => 'Empty', 'parts' => []])->assertStatus(422);
        // Words the form does not show stay.
        $this->postJson('/admin/team/roles/3', ['name_en' => 'Lead', 'name_ar' => '', 'parts' => ['customers', 'team']])->assertOk();
        $this->assertSame(['parcel', 'customer_management', 'employee'], $this->words(3));
        $this->deleteJson('/admin/team/roles/2')->assertStatus(422);
        $this->deleteJson("/admin/team/roles/$role->id")->assertOk();
        $this->assertSame(0, DB::table('translations')->where('translationable_type', AdminRole::class)->where('translationable_id', $role->id)->count());
        $this->postJson('/admin/team/roles/1', ['name_en' => 'Boss', 'parts' => ['orders']])->assertForbidden();
        $this->deleteJson('/admin/team/roles/1')->assertForbidden();
    }

    public function test_a_role_gets_only_rights_its_maker_has(): void
    {
        $this->as(3);
        $this->postJson('/admin/team/roles', ['name_en' => 'Sneaky', 'parts' => ['orders', 'payouts', 'settings']])->assertOk();
        $this->assertSame(['order'], $this->words(6));
        $this->postJson('/admin/team/roles/3', ['name_en' => 'Mine', 'parts' => ['orders']])->assertForbidden();
        $this->postJson('/admin/team/roles/5', ['name_en' => 'Less', 'parts' => ['orders']])->assertForbidden();
        $this->deleteJson('/admin/team/roles/5')->assertForbidden();
        $this->assertSame(['withdraw_list', 'order'], $this->words(5));
    }

    public function test_every_box_opens_something_and_every_right_that_pages_ask_for_has_a_box(): void
    {
        $asked = [];
        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'admin.') || str_starts_with((string) $route->getName(), 'taxvat.')) {
                $own = array_map(fn ($m) => substr($m, 7), array_filter((array) $route->middleware(), fn ($m) => is_string($m) && str_starts_with($m, 'module:')));
                $asked = array_merge($asked, $own, AdminAccess::needs($route) ?? []);
            }
        }
        $boxes = array_merge(...array_values(array_merge(...array_values(TeamDesk::AREAS))));
        $this->assertSame([], array_values(array_diff($boxes, $asked)));
        // Parcel, rental and the like are not used by Waddy.
        $this->assertSame([], array_values(array_diff(array_unique($asked), $boxes, ['parcel', 'trip', 'vehicle', 'driver', 'provider', 'brand', 'driver_category', 'rental'])));
    }

    public function test_the_ready_roles_come_once_and_keep_what_is_there(): void
    {
        DB::table('admin_roles')->insert(['id' => 9, 'name' => 'support ', 'modules' => '["order"]', 'status' => 1]);
        $step = require database_path('migrations/2027_01_04_000001_add_ready_admin_roles.php');
        $step->up();
        $step->up();
        $this->assertSame(['Operations', 'Catalogue', 'Finance', 'Marketing'], DB::table('admin_roles')->where('id', '>', 9)->orderBy('id')->pluck('name')->all());
        $this->assertSame('["order"]', DB::table('admin_roles')->find(9)->modules);
        foreach (AdminRole::where('id', '>', 9)->get() as $role) {
            $this->assertEqualsCanonicalizing(TeamDesk::words($role), TeamDesk::wordsFor(TeamDesk::boxes(TeamDesk::words($role))));
        }
        DB::table('admin_roles')->delete();
        $step->up();
        $this->assertSame(0, DB::table('admin_roles')->count());
    }

    public function test_the_own_account(): void
    {
        $this->as(2);
        $me = ['f_name' => 'Sara', 'l_name' => 'Y', 'phone' => '01000000002', 'email' => 'a2@x.test', 'role_id' => 1, 'zone_id' => 1];
        $this->postJson('/admin/settings', $me)->assertOk();
        $this->assertSame(['Sara', '2', '2', 't2'], [$this->row(2)->f_name, (string) $this->row(2)->role_id, (string) $this->row(2)->zone_id, $this->row(2)->login_remember_token]);
        $this->postJson('/admin/settings', ['email' => 'new@x.test'] + $me)->assertStatus(422)->assertJson(['field' => 'current']);
        $this->postJson('/admin/settings', ['email' => 'new@x.test', 'current' => 'Old#pass2'] + $me)->assertOk();
        $this->assertSame('new@x.test', $this->row(2)->email);

        $new = ['password' => self::PASSWORD, 'confirm_password' => self::PASSWORD];
        $this->postJson('/admin/settings-password', $new)->assertStatus(422)->assertJson(['field' => 'current']);
        $this->postJson('/admin/settings-password', ['current' => 'wrong'] + $new)->assertStatus(422);
        $this->postJson('/admin/settings-password', ['current' => 'Old#pass2', 'confirm_password' => 'x'] + $new)->assertStatus(422)->assertJson(['field' => 'confirm_password']);
        $this->postJson('/admin/settings-password', ['current' => 'Old#pass2', 'password' => 'weak', 'confirm_password' => 'weak'])->assertStatus(422)->assertJson(['field' => 'password']);
        $this->postJson('/admin/settings-password', ['current' => 'Old#pass2'] + $new)->assertOk();
        $this->assertTrue(Hash::check(self::PASSWORD, $this->row(2)->password));
        $this->assertNotSame('t2', $this->row(2)->login_remember_token);
        $this->assertSame($this->row(2)->login_remember_token, session('login_remember_token'));
        auth('admin')->forgetUser();
        $this->actingAs(Admin::withoutGlobalScopes()->find(2), 'admin')->get('/admin/settings')->assertOk(); // still signed in here
    }
}
