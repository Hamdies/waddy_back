<?php

namespace Tests\Unit;

use App\Jobs\ProcessItemImport;
use App\Jobs\ProcessStoreFeedFile;
use App\Models\Admin;
use App\Models\ItemImport;
use App\Models\Vendor;
use App\Services\ItemImportService;
use App\Support\AdminMenu;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** The catalogue, price and stock files, and a product file for one store in the admin (AD-5). Stores 1 (zone 1) and 3 are groceries, store 2 a restaurant in zone 2. */
class AdminCatalogTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'attributes' => 'name', 'units' => 'unit', 'system_tax_setups' => 'is_active tax_payer is_default tax_type', 'currencies' => 'currency_code currency_symbol', 'module_zone' => 'module_id zone_id', 'items' => 'catalog_linked_at slug description image images choice_options',
        'catalog_products' => 'barcode name description image image_storage images module_id brand_id unit_id category_id category_ids status size_value last_propagated_at',
        'cuisines' => 'name', 'cuisine_store' => 'cuisine_id store_id', 'orders' => 'store_id order_status', 'refunds' => 'order_status refund_status', 'offline_payments' => 'order_id status', 'store_documents' => 'store_id type status', 'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at', 'messages' => 'conversation_id message sender_id',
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
        Schema::dropIfExists('store_feed_products');
        Schema::dropIfExists('store_feeds');
        (require database_path('migrations/2026_12_24_000001_create_store_feeds_tables.php'))->up();
        // The migration itself also asks MySQL for its indexes.
        foreach (['item_imports' => 'store_id action original_name path status message finished_at total', 'item_import_problems' => 'item_import_id line product reason value'] as $table => $columns) {
            Schema::create($table, function ($t) use ($table, $columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                foreach ($table === 'item_imports' ? ['handled', 'added', 'updated', 'unchanged', 'for_approval', 'skipped'] : [] as $count) {
                    $t->integer($count)->default(0);
                }
                $t->timestamps();
            });
        }
        (require database_path('migrations/2027_01_02_000001_add_by_admin_to_item_imports.php'))->up();
        Schema::hasColumn('modules', 'variant') || Schema::table('modules', fn ($t) => $t->string('variant')->nullable());
        Schema::hasColumn('zones', 'display_name') || Schema::table('zones', fn ($t) => $t->string('display_name')->nullable());
        DB::table('zones')->insert(['id' => 2, 'name' => 'Far', 'status' => 1]);
        DB::table('modules')->insert(['id' => 2, 'module_name' => 'Restaurants', 'module_type' => 'food', 'status' => 1]);
        DB::table('modules')->where('id', 1)->update(['module_type' => 'grocery']);
        DB::table('stores')->where('id', 2)->update(['zone_id' => 2, 'module_id' => 2]);
        DB::table('stores')->insert(['id' => 3, 'module_id' => 1, 'zone_id' => 2, 'name' => 'Third'] + (array) DB::table('stores')->find(1, ['vendor_id', 'status']));
        DB::table('stores')->where('id', 1)->update(['item_section' => 0]);
        DB::table('categories')->delete();
        DB::table('categories')->insert([
            ['id' => 10, 'name' => 'Drinks', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => null], ['id' => 11, 'name' => 'Water', 'parent_id' => 10, 'module_id' => 1, 'status' => 1, 'store_id' => null],
            ['id' => 20, 'name' => 'Pizza', 'parent_id' => 0, 'module_id' => 2, 'status' => 1, 'store_id' => null], ['id' => 30, 'name' => 'Its own', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => 1],
        ]);
        DB::table('units')->insertOrIgnore([['id' => 1, 'unit' => 'kg'], ['id' => 2, 'unit' => 'piece']]);
        DB::table('catalog_products')->insert([
            ['id' => 50, 'name' => 'Spring Water 1.5L', 'barcode' => '6221000000501', 'module_id' => 1, 'category_id' => 11, 'category_ids' => '[]', 'images' => '[]', 'status' => 1, 'last_propagated_at' => now(), 'updated_at' => now()],
            ['id' => 51, 'name' => 'Spring Water 1.5 litre', 'barcode' => null, 'module_id' => 1, 'category_id' => 11, 'category_ids' => '[]', 'images' => '[]', 'status' => 1, 'last_propagated_at' => now(), 'updated_at' => now()],
            ['id' => 52, 'name' => 'Cola', 'barcode' => null, 'module_id' => 1, 'category_id' => 10, 'category_ids' => '[]', 'images' => '[]', 'status' => 0, 'last_propagated_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('translations')->insert(['translationable_type' => 'App\Models\CatalogProduct', 'translationable_id' => 50, 'locale' => 'ar', 'key' => 'name', 'value' => 'مياه الينبوع']);
        foreach ([1 => [null, null], 2 => [['item'], null], 3 => [['store'], null], 4 => [['item'], 1]] as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'l_name' => 'X', 'email' => "a$id@x.test", 'phone' => "0100000000$id", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        Http::fake(['*' => Http::response('')]);
        Storage::fake('local');
        Bus::fake([ProcessItemImport::class, ProcessStoreFeedFile::class]);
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

        return $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    private const SAID = ['name' => ['en' => 'Sparkling Water', 'ar' => 'مياه فوارة'], 'description' => ['en' => 'Cold', 'ar' => ''], 'category_id' => 11, 'unit_id' => 2, 'barcode' => '6221000000999', 'status' => 1];

    public function test_the_catalogue_is_searched_by_every_word_barcode_and_arabic(): void
    {
        $this->get('/admin/item/catalog')->assertOk()->assertSee('Spring Water 1.5L')->assertSee('Cola')->assertDontSee('messages.')->assertDontSee('admin.cat');
        $this->get('/admin/item/catalog?q=litre+water')->assertSee('Spring Water 1.5 litre')->assertDontSee('Spring Water 1.5L');
        $this->get('/admin/item/catalog?q=6221000000501')->assertSee('Spring Water 1.5L')->assertDontSee('litre');
        $this->withSession(['local' => 'ar'])->get('/admin/item/catalog?q=' . urlencode('الينبوع'))->assertOk()->assertSee('lang="ar"', false)->assertSee('مياه الينبوع')->assertDontSee('Cola');
    }

    public function test_a_kind_without_a_catalogue_in_the_session_changes_nothing(): void
    {
        $this->withSession(['current_module' => 2])->get('/admin/item/catalog')->assertOk()->assertSee('Cola');
        $this->withSession(['current_module' => 2])->get('/admin/item/catalog/50')->assertOk()->assertSee('6221000000501');
        $this->withSession(['current_module' => 2])->postJson('/admin/item/catalog', self::SAID)->assertOk();
        $this->assertSame('1', (string) DB::table('catalog_products')->where('barcode', '6221000000999')->value('module_id'));
    }

    public function test_a_product_is_made_with_both_languages(): void
    {
        $answer = $this->postJson('/admin/item/catalog', self::SAID)->assertOk();
        $row = DB::table('catalog_products')->where('barcode', '6221000000999')->first();
        $this->assertStringEndsWith("/admin/item/catalog/$row->id", $answer['to']);
        $this->assertSame(['Sparkling Water', 'Cold', '11', '2'], [$row->name, $row->description, (string) $row->category_id, (string) $row->unit_id]);
        $this->assertSame([['id' => '10', 'position' => 1], ['id' => '11', 'position' => 2]], json_decode($row->category_ids, true));
        $this->assertSame('مياه فوارة', DB::table('translations')->where(['translationable_type' => 'App\Models\CatalogProduct', 'translationable_id' => $row->id, 'key' => 'name', 'locale' => 'ar'])->value('value'));
        foreach (['en', 'ar'] as $language) {
            $this->withSession(['local' => $language])->get("/admin/item/catalog/$row->id")->assertOk()->assertSee('Sparkling Water')->assertSee('مياه فوارة')->assertDontSee('admin.cat')->assertDontSee('messages.');
            $this->withSession(['local' => $language])->get('/admin/item/catalog/create')->assertOk()->assertDontSee('admin.cat');
        }
    }

    public function test_what_is_missing_is_said_in_words(): void
    {
        $before = DB::table('catalog_products')->count();
        foreach ([['name' => ['en' => '', 'ar' => '']], ['category_id' => ''], ['category_id' => 20], ['category_id' => 30], ['barcode' => '6221000000501'], ['image' => UploadedFile::fake()->create('a.pdf', 5)]] as $wrong) {
            $this->postJson('/admin/item/catalog', $wrong + self::SAID)->assertStatus(422)->assertJsonStructure(['message']);
        }
        $this->postJson('/admin/item/catalog', ['barcode' => '٦٢٢١٠٠٠٠٠٠٥٠١'] + self::SAID)->assertStatus(422); // the same one in Arabic digits
        $this->get('/admin/item/catalog?q=' . urlencode('٦٢٢١٠٠٠٠٠٠٥٠١'))->assertOk()->assertSee('Spring Water 1.5L');
        $this->postJson('/admin/item/catalog', ['name' => ['en' => '', 'ar' => 'عربي فقط'], 'barcode' => ''] + self::SAID)->assertOk();
        $this->assertSame($before + 1, DB::table('catalog_products')->count());
        $this->assertSame('عربي فقط', DB::table('catalog_products')->latest('id')->value('name'));
    }

    public function test_stores_with_a_price_get_the_product_and_later_changes(): void
    {
        $this->postJson('/admin/item/catalog/50/listings', ['stores' => [1 => ['price' => '', 'stock' => 5], 3 => ['price' => '']]])->assertStatus(422);
        $this->postJson('/admin/item/catalog/50/listings', ['stores' => [1 => ['price' => 'abc']]])->assertStatus(422);
        $this->postJson('/admin/item/catalog/50/listings', ['stores' => [1 => ['price' => '12.5', 'stock' => '7'], 3 => ['price' => ''], 2 => ['price' => '9']]])->assertOk();
        $item = DB::table('items')->where('catalog_product_id', 50)->get();
        $this->assertCount(1, $item); // store 2 is a restaurant, store 3 has no price
        $this->assertSame([1, 12.5, 7], [(int) $item[0]->store_id, (float) $item[0]->price, (int) $item[0]->stock]);
        $this->get('/admin/item/catalog/50')->assertOk()->assertSee("/admin/products/open/{$item[0]->id}")->assertSee('stores[3][price]', false)->assertDontSee('stores[1][price]', false)->assertDontSee('stores[2][price]', false);

        $this->postJson('/admin/item/catalog/50', ['barcode' => '6221000000501'] + self::SAID)->assertOk();
        $this->assertSame('Sparkling Water', DB::table('items')->where('id', $item[0]->id)->value('name'));
        $this->assertSame(12.5, (float) DB::table('items')->where('id', $item[0]->id)->value('price'));
    }

    public function test_photos_are_added_and_taken_away(): void
    {
        Storage::fake('public');
        $this->post('/admin/item/catalog/50', ['image' => UploadedFile::fake()->image('a.png'), 'images' => [UploadedFile::fake()->image('b.png'), UploadedFile::fake()->image('c.png')], 'barcode' => ''] + self::SAID, ['Accept' => 'application/json'])->assertOk();
        $row = DB::table('catalog_products')->find(50);
        $this->assertNotEmpty($row->image);
        $gallery = array_column(json_decode($row->images, true), 'img');
        $this->assertCount(2, $gallery);
        $this->postJson('/admin/item/catalog/50', ['remove_images' => [$gallery[0]]] + self::SAID)->assertOk();
        $after = DB::table('catalog_products')->find(50);
        $this->assertSame([$gallery[1]], array_column(json_decode($after->images, true), 'img'));
        $this->assertSame($row->image, $after->image);
    }

    public function test_a_duplicate_is_found_shown_and_merged(): void
    {
        $this->postJson('/admin/item/catalog/51/listings', ['stores' => [3 => ['price' => '11']]])->assertOk();
        $this->get('/admin/item/catalog/50/merge')->assertOk()->assertSee('1.5 litre')->assertDontSee('Cola');
        $this->get('/admin/item/catalog/50/merge?q=cola')->assertOk()->assertSee('Cola')->assertDontSee('1.5 litre');
        $this->get('/admin/item/catalog/50/merge?duplicate=51')->assertOk()->assertSee('Third')->assertSee('data-ask', false)->assertDontSee('messages.');
        $this->postJson('/admin/item/catalog/50/merge', ['duplicate' => 50])->assertStatus(422);
        $this->assertNotNull(DB::table('catalog_products')->find(51));

        $this->assertStringEndsWith('/admin/item/catalog/50', $this->postJson('/admin/item/catalog/50/merge', ['duplicate' => 51])->assertOk()['to']);
        $this->assertNull(DB::table('catalog_products')->find(51));
        $moved = DB::table('items')->where('store_id', 3)->first();
        $this->assertSame([50, 11.0, 'Spring Water 1.5L'], [(int) $moved->catalog_product_id, (float) $moved->price, $moved->name]);
    }

    public function test_price_files_have_rules_and_are_tested_first(): void
    {
        $this->get('/admin/item/feeds')->assertOk()->assertDontSee('messages.');
        $this->postJson('/admin/item/feeds', ['store_id' => 2])->assertStatus(404); // a restaurant
        $to = $this->postJson('/admin/item/feeds', ['store_id' => 1])->assertOk()['to'];
        $this->postJson('/admin/item/feeds', ['store_id' => 1])->assertStatus(422);
        $this->assertStringEndsWith('/admin/item/feeds/1', $to);
        $rules = ['mode' => 'live', 'stock_type' => 'quantity', 'yes_stock' => 20, 'stock_buffer' => 2, 'till_timing' => 'pickup', 'max_price_change' => 40, 'external_store_no' => '104', 'is_full_list' => 1];
        $this->postJson('/admin/item/feeds/1', $rules)->assertStatus(422);
        $wrong = $this->withSession(['local' => 'ar'])->postJson('/admin/item/feeds/1', ['yes_stock' => ''] + $rules)->assertStatus(422)['message'];
        $this->assertStringNotContainsString('yes stock', $wrong);
        $this->postJson('/admin/item/feeds/1', ['mode' => 'test'] + $rules)->assertOk();

        $this->post('/admin/item/feeds/1/upload', ['file' => UploadedFile::fake()->create('a.pdf', 5)], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post('/admin/item/feeds/1/upload', ['file' => UploadedFile::fake()->createWithContent('a.csv', "Barcode\n1")], ['Accept' => 'application/json'])->assertOk();
        Bus::assertDispatched(ProcessStoreFeedFile::class);
        $this->get('/admin/item/feeds/1/files/1')->assertOk()->assertSee('location.reload', false);
        $this->postJson('/admin/item/feeds/1/files/1/rerun')->assertStatus(422); // still waits
        DB::table('store_feed_files')->update(['status' => 'tested', 'counts' => json_encode(['rows' => 3, 'changed' => 1, 'price_held' => 1]), 'report' => json_encode([
            'held' => [['name' => 'Held one', 'from' => 10, 'to' => 90, 'percent' => 800]], 'issues' => [['line' => 4, 'barcode' => '12', 'name' => 'Odd one', 'reason' => 'No price']],
            'changes' => [['name' => 'Changed one', 'before' => ['price' => 10, 'discount' => 0, 'discount_type' => 'percent', 'stock' => 4], 'update' => ['price' => 12]]]])]);
        foreach (['en', 'ar'] as $language) {
            $this->withSession(['local' => $language])->get('/admin/item/feeds/1/files/1')->assertOk()->assertSee('Held one')->assertSee('Odd one')->assertSee('Changed one')->assertDontSee('location.reload', false)->assertDontSee('messages.');
            $this->withSession(['local' => $language])->get('/admin/item/feeds/1')->assertOk()->assertDontSee('messages.');
        }
        $this->postJson('/admin/item/feeds/1', $rules)->assertOk();
        $this->assertSame('live', DB::table('store_feeds')->value('mode'));
        $this->postJson('/admin/item/feeds/1/files/1/rerun', ['force' => 1])->assertOk();
        $this->assertSame('queued', DB::table('store_feed_files')->value('status'));
    }

    public function test_a_barcode_is_matched_only_with_the_stores_own_product(): void
    {
        $this->postJson('/admin/item/feeds', ['store_id' => 1])->assertOk();
        DB::table('store_feed_products')->insert([['id' => 1, 'store_feed_id' => 1, 'barcode' => '1', 'name' => 'Some water'], ['id' => 2, 'store_feed_id' => 1, 'barcode' => '2', 'name' => 'Other water']]);
        $this->get('/admin/item/feeds/1')->assertOk()->assertSee('Some water');
        $this->postJson('/admin/item/feeds/1/products/1', ['choice' => ''])->assertStatus(422);
        $this->postJson('/admin/item/feeds/1/products/1', ['item_id' => 2])->assertStatus(422); // store 2's
        $this->postJson('/admin/item/feeds/1/products/1', ['item_id' => 1])->assertOk();
        $this->postJson('/admin/item/feeds/1/products/2', ['choice' => 'item:1'])->assertStatus(422); // taken
        $this->postJson('/admin/item/feeds/1/products/2', ['choice' => 'ignore'])->assertOk();
        $this->get('/admin/item/feeds/1')->assertOk()->assertDontSee('Some water');
    }

    public function test_a_file_for_one_store_needs_no_approval(): void
    {
        DB::table('business_settings')->insert([['key' => 'product_approval', 'value' => 1], ['key' => 'product_approval_datas', 'value' => json_encode(['Add_new_product' => 1, 'Update_product_price' => 1])]]);
        $this->get('/admin/products/pick?for=upload')->assertOk()->assertSee('/admin/products/store/1/bulk-import');
        foreach (['en', 'ar'] as $language) {
            $this->withSession(['local' => $language])->get('/admin/products/store/1/bulk-import')->assertOk()->assertSee('ap-for', false)->assertSee('/admin/products/store/1/bulk-export')->assertSee('/admin/lists/categories')->assertDontSee('vendor-panel');
        }
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, "Name,CategoryId,Price,Stock\nFrom Waddy,11,15,3\n");
        $to = $this->post('/admin/products/store/1/bulk-import', ['button' => 'import', 'products_file' => new UploadedFile($path, 'p.csv', null, null, true)], ['Accept' => 'application/json'])->assertOk()['to'];
        $this->assertStringEndsWith('/admin/products/store/1/bulk-import/1', $to);
        $import = ItemImport::find(1);
        $this->assertSame(1, (int) $import->by_admin);
        $this->get($to)->assertOk()->assertSee('bulk-import\/1\/status', false)->assertDontSee('vendor-panel');
        $this->getJson("$to/status")->assertOk()->assertJson(['active' => true]);

        // The background run has no admin signed in.
        app('request')->attributes->remove('acting_store');
        auth('admin')->forgetUser();
        app(ItemImportService::class)->process($import);
        $item = DB::table('items')->where('name', 'From Waddy')->first();
        $this->assertSame([1, 1], [(int) $item->store_id, (int) $item->is_approved]);
        $this->assertSame(0, (int) DB::table('item_imports')->value('for_approval'));
        $this->assertSame(0, (int) DB::table('stores')->where('id', 1)->value('item_section')); // as it was
        @unlink(storage_path("app/item-imports/$import->path"));

        $this->as(1)->get('/admin/products/store/3/bulk-import/1')->assertStatus(404);
        $this->get('/admin/products/store/1/bulk-export')->assertOk()->assertDontSee('vendor-panel');
        $this->post('/admin/products/store/1/bulk-export', ['type' => 'all'])->assertOk();
    }

    public function test_rights_and_zones_hold(): void
    {
        $pages = ['/admin/item/catalog', '/admin/item/feeds', '/admin/products/store/1/bulk-import', '/admin/products/pick?for=upload'];
        foreach ($pages as $page) {
            $this->as(2)->get($page)->assertOk();
            $this->assertNotSame(200, $this->as(3)->get($page)->status(), $page);
        }
        $this->as(1)->postJson('/admin/item/feeds', ['store_id' => 3])->assertOk(); // zone 2
        $this->postJson('/admin/item/catalog/50/listings', ['stores' => [3 => ['price' => '11']]])->assertOk();
        Model::clearBootedModels();
        $this->as(4)->get('/admin/item/feeds')->assertOk()->assertDontSee('/admin/item/feeds/1');
        $this->get('/admin/item/feeds/1')->assertStatus(404);
        $this->get('/admin/products/store/3/bulk-import')->assertStatus(404);
        $this->get('/admin/item/catalog/50')->assertOk()->assertDontSee('Third');
        $this->postJson('/admin/item/catalog/50/listings', ['stores' => [3 => ['price' => '11']]])->assertStatus(422);
    }

    public function test_old_addresses_lead_to_the_upload(): void
    {
        foreach (['bulk-import', 'bulk-export'] as $before) {
            $this->get("/admin/item/$before")->assertRedirect('/admin/products/pick?for=upload');
        }
        $this->get('/admin/products/pick?for=upload')->assertOk();
        $files = AdminMenu::entries()['products']['tabs']['files'];
        $this->assertSame(['feeds', 'products_upload'], array_column($files['pages'], 'key'));
        $this->assertTrue($files['active']);
    }

    public function test_a_stores_own_upload_still_follows_its_rules(): void
    {
        auth('admin')->forgetUser();
        $this->actingAs(Vendor::find(1), 'vendor');
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, "Name,CategoryId,Price\nMine,11,15\n");
        $this->post('/vendor-panel/item/bulk-import', ['button' => 'import', 'products_file' => new UploadedFile($path, 'p.csv', null, null, true)], ['Accept' => 'application/json'])->assertStatus(422); // item_section is off
        $this->get('/vendor-panel/item/bulk-import')->assertOk()->assertDontSee('ap-for', false);
        $this->assertSame(0, ItemImport::count());
    }
}
