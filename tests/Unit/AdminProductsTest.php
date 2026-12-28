<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\Item;
use App\Models\Store;
use App\Models\TempProduct;
use App\Models\Vendor;
use App\Services\AdminPanel\Frame;
use App\Services\ItemApproval;
use App\Support\AdminMenu;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Products in the admin (AD-5): the list of all stores, one store's own pages worked on by Waddy, and approvals. Item 1 is store 1's, item 2 store 2's. */
class AdminProductsTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'attributes' => 'name', 'common_conditions' => 'name', 'brands' => 'name', 'system_tax_setups' => 'is_active tax_payer is_default tax_type', 'currencies' => 'currency_code currency_symbol', 'addon_categories' => 'name status',
        'orders' => 'store_id order_status order_type user_id delivery_man_id schedule_at scheduled', 'order_details' => 'order_id item_id quantity', 'users' => 'f_name l_name image phone', 'refunds' => 'order_id refund_status', 'offline_payments' => 'order_id status',
        'catalog_products' => 'barcode name description image image_storage images module_id unit_id category_id category_ids status size_value last_propagated_at',
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'module_zone' => 'module_id zone_id',
        'store_news' => 'store_id kind about_id words', 'user_notifications' => 'data user_id vendor_id delivery_man_id status', 'store_notification_settings' => 'store_id key push_notification_status mail_status title sub_title module_type',
        'store_documents' => 'store_id type status', 'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at', 'messages' => 'conversation_id message sender_id',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_12_31_000002_create_store_tip_tables.php'))->up();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        foreach (['is_ramadan_featured', 'catalog_linked_at', 'order_count'] as $column) {
            Schema::hasColumn('items', $column) || Schema::table('items', fn ($t) => $t->string($column)->nullable());
        }
        foreach (['description', 'slug', 'veg', 'recommended', 'organic', 'is_halal', 'stock', 'maximum_cart_quantity', 'available_time_starts', 'available_time_ends', 'basic', 'common_condition_id', 'brand_id', 'note', 'is_ramadan_featured'] as $column) {
            Schema::hasColumn('temp_products', $column) || Schema::table('temp_products', fn ($t) => $t->string($column)->nullable());
        }
        Schema::table('zones', fn ($t) => $t->string('display_name')->nullable());
        Schema::table('modules', fn ($t) => $t->string('variant')->nullable());
        DB::table('temp_products')->delete();
        DB::table('zones')->insert(['id' => 2, 'name' => 'Far', 'status' => 1]);
        DB::table('modules')->insert(['id' => 2, 'module_name' => 'Restaurants', 'module_type' => 'food', 'status' => 1]);
        // A plan without room and a store that may not touch its products: neither is Waddy's limit.
        DB::table('stores')->where('id', 1)->update(['item_section' => 0]);
        DB::table('stores')->where('id', 2)->update(['zone_id' => 2, 'store_business_model' => 'commission']);
        DB::table('store_configs')->insert(['store_id' => 1, 'minimum_stock_for_warning' => 3]);
        DB::table('attributes')->insert([['id' => 3, 'name' => 'Colour'], ['id' => 5, 'name' => 'Size']]);
        DB::table('categories')->insert([
            ['id' => 10, 'name' => 'Clothes', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => null], ['id' => 11, 'name' => 'Shirts', 'parent_id' => 10, 'module_id' => 1, 'status' => 1, 'store_id' => null],
            ['id' => 30, 'name' => 'Theirs', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => 2],
        ]);
        DB::table('items')->update(['category_id' => 11, 'category_ids' => json_encode([['id' => '10', 'position' => 1], ['id' => '11', 'position' => 2]]), 'image' => 'one.png']);
        Storage::disk('public')->put('product/one.png', 'the old photo');
        foreach ([1 => [null, null], 2 => [['item'], null], 3 => [['store'], null], 4 => [['item'], 1]] as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'l_name' => 'X', 'email' => "a$id@x.test", 'phone' => "0100000000$id", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        foreach (['store_product_approve', 'store_product_reject'] as $key) {
            DB::table('notification_settings')->insert(['type' => 'store', 'key' => $key, 'push_notification_status' => 'active', 'mail_status' => 'inactive']);
            foreach ([1, 2] as $store) {
                DB::table('store_notification_settings')->insert(['store_id' => $store, 'key' => $key, 'push_notification_status' => 'active']);
            }
        }
        Http::fake(['*' => Http::response('')]);
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        Model::clearBootedModels();
        $this->as(1);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function as(int $id): self
    {
        auth('admin')->forgetUser();
        $this->actingAs(Admin::withoutGlobalScopes()->find($id), 'admin')->withHeaders(['Sec-Fetch-Site' => 'same-origin']);

        return $this;
    }

    private function item(int $id = 1): object
    {
        return DB::table('items')->find($id);
    }

    private function add(int $id, array $with): void
    {
        DB::table('items')->insert($with + ['id' => $id, 'name' => "P$id", 'slug' => "p$id"] + (array) $this->item());
    }

    /** What the list shows, by number. */
    private function shown(string $query = ''): array
    {
        return $this->get("/admin/products$query")->assertOk()->viewData('rows')->pluck('id')->all();
    }

    private function menu(int $store, string $method, string $path, array $with = [])
    {
        return $this->json($method, "/admin/products/store/$store/menu/$path", $with);
    }

    private function form(int $store, array $input, ?int $id = null, bool $photo = false)
    {
        foreach (['choices', 'variants', 'options'] as $list) {
            $input[$list] = json_encode($input[$list] ?? []);
        }

        return $this->post("/admin/products/store/$store/form" . ($id ? "/$id" : ''), $input + ($photo ? ['image' => UploadedFile::fake()->image('a.jpg', 60, 60)] : []), ['Accept' => 'application/json']);
    }

    private function asksFirst(): void
    {
        DB::table('business_settings')->where('key', 'product_approval')->update(['value' => '1']);
        DB::table('business_settings')->updateOrInsert(['key' => 'product_approval_datas'], ['value' => json_encode(['Add_new_product' => 1, 'Update_anything_in_product_details' => 1, 'Update_product_price' => 1, 'Update_product_variation' => 1])]);
    }

    /** The store wants this of its product. */
    private function wants(int $item, array $what): int
    {
        return ItemApproval::waitingCopy((object) ($what + (array) $this->item($item)));
    }

    private function decide(array $ids, bool $yes, array $more = [])
    {
        return $this->postJson('/admin/products/approvals', ['ids' => $ids, 'yes' => (int) $yes] + $more);
    }

    private function waiting(): int
    {
        return Frame::counts()['approvals'];
    }

    // ---------------------------------------------------------------- the list

    public function test_the_list_has_all_stores_and_its_filters(): void
    {
        $this->add(3, ['name' => 'Blue milk', 'stock' => 2, 'barcode' => '6221234567890']);
        $this->add(4, ['stock' => 0]);
        $this->add(5, ['status' => 0, 'image' => null]);
        $this->add(6, ['module_id' => 2, 'stock' => 0, 'store_id' => 2]);
        $this->add(7, ['is_approved' => 0]);
        DB::table('translations')->insert(['translationable_type' => Item::class, 'translationable_id' => 4, 'locale' => 'ar', 'key' => 'name', 'value' => 'لبن بارد']);

        $page = $this->get('/admin/products')->assertOk()->assertSee('Blue milk')->assertDontSee('jquery', false);
        $this->assertSame(['all' => 6, 'low' => 3, 'ran_out' => 1, 'hidden' => 1, 'no_photo' => 1], $page->viewData('counts'), 'food does not count its stock');
        $this->assertSame([[6, 5, 4, 3, 2, 1], [4], [5], [5]], [$this->shown(), $this->shown('?show=ran_out'), $this->shown('?show=hidden'), $this->shown('?show=no_photo')]);
        $this->assertSame([[6], [6, 2], [3], [4], [2], [3]], [$this->shown('?kind=food'), $this->shown('?zone=2'), $this->shown('?q=milk%20blue'), $this->shown('?q=' . urlencode('لبن')), $this->shown('?q=2'), $this->shown('?q=6221234567890')]);
        $this->assertSame([], $this->shown('?q=%25'));
        $this->get('/admin/products?store_id=2')->assertRedirect('/admin/products/store/2');
        foreach (['?show[]=x&kind=zzz&zone=abc&q[]=1&sort=9&page=0', '?page=99'] as $odd) {
            $this->get("/admin/products$odd")->assertOk();
        }
    }

    public function test_the_list_is_a_file_too(): void
    {
        $file = $this->get('/admin/products/file?q=I2')->assertOk();
        $this->assertStringContainsString('products-', (string) $file->headers->get('content-disposition'));
    }

    // ------------------------------------------------------------- one store's

    public function test_one_stores_pages_open_in_the_admin(): void
    {
        foreach (['', '/stock-count', '/add-new', '/edit/1', '/view/1'] as $page) {
            $this->get("/admin/products/store/1$page")->assertOk()->assertSee('ap-for', false)->assertDontSee('/vendor-panel/', false)->assertDontSee('\\/vendor-panel\\/', false)->assertDontSee('jquery', false);
        }
        foreach (['/edit/2', '/view/2'] as $page) {
            $this->get("/admin/products/store/1$page")->assertNotFound();
        }
        $this->get('/admin/products/store/9')->assertNotFound();
        $this->assertSame([1], array_column($this->menu(1, 'GET', 'items')->assertOk()->json('items'), 'id'));
        $this->get('/admin/products/open/2')->assertRedirect('/admin/products/store/2/view/2');
    }

    public function test_waddys_changes_work_at_once(): void
    {
        $this->asksFirst();
        $this->menu(1, 'PUT', 'price', ['id' => 1, 'price' => 61.5])->assertOk()->assertJson(['price' => 61.5, 'waiting' => false]);
        $this->menu(1, 'PUT', 'stock', ['counts' => [['id' => 1, 'stock' => 12]]])->assertOk();
        $this->menu(1, 'PUT', 'status', ['ids' => [1], 'status' => false, 'for' => 'manual'])->assertOk();
        $this->assertEquals([61.5, 12, 0], [$this->item()->price, $this->item()->stock, $this->item()->status]);
        $this->menu(1, 'PUT', 'price', ['id' => 2, 'price' => 1])->assertStatus(422);
        $this->menu(1, 'PUT', 'stock', ['counts' => [['id' => 2, 'stock' => 1]]]);
        $this->assertEquals([50, 7], [$this->item(2)->price, $this->item(2)->stock]);

        $new = $this->form(1, ['name' => 'Shirt', 'category_id' => 11, 'price' => 100, 'stock' => 4], null, true)->assertOk()->assertJson(['waiting' => false])->json('id');
        $this->assertEquals([1, 'Shirt'], [$this->item($new)->store_id, $this->item($new)->name]);
        $this->assertNotEquals('0', $this->item($new)->is_approved);
        $this->form(1, ['name' => 'Better', 'category_id' => 11, 'price' => 70, 'stock' => 4], 1)->assertOk()->assertJson(['waiting' => false]);
        $this->assertSame('Better', $this->item()->name);
        $this->form(1, ['name' => 'Taken', 'category_id' => 11, 'price' => 70, 'stock' => 4], 2)->assertNotFound();
        $this->assertSame([0, 'I2'], [DB::table('temp_products')->count(), $this->item(2)->name]);

        $this->deleteJson('/admin/products/store/1/delete/2');
        $this->assertNotNull($this->item(2));
        $this->deleteJson('/admin/products/store/1/delete/1');
        $this->assertNull(DB::table('items')->find(1));
    }

    public function test_the_store_itself_still_asks_first(): void
    {
        $this->asksFirst();
        DB::table('stores')->where('id', 1)->update(['item_section' => 1, 'store_business_model' => 'commission']);
        $this->actingAs(Vendor::find(1), 'vendor');
        $this->putJson('/vendor-panel/item/menu/price', ['id' => 1, 'price' => 61.5])->assertOk()->assertJson(['waiting' => true]);
        $this->assertEquals(50, $this->item()->price);
    }

    public function test_a_product_is_copied_to_another_store(): void
    {
        $this->get('/admin/products/pick?for=copy&item=1')->assertOk()->assertSee('S2')->assertDontSee('store/1/edit', false)->assertSee('store/2/edit/1?product_gellary=1', false);
        $this->get('/admin/products/pick?for=copy&item=99')->assertNotFound();
        $this->get('/admin/products/pick?for=new&q=S1')->assertOk()->assertSee('store/1/add-new', false)->assertDontSee('store/2/add-new', false);
        $this->get('/admin/products/store/2/edit/1?product_gellary=1')->assertOk()->assertSee('I1');
    }

    // --------------------------------------------------------------- approvals

    public function test_a_change_is_shown_beside_what_it_is_now(): void
    {
        $copy = $this->wants(1, ['name' => 'I1 large', 'price' => 65]);
        $page = $this->get('/admin/products/approvals')->assertOk()->assertSee('I1 large')->assertDontSee('jquery', false);
        $this->assertCount(2, $page->viewData('detail')['rows'], 'only what differs');
        $this->assertFalse($page->viewData('detail')['new']);
        $this->assertFalse($page->viewData('detail')['photosDiffer']);
        $this->assertSame(1, $this->as(2)->waiting());
        $this->as(1)->get("/admin/products/store/1/edit/1")->assertOk();

        $this->decide([$copy], true)->assertOk();
        $this->assertEquals(['I1 large', 65, 7], [$this->item()->name, $this->item()->price, $this->item()->stock]);
        $this->assertSame(0, DB::table('temp_products')->count());
        $this->assertSame(['approved'], DB::table('store_news')->pluck('kind')->all());
        $this->decide([$copy], true)->assertStatus(422)->assertJson(['message' => __('admin.item_already')]);
    }

    public function test_approving_keeps_the_names_of_both_languages(): void
    {
        $copy = $this->wants(1, ['price' => 65]);
        DB::table('translations')->insert(['translationable_type' => TempProduct::class, 'translationable_id' => $copy, 'locale' => 'ar', 'key' => 'name', 'value' => 'قميص']);
        $this->withSession(['local' => 'ar']);
        $this->get('/admin/products/approvals')->assertOk()->assertSee('قميص');
        $this->decide([$copy], true)->assertOk();
        $this->assertSame(['I1', 'قميص'], [$this->item()->name, DB::table('translations')->where(['translationable_type' => Item::class, 'translationable_id' => 1, 'key' => 'name'])->value('value')]);
    }

    public function test_a_new_product_is_refused_with_a_reason_the_store_reads(): void
    {
        DB::table('items')->where('id', 1)->update(['is_approved' => 0]);
        $copy = $this->wants(1, []);
        $this->assertTrue($this->get('/admin/products/approvals')->assertOk()->viewData('detail')['new']);
        $this->decide([$copy], false)->assertStatus(422);
        $this->decide([$copy], false, ['reason' => 'photo'])->assertOk();
        $row = DB::table('temp_products')->find($copy);
        $this->assertEquals(1, $row->is_rejected);
        $this->assertStringContainsString(__('admin.itemno_photo', [], 'ar'), $row->note);
        $this->assertStringContainsString(__('admin.itemno_photo', [], 'en'), $row->note);
        $this->assertEquals(0, $this->item()->is_approved);
        $this->get('/admin/products/approvals')->assertOk()->assertSee(__('admin.items_none_waiting'));
        $this->get('/admin/products/approvals?show=refused')->assertOk()->assertSee($row->note);
        $this->decide([$copy], true)->assertStatus(422);
    }

    public function test_many_of_one_store_are_approved_with_one_message(): void
    {
        $this->add(3, []);
        $ids = [$this->wants(1, ['price' => 65]), $this->wants(3, ['price' => 66])];
        $other = $this->wants(2, ['price' => 67]);
        $this->get('/admin/products/approvals')->assertOk()->assertDontSee(trans_choice('admin.items_yes_all', 2, ['count' => 2]))->assertSee('approvals?store=1', false);
        $this->get('/admin/products/approvals?store=1')->assertOk()->assertSee(trans_choice('admin.items_yes_all', 2, ['count' => 2]));
        $this->decide($ids, true, ['store' => 1])->assertOk()->assertJson(['message' => trans_choice('admin.item_yes_many', 2, ['count' => 2])]);
        $this->assertEquals([65, 66, 50], [$this->item()->price, $this->item(3)->price, $this->item(2)->price]);
        $this->assertSame([$other], DB::table('temp_products')->pluck('id')->all());
        $news = DB::table('store_news')->get();
        $this->assertCount(1, $news);
        $this->assertStringContainsString('2', json_decode($news[0]->words, true)['en']['text']);
    }

    // ------------------------------------------------------------ who may what

    public function test_only_people_of_products_and_of_the_zone(): void
    {
        $other = $this->wants(2, ['price' => 67]);
        $this->as(3);
        foreach (['', '/pick', '/approvals', '/file', '/store/1', '/store/1/edit/1', '/open/1'] as $page) {
            $this->get("/admin/products$page")->assertRedirect();
        }
        $this->menu(1, 'PUT', 'price', ['id' => 1, 'price' => 1])->assertStatus(403);
        $this->as(4);
        $this->assertSame([1], $this->shown());
        $this->assertSame([], $this->shown('?zone=2'));
        $this->get('/admin/products/pick')->assertOk()->assertDontSee('store/2', false);
        foreach (['/store/2', '/store/2/view/2', '/open/2', '/pick?for=copy&item=2'] as $page) {
            $this->get("/admin/products$page")->assertNotFound();
        }
        $this->menu(2, 'PUT', 'price', ['id' => 2, 'price' => 1])->assertNotFound();
        $this->get('/admin/products/approvals')->assertOk()->assertSee(__('admin.items_none_waiting'));
        $this->decide([$other], true)->assertStatus(422);
        $this->assertEquals(50, $this->item(2)->price);
        // Nobody works on a store by being signed in as something else.
        auth('admin')->logout();
        $this->actingAs(Vendor::find(1), 'vendor');
        $this->assertNotSame(200, $this->putJson('/admin/products/store/2/menu/price', ['id' => 2, 'price' => 1])->status());
        $this->assertEquals(50, $this->item(2)->price);
    }

    public function test_the_pages_speak_arabic_and_are_in_the_menu(): void
    {
        $this->wants(1, ['price' => 65]);
        $this->withSession(['local' => 'ar']);
        foreach (['', '/pick', '/pick?for=copy&item=1', '/approvals', '/store/1', '/store/1/add-new', '/store/1/edit/1', '/store/1/view/1'] as $page) {
            $html = $this->get("/admin/products$page")->assertOk()->getContent();
            $this->assertStringContainsString('lang="ar"', $html);
            $this->assertDoesNotMatchRegularExpression('/\b(admin|panel)\.[a-z]+_[a-z_]+\b(?!\.)/', preg_replace('/<script.*?<\/script>|<[^>]*>/s', ' ', $html), "a missing text on $page");
        }
        $this->assertArrayHasKey('products', AdminMenu::entries());
    }

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        foreach (['item/add-new' => '/pick?for=new', 'item/view/1' => '/store/1/view/1', 'item/edit/1' => '/store/1/view/1', 'transactions/item/view/1' => '/store/1/view/1', 'item/new/item/list' => '/approvals', 'item/requested/item/view/1' => '/approvals',
            'item/product-gallery' => '/pick', 'panel/products' => '', 'report/stock-report' => '?show=low', 'transactions/report/low-stock-report' => '?show=low', 'item/list?store_id=1' => '/store/1'] as $old => $new) {
            $this->get("/admin/$old")->assertRedirect("/admin/products$new");
        }
        $this->get('/admin/item/list')->assertOk();
    }
}
