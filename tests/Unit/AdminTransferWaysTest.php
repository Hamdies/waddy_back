<?php

namespace Tests\Unit;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\OfflinePaymentMethod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

/** The accounts customers send money to (AD-8 part 3). */
class AdminTransferWaysTest extends VendorApiTestCase
{
    private const WAY = [
        'name' => 'InstaPay', 'current' => 'right-one',
        'account' => [['name' => 'IBAN', 'value' => 'EG 12'], ['name' => 'رقم الحساب', 'value' => '١٢٣'], ['name' => '', 'value' => '']],
        'ask' => [['name' => 'اسم المرسل', 'needed' => '1'], ['name' => 'Transfer number (last 4)']],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'offline_payments' => 'order_id payment_info status note customer_note method_fields'] as $table => $names) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $names) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        Schema::hasTable('offline_payment_methods') || (require database_path('migrations/2023_08_10_131937_create_offline_payment_methods_table.php'))->up();
        Schema::hasTable('setting_changes') || (require database_path('migrations/2027_01_08_000001_create_setting_changes_table.php'))->up();
        foreach ([1 => null, 2 => ['settings'], 3 => ['order']] as $id => $modules) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => Hash::make('right-one'), 'role_id' => $id, 'is_logged_in' => 1]);
        }
        DB::table('offline_payment_methods')->delete();
        Cache::flush();
        RateLimiter::clear('setup-password:2');
        $this->as(2);
    }

    private function as(int $id): void
    {
        auth('admin')->setUser(Admin::withoutGlobalScopes()->find($id));
        $this->actingAs(auth('admin')->user(), 'admin');
    }

    private function save(array $with = [])
    {
        return $this->postJson('/admin/setup/transfers', $with + self::WAY);
    }

    private function open(string $on = '1'): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'offline_payment_status'], ['value' => $on]);
        Cache::flush();
    }

    public function test_an_account_is_kept_the_way_the_app_reads_it(): void
    {
        $this->save()->assertOk();
        $way = OfflinePaymentMethod::first();
        $this->assertSame([['input_name' => 'IBAN', 'input_data' => 'EG 12'], ['input_name' => 'رقم الحساب', 'input_data' => '١٢٣']], $way->method_fields);
        $this->assertSame([
            ['customer_input' => 'اسم_المرسل', 'customer_placeholder' => 'اسم المرسل', 'is_required' => 1],
            ['customer_input' => 'transfer_number_last_4', 'customer_placeholder' => 'Transfer number (last 4)', 'is_required' => 0],
        ], $way->method_informations);
        $this->assertSame(1, $way->status);
        $this->get('/admin/setup/transfers')->assertOk()->assertSee('رقم الحساب')->assertSee('EG 12');
        $this->save(['name' => 'Bank', 'ask' => [['name' => 'Order ID'], ['name' => '7']]])->assertOk();
        $this->assertSame(['info_order_id', 'info_7'], array_column(OfflinePaymentMethod::where('method_name', 'Bank')->first()->method_informations, 'customer_input'));
    }

    public function test_what_is_missing_or_double_is_refused(): void
    {
        $this->save(['name' => ' '])->assertStatus(422)->assertJson(['field' => 'name']);
        $this->save(['account' => []])->assertStatus(422)->assertJson(['field' => 'account']);
        $this->save(['account' => [['name' => 'IBAN', 'value' => '']]])->assertStatus(422)->assertJson(['field' => 'account']);
        $this->save(['account' => 'x', 'ask' => 'y'])->assertStatus(422);
        $this->save(['ask' => [['name' => '']]])->assertStatus(422)->assertJson(['field' => 'ask']);
        $this->save(['ask' => [['name' => 'Sender name'], ['name' => 'sender NAME']]])->assertStatus(422)->assertJson(['field' => 'ask']);
        $this->save(['ask' => array_map(fn ($n) => ['name' => "Q$n"], range(1, 9))])->assertStatus(422);
        $this->assertSame(0, OfflinePaymentMethod::count());
        $this->save()->assertOk();
        $this->save()->assertStatus(422)->assertJson(['field' => 'name']);
    }

    public function test_changing_where_the_money_goes_needs_the_password_and_is_written_down(): void
    {
        $this->save(['current' => 'wrong'])->assertStatus(422)->assertJson(['field' => 'current']);
        $this->save()->assertOk();
        $id = OfflinePaymentMethod::value('id');
        $this->save(['id' => $id, 'account' => [['name' => 'IBAN', 'value' => 'EG 99']], 'current' => ''])->assertStatus(422);
        $this->assertSame('EG 12', OfflinePaymentMethod::first()->method_fields[0]['input_data']);
        $this->save(['id' => $id, 'account' => [['name' => 'IBAN', 'value' => 'EG 99']]])->assertOk();
        $this->assertSame(1, OfflinePaymentMethod::count());
        $last = DB::table('setting_changes')->where('key', 'transfer_way')->orderByDesc('id')->first();
        $this->assertStringContainsString('EG 12', $last->old);
        $this->assertSame('InstaPay · IBAN: EG 99', $last->new);
        $this->get('/admin/setup/transfers')->assertSee('InstaPay · IBAN: EG 99')->assertSee('Admin2');
    }

    public function test_the_only_account_stays_while_customers_can_pay_by_transfer(): void
    {
        $this->save()->assertOk();
        $this->save(['name' => 'Bank'])->assertOk();
        [$one, $two] = OfflinePaymentMethod::orderBy('id')->pluck('id')->all();
        $this->open();
        $this->postJson("/admin/setup/transfers/$one/turn", ['status' => 0])->assertOk();
        $this->postJson("/admin/setup/transfers/$two/turn", ['status' => 0])->assertStatus(422);
        $this->deleteJson("/admin/setup/transfers/$two")->assertStatus(422);
        $this->deleteJson("/admin/setup/transfers/$one")->assertOk();
        $this->open('0');
        $this->postJson("/admin/setup/transfers/$two/turn", ['status' => 0])->assertOk();
        $this->get('/admin/setup/transfers')->assertSee(__('admin.tw_closed'));
    }

    public function test_an_account_with_a_waiting_transfer_is_not_deleted(): void
    {
        $this->save()->assertOk();
        $id = OfflinePaymentMethod::value('id');
        $sent = DB::table('offline_payments')->insertGetId(['order_id' => 1, 'payment_info' => json_encode(['method_id' => (string) $id, 'method_name' => 'InstaPay']), 'status' => 'pending', 'created_at' => now()]);
        $this->deleteJson("/admin/setup/transfers/$id")->assertStatus(422)->assertJson(['message' => __('admin.tw_waits')]);
        DB::table('offline_payments')->where('id', $sent)->update(['status' => 'verified']);
        $this->deleteJson("/admin/setup/transfers/$id")->assertOk();
    }

    public function test_an_order_opens_when_its_account_was_gone(): void
    {
        $told = Helpers::offline_payment_formater((object) ['payment_info' => '[]', 'status' => 'pending', 'customer_note' => 'x', 'note' => null, 'method_fields' => 'null']);
        $this->assertNull($told['data']['method_name']);
        $this->assertSame([], $told['input']);
    }

    public function test_only_settings_people_and_old_addresses(): void
    {
        foreach (['', '/new', '/edit/5'] as $old) {
            $this->get("/admin/business-settings/offline-payment$old")->assertRedirect('/admin/setup/transfers');
        }
        $this->as(3);
        $this->save()->assertForbidden();
        $this->assertSame(0, OfflinePaymentMethod::count());
    }

    /** What the old page kept: names with underscores, and sometimes no hint. */
    public function test_an_account_of_the_old_page_is_shown(): void
    {
        OfflinePaymentMethod::create(['method_name' => 'Old', 'method_fields' => [['input_name' => 'account_number', 'input_data' => '555']], 'method_informations' => [['customer_input' => 'sender_name', 'customer_placeholder' => null, 'is_required' => 0]], 'status' => 1]);
        $this->get('/admin/setup/transfers')->assertOk()->assertSee('Account number')->assertSee('Sender name');
    }
}
