<?php

namespace Tests\Unit;

use App\Services\StorePerformanceInsightsService;
use App\Models\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** LC-2: the store app's product lists, counts and insights for a store with many products. */
class VendorCatalogueListsTest extends VendorApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['users' => 'f_name l_name phone image', 'orders' => 'store_id user_id is_guest order_status order_amount', 'order_details' => 'order_id item_id quantity price discount_on_item total_add_on_price'] as $table => $columns) {
            Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
    }

    /** Products 1001… for store 1, all with one creation time, as an import saves them. */
    private function addProducts(int $count, array $extra = []): void
    {
        $base = array_diff_key((array) DB::table('items')->find(1), ['id' => 1]);
        $rows = array_map(fn ($n) => array_merge($base, ['id' => 1000 + $n, 'name' => "P$n", 'slug' => "p$n", 'created_at' => '2026-01-01 10:00:00'], $extra), range(1, $count));
        foreach (array_chunk($rows, 15) as $chunk) {
            DB::table('items')->insert($chunk);
        }
    }

    private function allPages(string $path, array $input = []): array
    {
        $ids = [];
        for ($page = 1; ; $page++) {
            $body = $this->callAs('tok1', 'GET', $path, $input + ['limit' => 100, 'offset' => $page])->assertStatus(200)->json();
            if (!$body['items']) {
                return [$ids, $body['total_size']];
            }
            array_push($ids, ...array_column($body['items'], 'id'));
        }
    }

    public static function lists(): array
    {
        return [
            'products' => ['get-items-list', 601],
            'low stock' => ['item/stock-limit-list', 600],
            'sub-category' => ['categories/sub-category-products/1', 601],
        ];
    }

    /** @dataProvider lists */
    public function test_every_product_appears_exactly_once_over_all_pages(string $path, int $expected): void
    {
        $this->addProducts(600, ['stock' => 0]);

        [$ids, $total] = $this->allPages($path);

        $this->assertSame($expected, $total);
        $this->assertCount($expected, $ids);
        $this->assertCount($expected, array_unique($ids));
        $this->assertNotContains(2, $ids, 'the other store\'s product');
    }

    public function test_newest_products_come_first(): void
    {
        $this->addProducts(3);

        $ids = array_column($this->callAs('tok1', 'GET', 'get-items-list')->json('items'), 'id');

        $this->assertSame([1003, 1002, 1001, 1], $ids);
    }

    /** @dataProvider lists */
    public function test_a_page_is_at_most_200_and_costs_the_same_queries_at_any_size(string $path): void
    {
        $this->addProducts(300, ['stock' => 0]);
        $queries = function (int $limit) use ($path) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $rows = count($this->callAs('tok1', 'GET', $path, ['limit' => $limit])->json('items'));
            return [$rows, count(DB::getQueryLog())];
        };
        $queries(5); // settings are cached by the first call

        [, $few] = $queries(5);
        [$rows, $many] = $queries(5000);

        $this->assertSame(200, $rows);
        $this->assertLessThanOrEqual($few, $many);
    }

    public function test_category_counts_include_subcategories_and_only_this_stores_products(): void
    {
        DB::table('categories')->insert([
            ['id' => 1, 'name' => 'Dairy', 'parent_id' => 0, 'position' => 0, 'status' => 1, 'module_id' => 1],
            ['id' => 2, 'name' => 'Milk', 'parent_id' => 1, 'position' => 1, 'status' => 1, 'module_id' => 1],
            ['id' => 3, 'name' => 'Empty', 'parent_id' => 0, 'position' => 0, 'status' => 1, 'module_id' => 1],
        ]);
        $this->addProducts(4, ['category_id' => 2]);

        $rows = $this->callAs('tok1', 'GET', 'categories')->assertStatus(200)->json();

        // Four under Milk and the store's first product filed straight under Dairy.
        $this->assertSame(['Dairy' => 5, 'Empty' => 0], collect($rows)->pluck('products_count', 'name')->sortKeys()->all());
    }

    public function test_reviews_come_whole_by_default_and_in_pages_when_asked(): void
    {
        foreach (range(10, 34) as $id) {
            DB::table('reviews')->insert(['id' => $id, 'item_id' => 1, 'order_id' => $id, 'review_id' => "$id", 'rating' => $id % 2 ? 5 : 1, 'status' => 1, 'created_at' => '2026-01-01 10:00:00']);
        }

        $this->assertCount(26, $this->callAs('tok1', 'GET', 'item/reviews')->json());

        $first = $this->callAs('tok1', 'GET', 'item/reviews', ['limit' => 10])->json();
        $last = $this->callAs('tok1', 'GET', 'item/reviews', ['limit' => 10, 'offset' => 3])->json();
        $this->assertSame([26, 10, 1], [$first['total_size'], count($first['reviews']), $first['offset']]);
        $this->assertCount(6, $last['reviews']);

        $ones = $this->callAs('tok1', 'GET', 'item/reviews', ['limit' => 50, 'rating' => 1])->json();
        $this->assertSame([13, [1]], [$ones['total_size'], array_values(array_unique(array_column($ones['reviews'], 'rating')))]);
    }

    public function test_reviews_can_be_counted_and_filtered_by_unanswered(): void
    {
        foreach ([[10, 5, 'Thanks'], [11, 5, null], [12, 2, ' '], [13, 1, 'Sorry']] as [$id, $rating, $reply]) {
            DB::table('reviews')->insert(['id' => $id, 'item_id' => 1, 'order_id' => $id, 'review_id' => "$id", 'rating' => $rating, 'reply' => $reply, 'status' => 1, 'created_at' => '2026-01-01 10:00:00']);
        }
        DB::table('reviews')->insert(['id' => 14, 'item_id' => 2, 'order_id' => 14, 'review_id' => '14', 'rating' => 3, 'status' => 1]);

        // Review 1 is the test store's own, 5 stars and unanswered. The counts are the same under any filter.
        $counts = ['all' => 5, 'unanswered' => 3, 'stars' => [1, 1, 0, 0, 3]];
        foreach ([[], ['rating' => 1], ['unanswered' => 1]] as $filter) {
            $this->assertSame($counts, $this->callAs('tok1', 'GET', 'item/reviews', ['limit' => 20, 'counts' => 1] + $filter)->json('counts'));
        }
        $page = $this->callAs('tok1', 'GET', 'item/reviews', ['limit' => 20, 'unanswered' => 1])->json();
        $this->assertEqualsCanonicalizing([1, 11, 12], array_column($page['reviews'], 'id'));
        $this->assertSame(3, $page['total_size']);
        $this->assertArrayNotHasKey('counts', $page);
    }

    /** LC-6: the store app asks for small photos in Low stock. */
    public function test_low_stock_sends_small_photos_when_asked(): void
    {
        $asked = new \ReflectionProperty(\App\Services\ImageVariantService::class, 'requested');
        DB::table('items')->where('id', 1)->update(['stock' => 0, 'image' => 'milk.png']);
        \Illuminate\Support\Facades\Storage::disk('public')->put('product/variants/thumb/milk.webp', 'x');
        try {
            $asked->setValue(null, null);
            $this->assertArrayNotHasKey('image_variants', $this->callAs('tok1', 'GET', 'item/stock-limit-list')->json('items.0'));
            $asked->setValue(null, null);
            $item = $this->callAs('tok1', 'GET', 'item/stock-limit-list', ['image_variants' => 1])->json('items.0');
            $this->assertStringEndsWith('product/variants/thumb/milk.webp', $item['image_variants']['webp']['thumb']);
        } finally {
            $asked->setValue(null, null);
        }
    }

    public function test_a_waiting_product_shows_only_its_own_categories(): void
    {
        DB::table('categories')->insert([['id' => 1, 'name' => 'Dairy', 'parent_id' => 0], ['id' => 2, 'name' => 'Bakery', 'parent_id' => 0]]);
        DB::table('temp_products')->where('id', 1)->update(['category_ids' => '[{"id":"1","position":1}]']);
        $second = array_merge((array) DB::table('temp_products')->find(1), ['id' => 9, 'category_ids' => '[{"id":"2","position":1}]']);
        DB::table('temp_products')->insert($second);

        $items = collect($this->callAs('tok1', 'GET', 'item/pending/item/list')->assertStatus(200)->json('items'))->keyBy('id');

        $this->assertSame(['Dairy'], array_column($items[1]['category_ids'], 'name'));
        $this->assertSame(['Bakery'], array_column($items[9]['category_ids'], 'name'));
    }

    public function test_product_search_finds_products(): void
    {
        $this->addProducts(3);
        DB::table('items')->where('id', '>', 1000)->update(['name' => DB::raw("'Milk ' || id")]);

        $rows = $this->callAs('tok1', 'POST', 'item/search', ['name' => 'Milk'])->assertStatus(200)->json();

        $this->assertSame([1001, 1002, 1003], array_column($rows, 'id'));
    }

    public function test_insights_names_what_sold_and_the_slowest_of_the_rest(): void
    {
        $this->addProducts(20);
        $now = Carbon::parse('2026-06-30 12:00:00');
        $order = function (int $id, string $at, array $items) {
            DB::table('orders')->insert(['id' => $id, 'store_id' => 1, 'user_id' => 1, 'is_guest' => 0, 'order_status' => 'delivered', 'order_amount' => 100, 'created_at' => $at]);
            foreach ($items as $item) {
                DB::table('order_details')->insert(['order_id' => $id, 'item_id' => $item, 'quantity' => 1, 'price' => 10, 'discount_on_item' => 0, 'total_add_on_price' => 0]);
            }
        };
        $order(1, '2026-06-29 10:00:00', [1005, 1006]);
        $order(2, '2026-06-01 10:00:00', [1009]); // the month before
        DB::table('items')->where('id', 1001)->update(['status' => 0]);                       // switched off
        DB::table('items')->where('id', 1002)->update(['created_at' => '2026-06-29 10:00:00']); // too new to judge

        $body = StorePerformanceInsightsService::build(Store::find(1), 'month', $now->copy()->addDay());

        $this->assertEqualsCanonicalizing(['P5', 'P6'], $body['items']->pluck('name')->all());
        // Sold before but not now comes first, then those that never sold, by id. (Product 1 was created today.)
        $this->assertSame([1009, 1003, 1004], $body['slow_items']->pluck('item_id')->all());
    }

    /** LC-4: the store app opens a product from this call and names its taxes. */
    public function test_product_details_name_the_taxes(): void
    {
        DB::table('taxes')->insert(['id' => 1, 'name' => 'VAT', 'tax_rate' => 14]);
        $this->callAs('tok1', 'GET', 'item/details/1')->assertStatus(200)->assertJsonPath('tax_data', []);
        DB::table('taxables')->insert(['taxable_type' => (new \App\Models\Item)->getMorphClass(), 'taxable_id' => 1, 'tax_id' => 1]);
        $this->callAs('tok1', 'GET', 'item/details/1')->assertStatus(200)->assertJsonPath('tax_data.0.name', 'VAT');
    }
}
