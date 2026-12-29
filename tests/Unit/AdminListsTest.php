<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Services\SheetDownload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Categories, store types, add-ons, their groups, units and options in the admin (AD-5). Store 1 is a grocery in zone 1, store 2 a restaurant in zone 2. */
class AdminListsTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'attributes' => 'name', 'units' => 'unit', 'cuisines' => 'module_id name image status priority', 'cuisine_store' => 'cuisine_id store_id',
        'add_ons' => 'name price store_id addon_category_id status', 'addon_categories' => 'name module_id store_id status slug',
        'categories' => 'image position priority featured prep_option slug', 'items' => 'unit_id attributes add_ons',
        'system_tax_setups' => 'is_active tax_payer is_default tax_type', 'taxes' => 'name tax_rate is_active is_default', 'taxables' => 'taxable_type taxable_id system_tax_setup_id tax_id',
        'catalog_products' => 'category_id unit_id', 'currencies' => 'currency_code currency_symbol', 'module_zone' => 'module_id zone_id',
        'orders' => 'store_id order_status', 'refunds' => 'order_status refund_status', 'offline_payments' => 'order_id status', 'store_documents' => 'store_id type status', 'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at', 'messages' => 'conversation_id message sender_id',
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status',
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
        Schema::hasColumn('modules', 'variant') || Schema::table('modules', fn ($t) => $t->string('variant')->nullable());
        Schema::hasColumn('zones', 'display_name') || Schema::table('zones', fn ($t) => $t->string('display_name')->nullable());
        DB::table('zones')->insert(['id' => 2, 'name' => 'Far', 'status' => 1]);
        DB::table('modules')->insert(['id' => 2, 'module_name' => 'Restaurants', 'module_type' => 'food', 'status' => 1]);
        DB::table('stores')->where('id', 2)->update(['zone_id' => 2, 'module_id' => 2]);
        foreach (['categories', 'units', 'attributes', 'cuisines', 'add_ons', 'addon_categories'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('categories')->insert([
            ['id' => 10, 'name' => 'Clothes', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => null, 'position' => 0], ['id' => 11, 'name' => 'Shirts', 'parent_id' => 10, 'module_id' => 1, 'status' => 1, 'store_id' => null, 'position' => 4],
            ['id' => 12, 'name' => 'Empty', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => null, 'position' => 0], ['id' => 20, 'name' => 'Pizza', 'parent_id' => 0, 'module_id' => 2, 'status' => 1, 'store_id' => null, 'position' => 0],
            ['id' => 30, 'name' => 'Near', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => 1, 'position' => 0], ['id' => 31, 'name' => 'Theirs', 'parent_id' => 0, 'module_id' => 2, 'status' => 1, 'store_id' => 2, 'position' => 0],
        ]);
        DB::table('translations')->insert(['translationable_type' => 'App\Models\Category', 'translationable_id' => 10, 'locale' => 'ar', 'key' => 'name', 'value' => 'ملابس']);
        DB::table('units')->insert([['id' => 1, 'unit' => 'kg'], ['id' => 2, 'unit' => 'piece']]);
        DB::table('attributes')->insert([['id' => 1, 'name' => 'Size'], ['id' => 2, 'name' => 'Colour']]);
        DB::table('cuisines')->insert([['id' => 1, 'name' => 'Supermarkets', 'module_id' => 1, 'status' => 1, 'priority' => 5], ['id' => 2, 'name' => 'Pizza places', 'module_id' => 2, 'status' => 1, 'priority' => 0]]);
        DB::table('cuisine_store')->insert(['cuisine_id' => 2, 'store_id' => 2]);
        DB::table('addon_categories')->insert([['id' => 1, 'name' => 'Sauces', 'module_id' => 2, 'store_id' => null, 'status' => 1], ['id' => 2, 'name' => 'Its own', 'module_id' => 2, 'store_id' => 2, 'status' => 1]]);
        DB::table('add_ons')->insert([['id' => 1, 'name' => 'Ketchup', 'price' => 5, 'store_id' => 2, 'addon_category_id' => 1, 'status' => 1], ['id' => 2, 'name' => 'Cheese', 'price' => 12, 'store_id' => 2, 'addon_category_id' => 2, 'status' => 1]]);
        DB::table('items')->update(['category_id' => 11, 'unit_id' => 1, 'attributes' => '["1"]', 'add_ons' => '[]']);
        DB::table('items')->where('id', 2)->update(['add_ons' => '["1","2"]']);
        foreach ([1 => [null, null], 2 => [['category', 'addon', 'unit', 'attribute'], null], 3 => [['store', 'item'], null], 4 => [['category', 'addon'], 1]] as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'l_name' => 'X', 'email' => "a$id@x.test", 'phone' => "0100000000$id", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        Http::fake(['*' => Http::response('')]);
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
        $this->actingAs(Admin::withoutGlobalScopes()->find($id), 'admin')->withHeaders(['Sec-Fetch-Site' => 'same-origin']);

        return $this;
    }

    private function shown(string $path): array
    {
        return collect($this->get("/admin/lists/$path")->assertOk()->viewData('rows')->all())->pluck('id')->all();
    }

    private function send(string $path, array $with = [])
    {
        return $this->post("/admin/lists/$path", $with, ['Accept' => 'application/json']);
    }

    private function names(string $model, int $id): array
    {
        return DB::table('translations')->where('translationable_type', "App\\Models\\$model")->where('translationable_id', $id)->orderBy('locale')->pluck('value', 'locale')->all();
    }

    private function sheet(array $columns, array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'wl');
        SheetDownload::write($path, $columns, $rows);

        return new UploadedFile($path, 'list.xlsx', null, null, true);
    }

    // ------------------------------------------------------------------ lists

    public function test_categories_are_a_tree_of_one_kind_and_count_their_products(): void
    {
        $page = $this->get('/admin/lists/categories')->assertOk();
        $this->assertSame([10, 11, 12], collect($page->viewData('rows'))->pluck('id')->all());
        $this->assertSame([10 => 2, 11 => 2, 12 => 0], $page->viewData('used')->all());
        $this->assertSame([20], $this->shown('categories?kind=2'));
        $this->assertSame([10], $this->shown('categories?q=' . urlencode('ملاب')));
        $this->assertSame([11], $this->shown('categories?q=shir'));
        $this->assertSame([30], $this->shown('categories?of=stores'));
        $this->assertSame([31], $this->shown('categories?of=stores&kind=2'));
        // Another zone's store keeps its own to itself.
        $this->as(4)->assertSame([], $this->shown('categories?of=stores&kind=2'));
        $this->send('categories/31/save', ['en' => 'Mine'])->assertNotFound();
        foreach (['kind[]=1', 'q[]=1', 'store[]=2', 'of[]=stores', 'kind=99'] as $odd) {
            $this->get("/admin/lists/categories?$odd")->assertOk();
        }
    }

    public function test_every_list_opens_in_both_languages_and_downloads(): void
    {
        foreach (['categories' => 'Clothes', 'types' => 'Supermarkets', 'addons' => 'Ketchup', 'addon-groups' => 'Sauces', 'units' => 'kg', 'options' => 'Colour'] as $list => $name) {
            $this->withSession(['local' => 'en'])->get("/admin/lists/$list")->assertOk()->assertSee($name)->assertDontSee('admin.word_')->assertDontSee('admin.page_');
            $this->withSession(['local' => 'ar'])->get("/admin/lists/$list")->assertOk()->assertSee('lang="ar"', false)->assertDontSee('admin.word_');
            $this->get("/admin/lists/$list/file")->assertOk()->streamedContent();
        }
        $this->withSession(['local' => 'ar'])->get('/admin/lists/categories')->assertSee('ملابس');
    }

    public function test_who_may_open_which_list(): void
    {
        foreach (['categories', 'types', 'addons', 'addon-groups', 'units', 'options'] as $list) {
            $this->as(2)->get("/admin/lists/$list")->assertOk();
            $this->as(3);
            $this->assertNotSame(200, $this->get("/admin/lists/$list")->status());
            $this->send($list, ['en' => 'Sneaky']);
        }
        $this->assertSame(0, DB::table('units')->where('unit', 'Sneaky')->count() + DB::table('categories')->where('name', 'Sneaky')->count());
        $this->assertNotSame(200, $this->as(4)->get('/admin/lists/units')->status());
        $this->get('/admin/lists/nothing')->assertNotFound();
    }

    public function test_the_old_addresses_lead_to_the_lists(): void
    {
        foreach (['category/add?position=1' => 'categories', 'category/update/10' => 'categories', 'cuisine' => 'types', 'addon' => 'addons', 'addon/bulk-import' => 'addons', 'addon/addon-category' => 'addon-groups', 'unit' => 'units', 'attribute' => 'options'] as $old => $now) {
            $this->get("/admin/$old")->assertRedirectContains("/admin/lists/$now");
        }
        $this->getJson('/admin/category/get-all?q=Clo')->assertOk()->assertJsonPath('0.id', 10)->assertJsonPath('1.id', 'all');
    }

    // ----------------------------------------------------------------- saving

    public function test_a_new_category_needs_a_picture_and_one_under_another_does_not(): void
    {
        $this->send('categories', ['kind' => 1])->assertStatus(422)->assertJsonPath('field', 'en');
        $this->send('categories', ['kind' => 1, 'en' => 'Shoes'])->assertStatus(422)->assertJsonPath('field', 'image');
        $this->send('categories', ['en' => 'Shoes', 'image' => UploadedFile::fake()->image('a.png', 50, 50)])->assertStatus(422)->assertJsonPath('field', 'kind');
        $this->send('categories', ['kind' => 1, 'en' => 'Shoes', 'ar' => 'أحذية', 'priority' => 2, 'image' => UploadedFile::fake()->image('a.png', 50, 50)])->assertOk();
        $main = DB::table('categories')->where('name', 'Shoes')->first();
        $this->assertEquals([0, 0, 1, 1, 2], [$main->parent_id, $main->position, $main->module_id, $main->status, $main->priority]);
        Storage::disk('public')->assertExists("category/$main->image");
        $this->assertSame(['ar' => 'أحذية', 'en' => 'Shoes'], $this->names('Category', $main->id));

        // Only Arabic, under a main one: it takes that one's kind.
        $this->send('categories', ['kind' => 1, 'ar' => 'بيتزا بالجبن', 'parent' => 20])->assertOk();
        $sub = DB::table('categories')->where('parent_id', 20)->first();
        $this->assertEquals([1, 2, 'بيتزا بالجبن'], [$sub->position, $sub->module_id, $sub->name]);
        $this->assertSame(['ar' => 'بيتزا بالجبن'], $this->names('Category', $sub->id));
        // Never three deep, nor under a store's own.
        $this->send('categories', ['kind' => 1, 'en' => 'Deep', 'parent' => 11])->assertStatus(422)->assertJsonPath('field', 'parent');
        $this->send('categories', ['kind' => 1, 'en' => 'Deep', 'parent' => 30])->assertStatus(422);
    }

    public function test_a_category_changes_and_keeps_what_was_not_sent(): void
    {
        DB::table('categories')->where('id', 11)->update(['prep_option' => 'use', 'priority' => 1, 'image' => 'keep.png']);
        $this->send('categories/11/save', ['en' => 'T-shirts', 'ar' => '', 'parent' => 10])->assertOk();
        $row = DB::table('categories')->find(11);
        $this->assertEquals(['T-shirts', 'use', 1, 'keep.png', 1], [$row->name, $row->prep_option, $row->priority, $row->image, $row->position]);
        $this->send('categories/11/save', ['ask' => 'ripeness'])->assertOk();
        $this->send('categories/11/save', ['ask' => 'nonsense'])->assertOk();
        $this->assertNull(DB::table('categories')->find(11)->prep_option);
        // Its products name both levels, so it does not move while it has some.
        $this->send('categories/11/save', ['parent' => 12])->assertStatus(422)->assertJsonPath('field', 'parent');
        $this->send('categories/10/save', ['parent' => 12])->assertStatus(422);
        $this->send('categories/12/save', ['parent' => 12])->assertStatus(422);
        $this->send('categories/12/save', ['parent' => 10])->assertOk();
        $this->assertEquals([10, 1], [DB::table('categories')->find(12)->parent_id, DB::table('categories')->find(12)->position]);
    }

    public function test_a_stores_own_category_is_flat_and_needs_no_picture(): void
    {
        $this->send('categories', ['kind' => 1, 'en' => 'Milk', 'store' => 2, 'parent' => 10])->assertOk();
        $row = DB::table('categories')->where('name', 'Milk')->first();
        $this->assertEquals([2, 2, 0, 0], [$row->store_id, $row->module_id, $row->parent_id, $row->position]);
        $this->as(4)->send('categories', ['kind' => 1, 'en' => 'Butter', 'store' => 2])->assertStatus(422)->assertJsonPath('field', 'store');
    }

    public function test_the_switch_and_the_star(): void
    {
        $this->send('categories/10/set', ['status' => 0])->assertOk();
        $this->send('categories/10/set?what=featured', ['status' => 1])->assertOk();
        $this->assertEquals([0, 1], [DB::table('categories')->find(10)->status, DB::table('categories')->find(10)->featured]);
        $this->send('units/1/set', ['status' => 0])->assertNotFound();
        $this->send('types/2/set', ['status' => 0])->assertOk();
        $this->assertEquals(0, DB::table('cuisines')->find(2)->status);
    }

    public function test_what_is_in_use_is_not_deleted(): void
    {
        $gone = fn (string $path) => $this->deleteJson("/admin/lists/$path");
        $gone('categories/10')->assertStatus(422);
        $gone('categories/11')->assertStatus(422);
        $gone('units/1')->assertStatus(422);
        $gone('options/1')->assertStatus(422);
        $gone('addon-groups/1')->assertStatus(422);
        $gone('addon-groups/2')->assertNotFound(); // the store's
        $gone('types/1')->assertStatus(422); // supermarkets are found by it
        DB::table('catalog_products')->insert(['id' => 1, 'unit_id' => 2]);
        $gone('units/2')->assertStatus(422);
        DB::table('catalog_products')->delete();
        foreach (['categories/12', 'units/2', 'options/2', 'types/2'] as $free) {
            $gone($free)->assertOk();
        }
        $this->assertSame([1], DB::table('units')->pluck('id')->all());
        // An add-on leaves the products that offered it.
        $gone('addons/1')->assertOk();
        $this->assertSame('[2]', DB::table('items')->find(2)->add_ons);
        $this->assertSame([2], DB::table('add_ons')->pluck('id')->all());
    }

    public function test_names_that_are_chosen_by_are_there_once(): void
    {
        $this->send('units', ['en' => 'kg'])->assertStatus(422)->assertJsonPath('field', 'en');
        $this->send('options', ['en' => 'Size'])->assertStatus(422);
        $this->send('units', ['en' => 'Litre', 'ar' => 'لتر'])->assertOk();
        $this->assertSame(['ar' => 'لتر', 'en' => 'Litre'], DB::table('translations')->where('translationable_type', 'App\Models\Unit')->where('key', 'unit')->orderBy('locale')->pluck('value', 'locale')->all());
        $this->send('units/1/save', ['en' => 'kg', 'ar' => 'كجم'])->assertOk(); // itself is not another one
        $this->send('types', ['en' => 'Pizza places', 'kind' => 2])->assertStatus(422);
        $this->send('types', ['en' => 'Pizza places', 'kind' => 1, 'order' => 7])->assertOk();
        $this->send('options', ['en' => str_repeat('x', 101)])->assertStatus(422);
    }

    public function test_the_supermarket_type_keeps_its_name(): void
    {
        $this->send('types/1/save', ['en' => 'Big shops', 'ar' => 'محلات كبيرة', 'kind' => 1, 'order' => 9])->assertOk();
        $this->assertSame('Supermarkets', DB::table('cuisines')->find(1)->name);
        $this->assertSame(['ar' => 'محلات كبيرة', 'en' => 'Big shops'], $this->names('Cuisine', 1));
        $this->assertEquals(9, DB::table('cuisines')->find(1)->priority);
    }

    public function test_an_addon_belongs_to_a_store_that_can_have_them(): void
    {
        $this->send('addons', ['en' => 'Olives', 'price' => '7.5'])->assertStatus(422)->assertJsonPath('field', 'store');
        $this->send('addons', ['en' => 'Olives', 'price' => '7.5', 'store' => 1])->assertStatus(422); // a grocery
        $this->send('addons', ['en' => 'Olives', 'price' => 'much', 'store' => 2])->assertStatus(422)->assertJsonPath('field', 'price');
        $this->send('addons', ['en' => 'Olives', 'price' => '7.5', 'store' => 2, 'group' => 1])->assertOk();
        $row = DB::table('add_ons')->where('name', 'Olives')->first();
        $this->assertEquals([7.5, 2, 1, 1], [$row->price, $row->store_id, $row->addon_category_id, $row->status]);
        // The store stays, and its own group is offered and kept.
        $this->get('/admin/lists/addons')->assertOk()->assertSee('Its own');
        $this->send('addons/2/save', ['en' => 'Cheddar', 'price' => '13', 'store' => 1, 'group' => 2])->assertOk();
        $this->assertEquals([13, 2, 2], [DB::table('add_ons')->find(2)->price, DB::table('add_ons')->find(2)->store_id, DB::table('add_ons')->find(2)->addon_category_id]);
        DB::table('addon_categories')->insert(['id' => 9, 'name' => 'Not yours', 'store_id' => 1, 'status' => 1]);
        $this->send('addons/2/save', ['group' => 9])->assertStatus(422)->assertJsonPath('field', 'group');
        $this->as(4)->assertSame([], $this->shown('addons'));
        $this->send('addons/2/save', ['price' => 1])->assertNotFound();
    }

    public function test_taxes_are_saved_when_they_are_set_up_by_category(): void
    {
        if (!addon_published_status('TaxModule')) {
            $this->markTestSkipped('The tax module is off.');
        }
        DB::table('system_tax_setups')->insert(['id' => 3, 'is_active' => 1, 'is_default' => 1, 'tax_payer' => 'vendor', 'tax_type' => 'category_wise']);
        DB::table('taxes')->insert([['id' => 5, 'name' => 'VAT', 'tax_rate' => 14, 'is_active' => 1, 'is_default' => 1], ['id' => 6, 'name' => 'Old', 'tax_rate' => 5, 'is_active' => 0, 'is_default' => 1]]);
        $this->get('/admin/lists/categories')->assertOk()->assertSee('VAT');
        $this->get('/admin/lists/addons')->assertOk()->assertDontSee('VAT');
        $this->send('categories/10/save', ['taxed' => 1, 'tax_5' => 1, 'tax_6' => 1])->assertOk();
        $had = DB::table('taxables')->get();
        $this->assertEquals([['App\Models\Category', 10, 3, 5]], $had->map(fn ($t) => [$t->taxable_type, $t->taxable_id, $t->system_tax_setup_id, $t->tax_id])->all());
        $this->send('categories/10/save', ['en' => 'Clothes'])->assertOk(); // not asked, not changed
        $this->assertSame(1, DB::table('taxables')->count());
        $this->send('categories/10/save', ['taxed' => 1])->assertOk();
        $this->assertSame(0, DB::table('taxables')->count());
    }

    // ------------------------------------------------------------------ files

    public function test_the_file_can_be_sent_back(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'wl');
        file_put_contents($path, $this->get('/admin/lists/categories/file')->assertOk()->streamedContent());
        $before = DB::table('categories')->orderBy('id')->get(['id', 'name', 'parent_id', 'status', 'store_id', 'module_id'])->all();
        $this->send('categories/upload?kind=1', ['file' => new UploadedFile($path, 'back.xlsx', null, null, true)])->assertOk()->assertJsonPath('message', __('admin.word_file_done', ['added' => 0, 'changed' => 3]));
        $this->assertEquals($before, DB::table('categories')->orderBy('id')->get(['id', 'name', 'parent_id', 'status', 'store_id', 'module_id'])->all());

        // The old pages' file, with one more line.
        $this->send('categories/upload?kind=1', ['file' => $this->sheet(['Id', 'Name', 'Image', 'ParentId', 'Position', 'Priority', 'Status'], [[11, 'Shirts', 'x.png', 10, 4, 2, 'inactive'], ['', 'Socks', 'socks.png', 10, 7, 0, 'active'], ['', 'Bags', 'bags.png', 0, 0, 1, 'active']])])->assertOk();
        $this->assertEquals([0, 2], [DB::table('categories')->find(11)->status, DB::table('categories')->find(11)->priority]);
        $socks = DB::table('categories')->where('name', 'Socks')->first();
        $this->assertEquals([10, 1, 1, 'socks.png'], [$socks->parent_id, $socks->position, $socks->module_id, $socks->image]);
    }

    public function test_a_file_with_mistakes_changes_nothing_and_names_the_lines(): void
    {
        $said = $this->send('addons/upload', ['file' => $this->sheet(['Id', 'Name', 'Price', 'StoreId', 'Status'], [['', 'Olives', 4, 2, 'active'], ['', '', 4, 2, 'active'], ['', 'Corn', -1, 2, 'active'], [77, 'Who', 1, 2, 'active']])])->assertStatus(422)->json('message');
        foreach (['3', '4', '5', '77'] as $number) {
            $this->assertStringContainsString($number, $said);
        }
        $this->assertSame(2, DB::table('add_ons')->count());
        $this->send('addons/upload', ['file' => $this->sheet(['Something'], [['x']])])->assertStatus(422);
        $this->send('addons/upload', ['file' => $this->sheet(['Id', 'Name', 'Price', 'StoreId'], [])])->assertStatus(422);
        $this->send('addons/upload', ['file' => UploadedFile::fake()->create('a.pdf', 5)])->assertStatus(422);
        $this->send('addons/upload', ['file' => UploadedFile::fake()->createWithContent('a.xlsx', 'not a sheet')])->assertStatus(422);
        $this->send('addons/upload')->assertStatus(422);
        $this->send('units/upload')->assertNotFound();
        $this->send('addons/upload', ['file' => $this->sheet(['Id', 'Name', 'Name Arabic', 'Price', 'Store Id', 'Group Id', 'Status'], [['', 'Olives', 'زيتون', 4.5, 2, 1, 'active'], [1, 'Tomato', '', 6, 2, '', 'inactive']])])->assertOk();
        $this->assertEquals(['Tomato', 6, null, 0], array_values((array) DB::table('add_ons')->where('id', 1)->first(['name', 'price', 'addon_category_id', 'status'])));
    }
}
