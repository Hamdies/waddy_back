<?php

namespace Tests\Unit;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\StoreHome;
use App\Services\StorePriceService;
use App\Services\StoreStockSpeed;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The dashboard's Products page (RD-3), through its real addresses. Store 1 is signed in; item 2 is store 2's. */
class VendorProductsPageTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'system_tax_setups' => 'is_active tax_payer is_default tax_type',
        'currencies' => 'currency_code currency_symbol',
        'orders' => 'store_id order_status',
        'order_details' => 'order_id item_id quantity',
        'catalog_products' => 'barcode name description image image_storage images module_id unit_id category_id category_ids status size_value last_propagated_at',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_12_31_000002_create_store_tip_tables.php'))->up();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        Schema::table('items', fn ($t) => $t->string('catalog_linked_at')->nullable());
        // Copied to the approval list, too.
        Schema::table('temp_products', function ($t) {
            foreach (['description', 'slug', 'veg', 'recommended', 'organic', 'is_halal', 'stock', 'maximum_cart_quantity', 'available_time_starts', 'available_time_ends'] as $column) {
                $t->string($column)->nullable();
            }
        });
        DB::table('temp_products')->delete();
        DB::table('stores')->update(['store_business_model' => 'commission']);
        DB::table('store_configs')->insert(['store_id' => 1, 'minimum_stock_for_warning' => 3]);
        DB::table('categories')->insert([
            ['id' => 10, 'name' => 'Dairy', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => null], ['id' => 11, 'name' => 'Milk', 'parent_id' => 10, 'module_id' => 1, 'status' => 1, 'store_id' => null],
            ['id' => 20, 'name' => 'Bakery', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => null], ['id' => 30, 'name' => 'Theirs', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => 2],
        ]);
        $base = ['created_at' => now()->subDays(60)] + (array) DB::table('items')->find(1);
        DB::table('items')->where('id', 1)->delete();
        foreach ([[101, 'Milk 1L', 11, 48, 8, 1], [102, 'Feta', 10, 95, 0, 0], [103, 'Butter', 10, 30, 5, 0], [104, 'Bread', 20, 3.5, 2, 1]] as [$id, $name, $category, $price, $stock, $status]) {
            DB::table('items')->insert(['id' => $id, 'name' => $name, 'category_id' => $category, 'price' => $price, 'stock' => $stock, 'status' => $status, 'slug' => "s$id", 'image' => "$id.png"] + $base);
        }
        config(['app.timezone' => 'UTC', 'app.local_timezone' => 'Africa/Cairo']);
        Model::clearBootedModels();
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function menu(string $method, string $path, array $input = [])
    {
        return $method === 'GET' ? $this->getJson("/vendor-panel/item/menu/$path?" . http_build_query($input)) : $this->json($method, "/vendor-panel/item/menu/$path", $input);
    }

    private function item(int $id): object
    {
        return DB::table('items')->find($id);
    }

    private function price(int $id): float
    {
        return (float) $this->item($id)->price;
    }

    private function approval(array $rules): void
    {
        DB::table('business_settings')->where('key', 'product_approval')->update(['value' => '1']);
        DB::table('business_settings')->insert(['key' => 'product_approval_datas', 'value' => json_encode(array_fill_keys($rules, 1))]);
    }

    /** Sold every day of the last two weeks: this many, all at 6 pm in Cairo. */
    private function sells(int $item, int $aDay, int $days = 14): void
    {
        foreach (range(1, $days) as $day) {
            $at = now('Africa/Cairo')->subDays($day)->setTime(18, 0)->setTimezone(date_default_timezone_get());
            $order = DB::table('orders')->insertGetId(['store_id' => $this->item($item)->store_id, 'order_status' => 'delivered', 'created_at' => $at]);
            DB::table('order_details')->insert(['order_id' => $order, 'item_id' => $item, 'quantity' => $aDay]);
        }
    }

    private function send(array $input, bool $photo = true)
    {
        return $this->post('/vendor-panel/item/menu/add', $input + ($photo ? ['image' => UploadedFile::fake()->image('a.jpg', 60, 60)] : []), ['Accept' => 'application/json']);
    }

    // ---------------------------------------------------------------- the page

    public function test_the_page_opens_with_the_add_form_and_the_count_without_it(): void
    {
        $this->get('/vendor-panel/item/list')->assertOk()->assertSee('wp-add-form', false)->assertSee('Dairy › Milk')->assertDontSee('Theirs')->assertDontSee('jquery', false);
        $this->get('/vendor-panel/item/stock-count')->assertOk()->assertSee('count_save', false)->assertDontSee('wp-add-form', false);
    }

    public function test_lists_split_ran_out_from_hidden(): void
    {
        $summary = $this->menu('GET', 'summary')->assertOk()->json();
        $this->assertSame([4, 1, 1, 1], [$summary['total'], $summary['low'], $summary['ran_out'], $summary['hidden']]);
        $ids = fn (string $filter) => array_column($this->menu('GET', 'items', ['filter' => $filter])->assertOk()->json('items'), 'id');
        $this->assertSame([[102], [103]], [$ids('ran_out'), $ids('hidden')]);
        // The app does not know these.
        $this->callAs('tok1', 'GET', 'menu/items', ['filter' => 'hidden'])->assertStatus(403);
    }

    // ------------------------------------------------------------------ prices

    public function test_a_price_is_changed_in_the_list(): void
    {
        $this->menu('PUT', 'price', ['id' => 101, 'price' => 49.5])->assertOk()->assertJson(['price' => 49.5, 'waiting' => false]);
        $this->assertSame(49.5, $this->price(101));

        foreach ([0, -4, 'x', null] as $bad) {
            $this->menu('PUT', 'price', ['id' => 101, 'price' => $bad])->assertStatus(403);
        }
        DB::table('items')->where('id', 104)->update(['discount' => 5, 'discount_type' => 'amount']);
        $this->menu('PUT', 'price', ['id' => 104, 'price' => 5])->assertStatus(422);
        $this->menu('PUT', 'price', ['id' => 2, 'price' => 1])->assertStatus(422);
        $this->assertSame([49.5, 3.5, 50.0], [$this->price(101), $this->price(104), $this->price(2)]);
    }

    public function test_moved_prices_look_like_prices(): void
    {
        $moved = fn (float $price, int $percent) => StorePriceService::moved($price, $percent);
        $this->assertSame([50.0, 32.0], [$moved(48, 5), $moved(30, 5)], 'as in the drawings');
        $this->assertSame([9.0, 3.75, 47.0], [$moved(10, -10), $moved(3.5, 5), $moved(52.5, -10)]);
        $this->assertSame([10.1, 0.01, 0.0], [$moved(10, 1), $moved(.01, -50), $moved(0, 10)], 'a small change still counts');
        foreach ([.5, 1, 3.3, 7, 12.75, 19, 48, 999] as $price) {
            $this->assertGreaterThan($price, $moved($price, 10));
            $this->assertLessThan($price, $moved($price, -10));
        }
    }

    public function test_prices_of_many_move_and_come_back(): void
    {
        DB::table('items')->where('id', 103)->update(['variations' => json_encode([['type' => 'Big', 'price' => 40, 'stock' => 3], ['type' => 'Small', 'price' => 30, 'stock' => 2]])]);
        DB::table('items')->where('id', 104)->update(['discount' => 3.4, 'discount_type' => 'amount']);

        $done = $this->menu('PUT', 'prices', ['percent' => -5, 'all' => ['filter' => 'all'], 'except' => [102], 'expected' => 3])->assertOk()->json();
        $this->assertSame([2, 0, 1], [$done['changed'], $done['waiting'], $done['left']], 'Bread would cost less than its discount');
        $this->assertSame([46.0, 95.0, 29.0, 3.5, 50.0], array_map($this->price(...), [101, 102, 103, 104, 2]));
        $this->assertSame([38, 29], array_column(json_decode($this->item(103)->variations, true), 'price'));
        $this->assertSame(['percent' => -5, 'count' => 2], array_intersect_key($done['last'], ['percent' => 1, 'count' => 1]));
        $this->get('/vendor-panel/item/list')->assertSee('"percent":-5', false);

        // Milk was priced again since, and a big butter was sold.
        $this->menu('PUT', 'price', ['id' => 101, 'price' => 60]);
        DB::table('items')->where('id', 103)->update(['variations' => json_encode([['type' => 'Big', 'price' => 38, 'stock' => 1], ['type' => 'Small', 'price' => 29, 'stock' => 2]])]);
        $this->menu('PUT', 'prices/undo')->assertOk()->assertJson(['back' => 1]);
        $this->assertSame([60.0, 30.0], [$this->price(101), $this->price(103)]);
        $this->assertEquals([['type' => 'Big', 'price' => 40, 'stock' => 1], ['type' => 'Small', 'price' => 30, 'stock' => 2]], json_decode($this->item(103)->variations, true));
        $this->menu('PUT', 'prices/undo')->assertStatus(410);
    }

    public function test_prices_of_many_need_the_list_that_was_seen(): void
    {
        $this->menu('PUT', 'prices', ['percent' => 5, 'all' => ['filter' => 'all'], 'expected' => 9])->assertStatus(409)->assertJson(['matching' => 4]);
        $this->menu('PUT', 'prices', ['percent' => 0, 'ids' => [101]])->assertStatus(403);
        $this->menu('PUT', 'prices', ['percent' => -100, 'ids' => [101]])->assertStatus(403);
        $this->menu('PUT', 'prices', ['percent' => 5, 'ids' => [2]])->assertOk()->assertJson(['changed' => 0]);
        DB::table('stores')->where('id', 1)->update(['item_section' => 0]);
        $this->actingAs(Vendor::find(1), 'vendor');
        $this->menu('PUT', 'prices', ['percent' => 5, 'ids' => [101]])->assertStatus(403);
        $this->menu('PUT', 'price', ['id' => 101, 'price' => 1])->assertStatus(403);
        $this->menu('PUT', 'name', ['id' => 101, 'name' => 'X'])->assertStatus(403);
        $this->assertSame([48.0, 50.0, 'Milk 1L'], [$this->price(101), $this->price(2), $this->item(101)->name]);
    }

    public function test_price_changes_wait_where_waddy_approves_them(): void
    {
        $this->approval(['Update_product_price']);
        $this->menu('PUT', 'price', ['id' => 101, 'price' => 60])->assertOk()->assertJson(['price' => 48, 'waiting' => true]);
        $this->menu('PUT', 'prices', ['percent' => 10, 'ids' => [102, 103]])->assertOk()->assertJson(['changed' => 0, 'waiting' => 2, 'last' => null]);
        $this->assertSame([48.0, 95.0], [$this->price(101), $this->price(102)]);
        $this->assertEquals([101 => 60, 102 => 105, 103 => 33], DB::table('temp_products')->orderBy('item_id')->pluck('price', 'item_id')->all());

        // A second change keeps the first one that waits.
        DB::table('temp_products')->where('item_id', 101)->update(['name' => 'New milk']);
        $this->menu('PUT', 'price', ['id' => 101, 'price' => 61]);
        $this->assertEquals(['New milk', 61], [DB::table('temp_products')->where('item_id', 101)->value('name'), DB::table('temp_products')->where('item_id', 101)->value('price')]);
    }

    public function test_each_choice_has_its_price_and_stock(): void
    {
        DB::table('items')->where('id', 103)->update(['variations' => json_encode([['type' => 'Big 1.5', 'price' => 40, 'stock' => 3, 'sku' => 'x'], ['type' => 'Small', 'price' => 30, 'stock' => 2]])]);
        $this->menu('PUT', 'price', ['id' => 103, 'price' => 1])->assertStatus(422);
        $this->assertCount(2, $this->menu('GET', 'choices', ['id' => 103])->assertOk()->json('choices'));
        $this->menu('PUT', 'choices', ['id' => 103, 'choices' => [['type' => 'Big 1.5', 'price' => 42.5, 'stock' => 0], ['type' => 'Other', 'price' => 1, 'stock' => 9]]])->assertOk()->assertJson(['waiting' => false]);
        $this->assertEquals([['type' => 'Big 1.5', 'price' => 42.5, 'stock' => 0, 'sku' => 'x'], ['type' => 'Small', 'price' => 30, 'stock' => 2]], json_decode($this->item(103)->variations, true));
        $this->assertEquals(2, $this->item(103)->stock);
        $this->menu('GET', 'choices', ['id' => 2])->assertStatus(404);

        $this->approval(['Update_product_variation']);
        $this->menu('PUT', 'choices', ['id' => 103, 'choices' => [['type' => 'Small', 'price' => 35, 'stock' => 8]]])->assertOk()->assertJson(['waiting' => true]);
        $this->assertEquals([30, 8], [json_decode($this->item(103)->variations, true)[1]['price'], $this->item(103)->stock], 'the stock is true now, the price waits');
    }

    public function test_the_price_follows_the_cheapest_choice_and_stays_over_the_discount(): void
    {
        $sizes = fn (float $small, float $big) => [['type' => 'Small', 'price' => $small, 'stock' => 2], ['type' => 'Big', 'price' => $big, 'stock' => 3]];
        $save = fn (float $small, float $big) => $this->menu('PUT', 'choices', ['id' => 103, 'choices' => $sizes($small, $big)]);
        DB::table('items')->where('id', 103)->update(['variations' => json_encode($sizes(30, 50))]);
        $save(35, 50)->assertOk();
        $this->assertSame(35.0, $this->price(103));
        $save(60, 50)->assertOk();
        $this->assertSame(50.0, $this->price(103));

        DB::table('items')->where('id', 103)->update(['discount' => 20, 'discount_type' => 'amount']);
        $save(60, 15)->assertStatus(422);
        $this->assertEquals($sizes(60, 50), json_decode($this->item(103)->variations, true));

        // A price of its own stays its own.
        DB::table('items')->where('id', 103)->update(['price' => 45]);
        $save(60, 55)->assertOk();
        $this->assertSame(45.0, $this->price(103));

        // Waits together with the sizes, and only when it moves.
        DB::table('items')->where('id', 103)->update(['price' => 55]);
        $this->approval(['Update_product_variation']);
        $save(60, 58)->assertOk()->assertJson(['waiting' => true]);
        $this->assertEquals([55, 58], [$this->price(103), DB::table('temp_products')->where('item_id', 103)->value('price')]);
    }

    // ------------------------------------------------------------------- names

    public function test_a_name_changes_in_one_language(): void
    {
        $text = fn (int $id, string $locale) => DB::table('translations')->where(['translationable_type' => \App\Models\Item::class, 'translationable_id' => $id, 'locale' => $locale, 'key' => 'name'])->value('value');
        DB::table('translations')->insert(['translationable_type' => \App\Models\Item::class, 'translationable_id' => 101, 'locale' => 'ar', 'key' => 'name', 'value' => 'لبن']);
        $this->menu('PUT', 'name', ['id' => 101, 'name' => ' Milk 2L '])->assertOk()->assertJson(['name' => 'Milk 2L']);
        $this->assertSame(['Milk 2L', 'Milk 2L', 'لبن'], [$this->item(101)->name, $text(101, 'en'), $text(101, 'ar')]);

        app()->setLocale('ar');
        session(['vendor_local' => 'ar']);
        $this->withSession(['vendor_local' => 'ar'])->putJson('/vendor-panel/item/menu/name', ['id' => 101, 'name' => 'لبن كامل'])->assertOk();
        $this->assertSame(['Milk 2L', 'لبن كامل'], [$this->item(101)->name, $text(101, 'ar')]);
        app()->setLocale('en');

        DB::table('items')->where('id', 102)->update(['catalog_product_id' => 5]);
        $this->menu('PUT', 'name', ['id' => 102, 'name' => 'Mine'])->assertStatus(422);
        $this->menu('PUT', 'name', ['id' => 2, 'name' => 'Mine'])->assertStatus(404);
        $this->assertSame('Feta', $this->item(102)->name);
    }

    // ------------------------------------------------------------------ adding

    public function test_five_fields_add_a_product(): void
    {
        $new = $this->send(['name' => 'Honey 250g', 'category_id' => 11, 'price' => '120.5', 'stock' => 12, 'barcode' => '0622 1234567', 'names' => ['ar' => 'عسل 250 جم', 'fr' => 'x']])->assertOk()->json();
        $item = $this->item($new['id']);
        $this->assertFalse($new['waiting']);
        $this->assertEquals(['Honey 250g', 11, 120.5, 12, 1, 1, 1, '6221234567', 'percent', 0], [$item->name, $item->category_id, $item->price, $item->stock, $item->store_id, $item->status, $item->is_approved, $item->barcode, $item->discount_type, $item->discount]);
        $this->assertSame([['id' => '10', 'position' => 1], ['id' => '11', 'position' => 2]], json_decode($item->category_ids, true));
        $this->assertNotEmpty($item->image);
        $this->assertEquals(['ar' => 'عسل 250 جم', 'en' => 'Honey 250g'], DB::table('translations')->where('translationable_id', $item->id)->where('key', 'name')->orderBy('locale')->pluck('value', 'locale')->all());

        // Scanning it again finds it, with or without the zero in front.
        foreach (['6221234567', '06221234567'] as $scanned) {
            $this->assertSame([$item->id], array_column($this->menu('GET', 'items', ['search' => $scanned])->json('items'), 'id'));
            $this->menu('GET', 'known', ['barcode' => $scanned])->assertOk()->assertJson(['mine' => ['id' => $item->id], 'product' => null]);
        }
        $this->send(['name' => 'Again', 'category_id' => 11, 'price' => 1, 'barcode' => '06221234567'])->assertStatus(422)->assertJsonPath('errors.0.code', 'barcode');
    }

    public function test_the_form_says_which_field_is_wrong(): void
    {
        $codes = fn (array $input, bool $photo = true) => array_column($this->send($input, $photo)->assertStatus(422)->json('errors'), 'code');
        $this->assertSame(['name', 'category_id', 'price', 'image'], $codes([], false));
        $good = ['name' => 'A', 'category_id' => 20, 'price' => 5];
        $this->assertSame(['category_id'], $codes(['category_id' => 30] + $good), "another store's own category");
        $this->assertSame(['stock', 'barcode'], $codes(['stock' => 1.5, 'barcode' => 'abc'] + $good));
        $this->assertSame(['discount'], $codes(['discount' => 100] + $good));
        $this->assertSame(__('panel.add_price_wrong'), $this->send(['price' => 'x'] + $good)->json('errors.0.message'));
        $this->assertSame(['image'], array_column($this->send($good + ['image' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')], false)->json('errors'), 'code'));
        $this->assertSame(5, DB::table('items')->count());

        DB::table('modules')->update(['module_type' => 'food']);
        $this->actingAs(Vendor::find(1), 'vendor');
        $this->send($good, false)->assertOk(); // food may go without a photo
    }

    public function test_the_plan_and_the_approval_hold_for_the_short_form(): void
    {
        $good = ['name' => 'A', 'category_id' => 20, 'price' => 5];
        $this->approval(['Add_new_product']);
        $id = $this->send($good)->assertOk()->assertJson(['waiting' => true])->json('id');
        $this->assertEquals([0, $id, 'A'], [$this->item($id)->is_approved, ...array_values((array) DB::table('temp_products')->first(['item_id', 'name']))]);

        DB::table('stores')->where('id', 1)->update(['store_business_model' => 'subscription']);
        DB::table('store_subscriptions')->where('store_id', 1)->update(['max_product' => 6]);
        $this->actingAs(Vendor::find(1), 'vendor');
        $this->send($good)->assertOk();
        $this->assertEquals(0, DB::table('stores')->where('id', 1)->value('item_section'), 'six of six');
        $this->actingAs(Vendor::find(1), 'vendor');
        $this->send($good)->assertStatus(403);
        $this->get('/vendor-panel/item/list')->assertOk()->assertDontSee('wp-add-form', false);
    }

    public function test_a_copy_takes_everything_but_the_stock_of_choices(): void
    {
        DB::table('items')->where('id', 103)->update(['description' => 'Fresh', 'variations' => json_encode([['type' => 'Big', 'price' => 40, 'stock' => 3]]), 'choice_options' => '["c"]', 'barcode' => '6220000000', 'organic' => 1, 'catalog_product_id' => 9, 'discount' => 4, 'discount_type' => 'amount']);
        DB::table('storages')->insert(['data_type' => \App\Models\Item::class, 'data_id' => '103', 'key' => 'image', 'value' => 's3']);
        DB::table('item_tag')->insert(['item_id' => 103, 'tag_id' => 7]);
        $source = $this->menu('GET', 'source', ['id' => 103])->assertOk()->json();
        $this->assertSame(['Butter', 10, null], [$source['name'], $source['category_id'], $source['discount']]);

        $id = $this->send(['copy_of' => 103, 'name' => 'Butter salted', 'category_id' => 10, 'price' => 33, 'stock' => 50], false)->assertOk()->json('id');
        $copy = $this->item($id);
        $this->assertEquals(['Butter salted', 33, 0, 'Fresh', '103.png', '["c"]', 1, null, null, 4, 'amount', 1], [$copy->name, $copy->price, $copy->stock, $copy->description, $copy->image, $copy->choice_options, $copy->organic, $copy->barcode, $copy->catalog_product_id, $copy->discount, $copy->discount_type, $copy->status]);
        $this->assertSame(0, json_decode($copy->variations, true)[0]['stock']);
        $this->assertSame('s3', DB::table('storages')->where('data_id', (string) $id)->where('key', 'image')->value('value'), 'the photo is where the first one has it');
        $this->assertEquals([7], DB::table('item_tag')->where('item_id', $id)->pluck('tag_id')->all());
        $this->assertNotSame($copy->slug, $this->item(103)->slug);
        $this->send(['copy_of' => 2, 'name' => 'X', 'category_id' => 10, 'price' => 33], false)->assertStatus(404);
        $this->menu('GET', 'source', ['id' => 2])->assertStatus(404);
    }

    // --------------------------------------------------------------- catalogue

    private function catalogue(array $with): int
    {
        return DB::table('catalog_products')->insertGetId($with + ['module_id' => 1, 'status' => 1, 'image' => 'waddy.png', 'image_storage' => 's3', 'images' => '[]', 'category_id' => 11, 'category_ids' => '[{"id":"10","position":1},{"id":"11","position":2}]', 'updated_at' => now()]);
    }

    public function test_a_product_waddy_knows_needs_only_price_and_stock(): void
    {
        $known = $this->catalogue(['name' => 'Juhayna Milk 1L', 'barcode' => '6221111111111']);
        $this->catalogue(['name' => 'Other kind of store', 'barcode' => '6222222222222', 'module_id' => 2]);
        $this->menu('GET', 'known', ['barcode' => '6221111111111'])->assertOk()->assertJson(['mine' => null, 'product' => ['id' => $known, 'name' => 'Juhayna Milk 1L', 'category' => 'Milk']]);
        $this->assertSame([$known], array_column($this->menu('GET', 'known', ['name' => 'milk juh'])->json('products'), 'id'));
        $this->menu('GET', 'known', ['barcode' => '6222222222222'])->assertJson(['barcode' => true, 'product' => null]);
        $this->menu('GET', 'known', ['barcode' => 'abc'])->assertJson(['barcode' => false, 'product' => null]);

        $id = $this->send(['catalog_id' => $known, 'barcode' => '6221111111111', 'price' => 44, 'stock' => 5], false)->assertOk()->json('id');
        $item = $this->item($id);
        $this->assertEquals(['Juhayna Milk 1L', 'waddy.png', 11, 44, 5, $known], [$item->name, $item->image, $item->category_id, $item->price, $item->stock, $item->catalog_product_id]);
        $this->send(['catalog_id' => $known, 'price' => 44], false)->assertStatus(422);
        $this->assertSame([], $this->menu('GET', 'known', ['name' => 'milk juh'])->json('products'), 'sold already');
    }

    public function test_photos_come_from_the_same_product_in_the_catalogue(): void
    {
        DB::table('items')->whereIn('id', [101, 102, 103, 2])->update(['image' => 'def.png']);
        DB::table('items')->where('id', 104)->update(['image' => null, 'barcode' => '6221111111111']);
        DB::table('translations')->insert(['translationable_type' => \App\Models\Item::class, 'translationable_id' => 102, 'locale' => 'ar', 'key' => 'name', 'value' => 'جبنة فيتا']);
        $this->catalogue(['name' => 'MILK 1 L', 'image' => 'milk.png']);
        $this->catalogue(['name' => 'جبنه  فيتا', 'image' => 'feta.png']);
        $this->catalogue(['name' => 'Toast', 'barcode' => '6221111111111', 'image' => 'toast.png']);
        $this->catalogue(['name' => 'Butter', 'image' => 'b1.png']);
        $this->catalogue(['name' => 'butter', 'image' => 'b2.png']); // two of them: nobody can tell which

        $this->assertSame([104, 102, 101], array_column($this->menu('GET', 'photos')->assertOk()->json('photos'), 'id'));
        $this->menu('GET', 'more')->assertOk()->assertJson(['no_photo' => 4, 'photos' => 3]);
        $this->menu('PUT', 'photos', ['ids' => [101, 104, 103, 2]])->assertOk()->assertJson(['done' => 2]);
        $this->assertSame(['milk.png', 'def.png', 'def.png', 'toast.png', 'def.png'], array_map(fn ($id) => $this->item($id)->image, [101, 102, 103, 104, 2]));
        $this->assertSame('s3', DB::table('storages')->where('data_id', '101')->where('key', 'image')->value('value'));
        $this->assertNull($this->item(101)->catalog_product_id, 'only the photo');
    }

    // ------------------------------------------------------------------- speed

    public function test_products_say_when_they_run_out(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 12:00', 'Africa/Cairo')->setTimezone(date_default_timezone_get()));
        $speed = fn () => new StoreStockSpeed(Store::find(1));
        $this->assertNull($speed()->lasts(101, 8), 'nothing is known yet');
        cache()->flush();
        $this->sells(101, 10); // all of them between 6 and 7 pm
        $this->sells(103, 1, 3); // too seldom to say anything
        $this->sells(2, 10);

        $this->assertSame(19, $speed()->lasts(101, 8)['at']->hour);
        $this->assertSame(['days' => 2], $speed()->lasts(101, 25));
        $this->assertNull($speed()->lasts(101, 80));
        $this->assertNull($speed()->lasts(101, 0));
        $this->assertNull($speed()->lasts(103, 1));
        $this->assertSame([101], $speed()->fast(1, 10));

        $rows = array_column($this->menu('GET', 'items')->json('items'), null, 'id');
        $this->assertSame([__('panel.item_ends_at', ['time' => '7 pm']), null], [$rows[101]['ends'], $rows[104]['ends']]);
        $lines = array_column((new StoreHome(Store::find(1), fn ($module) => $module === 'item'))->needs(), null, 'key');
        $this->assertStringContainsString('Milk 1L', $lines['ends-101']['title']);
        $this->assertStringContainsString('7 pm', $lines['ends-101']['title']);
    }

    public function test_unsold_products_are_those_nobody_bought_in_a_month(): void
    {
        $this->menu('GET', 'more')->assertOk()->assertJson(['unsold' => 0]); // a store without sales
        cache()->flush();
        $this->sells(101, 1, 2);
        $order = DB::table('orders')->insertGetId(['store_id' => 1, 'order_status' => 'canceled', 'created_at' => now()]);
        DB::table('order_details')->insert(['order_id' => $order, 'item_id' => 104, 'quantity' => 1]);
        $this->menu('GET', 'more')->assertJson(['unsold' => 1]);
        $this->assertSame([104], array_column($this->menu('GET', 'items', ['filter' => 'unsold'])->json('items'), 'id'), 'hidden ones do not count, a cancelled order is no sale');
        DB::table('items')->where('id', 104)->update(['created_at' => now()->subDays(5)]);
        $this->assertSame([], $this->menu('GET', 'items', ['filter' => 'unsold'])->json('items'), 'new');
    }

    public function test_a_product_is_deleted_from_the_list(): void
    {
        $this->deleteJson('/vendor-panel/item/delete/104')->assertOk()->assertJson(['id' => 104]);
        $this->assertFalse(DB::table('items')->where('id', 104)->exists());
    }
}
