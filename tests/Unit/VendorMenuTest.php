<?php

namespace Tests\Unit;

use App\Models\Item;
use Illuminate\Support\Facades\DB;

/** LC-3: the Menu tab's counts, pages and changes to many products. Store 1 is signed in. */
class VendorMenuTest extends VendorApiTestCase
{
    private const MILK = 101;
    private const CHEESE = 102;
    private const BREAD = 103;
    private const LOOSE = 104;
    private const WAITING = 105;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('items')->where('id', 1)->delete();
        DB::table('categories')->insert(array_map(fn ($c) => array_combine(['id', 'name', 'parent_id', 'position', 'status', 'module_id', 'priority'], $c), [
            [10, 'Dairy', 0, 0, 1, 1, 0], [11, 'Milk and cheese', 10, 1, 1, 1, 0], [20, 'Bakery', 0, 0, 1, 1, 5],
        ]));
        DB::table('store_configs')->insert(['store_id' => 1, 'minimum_stock_for_warning' => 3]);
        $this->item(self::MILK, 'Milk 1L', 11, stock: 2);
        $this->item(self::CHEESE, 'Cheese', 10, stock: 40);
        $this->item(self::BREAD, 'Bread', 20, stock: 0, status: 0);
        $this->item(self::LOOSE, 'Gift card', null, stock: 9, extra: ['variations' => '[{"type":"A","price":1,"stock":9}]']);
        $this->item(self::WAITING, 'Not approved', 10, stock: 1, extra: ['is_approved' => 0]);
        DB::table('translations')->insert(['translationable_type' => Item::class, 'translationable_id' => self::MILK, 'locale' => 'ar', 'key' => 'name', 'value' => 'لبن كامل الدسم']);
    }

    private function item(int $id, string $name, ?int $category, int $stock, int $status = 1, array $extra = []): void
    {
        $base = (array) DB::table('items')->find(2);
        DB::table('items')->insert(array_merge($base, ['id' => $id, 'store_id' => 1, 'name' => $name, 'category_id' => $category, 'stock' => $stock, 'status' => $status, 'slug' => "s$id"], $extra));
    }

    private function get_(string $path, array $input = []): array
    {
        return $this->callAs('tok1', 'GET', "menu/$path", $input)->assertStatus(200)->json();
    }

    private function put_(string $path, array $input)
    {
        return $this->callAs('tok1', 'PUT', "menu/$path", $input);
    }

    private function ids(array $input = []): array
    {
        return array_column($this->get_('items', $input)['items'], 'id');
    }

    private function isOn(int $id): int
    {
        return (int) DB::table('items')->where('id', $id)->value('status');
    }

    public function test_summary_says_when_the_till_updates_the_stock(): void
    {
        $this->assertFalse($this->get_('summary')['live_feed']);
        DB::table('store_feeds')->insert([['store_id' => 1, 'mode' => 'test'], ['store_id' => 2, 'mode' => 'live']]);
        $this->assertFalse($this->get_('summary', ['countable' => 1])['live_feed']);
        DB::table('store_feeds')->where('store_id', 1)->update(['mode' => 'live']);
        $this->assertTrue($this->get_('summary', ['countable' => 1])['live_feed']);
    }

    public function test_summary_counts_each_category_in_the_stores_order(): void
    {
        $summary = $this->get_('summary');

        $this->assertSame([4, 3, 1, 1, 3], [$summary['total'], $summary['available'], $summary['low'], $summary['out'], $summary['low_at']]);
        $this->assertSame(['Milk 1L'], $summary['low_names']);
        $this->assertTrue($summary['has_countable']);
        // Bakery has the higher admin priority; products without a category come last.
        $this->assertSame([
            ['id' => 20, 'name' => 'Bakery', 'total' => 1, 'available' => 0, 'low' => 0, 'out' => 1],
            ['id' => 10, 'name' => 'Dairy', 'total' => 2, 'available' => 2, 'low' => 1, 'out' => 0],
            ['id' => 0, 'name' => null, 'total' => 1, 'available' => 1, 'low' => 0, 'out' => 0],
        ], $summary['categories']);

        DB::table('store_category_settings')->insert(['store_id' => 1, 'category_id' => 10, 'priority' => 'high']);
        $this->assertSame([10, 20, 0], array_column($this->get_('summary')['categories'], 'id'));
    }

    public function test_summary_and_lists_agree_for_every_category_filter_and_search(): void
    {
        for ($n = 0; $n < 60; $n++) {
            $this->item(200 + $n, "Thing $n", [10, 11, 20, null, 999][$n % 5], stock: $n % 8, status: $n % 3 ? 1 : 0);
        }
        foreach ([null, 'thing 1', 'nothing like it'] as $search) {
            $summary = $this->get_('summary', array_filter(['search' => $search]));
            foreach (['all' => 'total', 'available' => 'available', 'low' => 'low', 'out' => 'out'] as $filter => $key) {
                $rule = array_filter(['filter' => $filter, 'search' => $search]);
                $this->assertSame($summary[$key], $this->get_('items', $rule)['total'], "$filter / $search");
                foreach ($summary['categories'] as $category) {
                    $this->assertSame($category[$key], $this->get_('items', $rule + ['category_id' => $category['id']])['total'], "$filter / $search / {$category['name']}");
                }
            }
        }
    }

    public function test_pages_hold_every_product_once_newest_first(): void
    {
        for ($n = 1; $n <= 120; $n++) {
            $this->item(1000 + $n, "P$n", 10, stock: 5);
        }
        $ids = array_merge($this->ids(['category_id' => 10]), $this->ids(['category_id' => 10, 'page' => 2]), $this->ids(['category_id' => 10, 'page' => 3]));

        $this->assertSame([...range(1120, 1001), self::CHEESE, self::MILK], $ids);
        $this->assertSame([], $this->ids(['category_id' => 10, 'page' => 4]));
    }

    public function test_a_row_has_what_the_menu_shows(): void
    {
        DB::table('items')->where('id', self::BREAD)->update(['unavailable_since' => '2026-01-01 10:00:00']);
        $rows = collect($this->get_('items')['items'])->keyBy('id');

        $this->assertSame(['id', 'name', 'price', 'status', 'stock', 'has_variations', 'recommended', 'category_id', 'image', 'thumb', 'unavailable_since', 'available_again_at'], array_keys($rows[self::MILK]));
        $this->assertSame(10, $rows[self::MILK]['category_id'], 'the main category, not the subcategory');
        $this->assertFalse($rows[self::MILK]['has_variations']);
        $this->assertTrue($rows[self::LOOSE]['has_variations']);
        $this->assertStringStartsWith('2026-01-01T10:00:00', $rows[self::BREAD]['unavailable_since']);

        $this->assertSame([self::MILK], $this->ids(['ids' => self::MILK . ',2,x']), 'not the other store\'s');
    }

    public function test_search_finds_the_name_in_either_language_and_takes_symbols_literally(): void
    {
        $this->assertSame([self::MILK], $this->ids(['search' => 'milk']));
        $this->assertSame([self::MILK], $this->ids(['search' => 'لبن']));
        $this->assertSame([self::MILK], $this->ids(['search' => ' 1L   milk ']));
        $this->assertCount(4, $this->ids(['search' => '  ']));
        if (DB::getDriverName() !== 'sqlite') { // SQLite has no default escape character in LIKE
            $this->assertSame([], $this->ids(['search' => '%']));
        }
    }

    public function test_only_products_with_one_stock_number_can_be_counted(): void
    {
        $this->assertSame([self::BREAD, self::CHEESE, self::MILK], $this->ids(['countable' => 1]));
        $this->assertSame(3, $this->get_('summary', ['countable' => 1])['total']);
    }

    public function test_a_food_store_keeps_no_stock_so_nothing_runs_low(): void
    {
        DB::table('modules')->where('id', 1)->update(['module_type' => 'food']);

        $summary = $this->get_('summary');

        $this->assertSame([null, 0, [], false], [$summary['low_at'], $summary['low'], $summary['low_names'], $summary['has_countable']]);
        $this->assertSame([], $this->ids(['filter' => 'low']));
    }

    public function test_switching_off_some_products_changes_only_those_that_were_on(): void
    {
        $body = $this->put_('status', ['status' => 0, 'for' => '2h', 'ids' => [self::MILK, self::BREAD, 2, self::WAITING]])->assertStatus(200)->json();

        $this->assertSame([self::MILK], $body['changed_ids']);
        $this->assertNotNull($body['available_again_at']);
        $this->assertSame([0, 1], [$this->isOn(self::MILK), $this->isOn(self::CHEESE)]);
        $this->assertSame(1, $this->isOn(2), 'the other store\'s product');
        $this->assertNotNull(DB::table('items')->where('id', self::MILK)->value('available_again_at'));

        $this->put_('status', ['status' => 1, 'ids' => $body['changed_ids']])->assertStatus(200)->assertJson(['changed_ids' => [self::MILK], 'available_again_at' => null]);
        $milk = DB::table('items')->find(self::MILK);
        $this->assertSame([1, null, null], [(int) $milk->status, $milk->available_again_at, $milk->unavailable_since]);
        $this->assertSame(0, $this->isOn(self::BREAD), 'it was off before, so undo leaves it off');
    }

    public function test_select_all_covers_the_whole_category_and_only_what_was_confirmed(): void
    {
        for ($n = 1; $n <= 70; $n++) {
            $this->item(1000 + $n, "P$n", 11, stock: 5);
        }
        $change = ['status' => 0, 'all' => ['category_id' => 10], 'except' => [self::CHEESE], 'expected' => 72];

        $this->put_('status', $change)->assertStatus(409)->assertJson(['matching' => 71]);
        $this->assertSame(1, $this->isOn(1001));

        $this->assertCount(71, $this->put_('status', ['expected' => 71] + $change)->assertStatus(200)->json('changed_ids'));
        $this->assertSame([0, 1, 1], [$this->isOn(self::MILK), $this->isOn(self::CHEESE), $this->isOn(self::LOOSE)]);
    }

    public function test_a_change_must_say_which_products(): void
    {
        $this->put_('status', ['status' => 0])->assertStatus(403);
        $this->put_('status', ['status' => 0, 'all' => ['category_id' => 10]])->assertStatus(403);
        $this->put_('status', ['status' => 0, 'all' => [], 'ids' => [self::MILK], 'expected' => 1])->assertStatus(403);
        $this->put_('status', ['status' => 0, 'all' => ['filter' => 'typo'], 'expected' => 4])->assertStatus(403);
        $this->assertSame(1, $this->isOn(self::MILK));
    }

    public function test_the_package_limit_holds_for_many_products_at_once(): void
    {
        DB::table('store_subscriptions')->where('store_id', 1)->update(['max_product' => 5]);
        DB::table('items')->where('id', 104)->update(['status' => 0]);
        $this->item(300, 'A', 10, stock: 5, status: 0);
        $this->item(301, 'B', 10, stock: 5, status: 0);
        $active = DB::table('items')->where('store_id', 1)->where('status', 1)->count(); // 3, the waiting one included

        $this->put_('status', ['status' => 1, 'ids' => [104, 300, 301]])->assertStatus(403);
        $this->assertSame([0, 0, 0], [$this->isOn(104), $this->isOn(300), $this->isOn(301)]);
        $this->put_('status', ['status' => 1, 'ids' => [300, 301]])->assertStatus(200);
        $this->assertSame(3, $active);
    }

    public function test_a_stock_count_saves_and_moves_products_on_and_off_the_menu(): void
    {
        $this->item(300, 'Hidden by hand', 10, stock: 5, status: 0);

        $body = $this->put_('stock', ['counts' => [
            ['id' => self::MILK, 'stock' => 0],       // sold out: comes off
            ['id' => self::BREAD, 'stock' => 12],     // was off at 0: back on
            ['id' => 300, 'stock' => 8],              // hidden with stock: stays hidden
            ['id' => self::LOOSE, 'stock' => 1],      // has variations
            ['id' => 2, 'stock' => 1],                // the other store's
        ]])->assertStatus(200)->json();

        $this->assertSame([
            ['id' => self::MILK, 'stock' => 0, 'status' => 0],
            ['id' => self::BREAD, 'stock' => 12, 'status' => 1],
            ['id' => 300, 'stock' => 8, 'status' => 0],
        ], $body['saved']);
        $this->assertSame([['id' => self::LOOSE, 'reason' => 'has_variations'], ['id' => 2, 'reason' => 'not_found']], $body['failed']);
        $this->assertSame([0, 12, 8, 9, 7], DB::table('items')->whereIn('id', [self::MILK, self::BREAD, 300, self::LOOSE, 2])
            ->orderByRaw('CASE id WHEN 101 THEN 1 WHEN 103 THEN 2 WHEN 300 THEN 3 WHEN 104 THEN 4 ELSE 5 END')->pluck('stock')->map(fn ($s) => (int) $s)->all());

        $this->put_('stock', ['counts' => [['id' => self::CHEESE, 'stock' => -1]]])->assertStatus(403);
        $this->put_('stock', ['counts' => array_map(fn ($n) => ['id' => $n, 'stock' => 1], range(1, 201))])->assertStatus(403);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_store(): void
    {
        $queries = function (string $path, array $input = []) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get_($path, $input);
            return count(DB::getQueryLog());
        };
        $calls = [['summary'], ['summary', ['search' => 'i']], ['items'], ['items', ['category_id' => 10, 'filter' => 'low']]];
        foreach ($calls as $call) {
            $queries(...$call);
        }
        $small = array_map(fn ($c) => $queries(...$c), $calls);
        for ($n = 1; $n <= 400; $n++) {
            $this->item(1000 + $n, "Piece $n", 10 + $n % 2, stock: $n % 5);
        }
        foreach ($calls as $i => $call) {
            $this->assertLessThanOrEqual($small[$i], $queries(...$call), json_encode($call));
        }
        $this->assertLessThan(25, max($small));
    }
}
