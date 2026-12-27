<?php

namespace Tests\Unit;

use App\Models\Item;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** VD-3: the dashboard's product list, through its real addresses. Store 1 is signed in; item 2 is store 2's. */
class VendorPanelMenuTest extends VendorApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Model::clearBootedModels();
        foreach (['system_tax_setups' => 'is_active tax_payer is_default tax_type', 'currencies' => 'currency_code currency_symbol',
            'orders' => 'store_id order_status created_at', 'order_details' => 'order_id item_id quantity'] as $table => $columns) {
            Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
            });
        }
        DB::table('stores')->update(['store_business_model' => 'commission']);
        DB::table('store_configs')->insert(['store_id' => 1, 'minimum_stock_for_warning' => 3]);
        DB::table('categories')->insert([
            ['id' => 10, 'name' => 'Dairy', 'parent_id' => 0, 'module_id' => 1], ['id' => 11, 'name' => 'Milk', 'parent_id' => 10, 'module_id' => 1],
            ['id' => 12, 'name' => 'Cheese', 'parent_id' => 10, 'module_id' => 1], ['id' => 20, 'name' => 'Bakery', 'parent_id' => 0, 'module_id' => 1],
        ]);
        $base = (array) DB::table('items')->find(1);
        DB::table('items')->where('id', 1)->delete();
        foreach ([[101, 'Milk 1L', 11, 2, 1, 1], [102, 'Feta', 12, 40, 1, 0], [103, 'Butter', 10, 9, 0, 1], [104, 'Bread', 20, 9, 1, 1], [105, 'Gift', null, 9, 1, 0]] as [$id, $name, $category, $stock, $status, $veg]) {
            DB::table('items')->insert(['id' => $id, 'name' => $name, 'category_id' => $category, 'stock' => $stock, 'status' => $status, 'veg' => $veg, 'recommended' => 0, 'slug' => "s$id"] + $base);
        }
        DB::table('items')->where('id', 2)->update(['category_id' => 11]);
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function read(string $path, array $input = []): array
    {
        return $this->getJson("/vendor-panel/item/menu/$path?" . http_build_query($input))->assertOk()->json();
    }

    private function change(array $input)
    {
        return $this->putJson('/vendor-panel/item/menu/status', $input);
    }

    private function on(): array
    {
        return DB::table('items')->where('status', 1)->orderBy('id')->pluck('id')->all();
    }

    public function test_summary_has_the_subcategories(): void
    {
        $summary = $this->read('summary');

        $this->assertSame([5, 4, 1, 1], [$summary['total'], $summary['available'], $summary['low'], $summary['out']]);
        $dairy = collect($summary['categories'])->firstWhere('id', 10);
        $this->assertSame([3, 1], [$dairy['total'], $dairy['out']]);
        $this->assertSame([
            ['id' => 12, 'name' => 'Cheese', 'total' => 1, 'available' => 1, 'low' => 0, 'ran_out' => 0, 'hidden' => 0, 'out' => 0],
            ['id' => 11, 'name' => 'Milk', 'total' => 1, 'available' => 1, 'low' => 1, 'ran_out' => 0, 'hidden' => 0, 'out' => 0],
        ], $dairy['subs']);
        $this->assertSame([], collect($summary['categories'])->firstWhere('id', 0)['subs']);
        $this->assertSame(3, $this->read('summary', ['type' => 'veg'])['total']);
    }

    public function test_rows_have_what_the_table_shows(): void
    {
        DB::table('system_tax_setups')->insert(['is_active' => 1, 'tax_payer' => 'vendor', 'is_default' => 1, 'tax_type' => 'product_wise']);
        DB::table('taxes')->insert(['id' => 1, 'name' => 'VAT', 'tax_rate' => 14]);
        DB::table('taxables')->insert(['taxable_type' => Item::class, 'taxable_id' => 101, 'tax_id' => 1]);
        $rows = collect($this->read('items')['items'])->keyBy('id');

        $this->assertSame([105, 104, 103, 102, 101], $rows->keys()->all());
        $this->assertSame(['Milk', null], [$rows[101]['category_name'], $rows[105]['category_name']]);
        $this->assertEquals(50, $rows[101]['price']);
        $this->assertSame([['VAT (14%)'], []], [$rows[101]['taxes'], $rows[102]['taxes']]);
    }

    public function test_lists_and_changes_follow_the_subcategory_and_type(): void
    {
        $ids = fn (array $rule) => array_column($this->read('items', $rule)['items'], 'id');
        $this->assertSame([101], $ids(['category_id' => 10, 'sub_category_id' => 11]));
        $this->assertSame([103, 101], $ids(['category_id' => 10, 'type' => 'veg']));
        $this->assertSame([105, 102], $ids(['type' => 'non_veg']));

        // "All in this list" changes the list and nothing outside it.
        $this->change(['status' => 0, 'all' => ['category_id' => 10, 'sub_category_id' => 11], 'expected' => 1])->assertOk()->assertJson(['changed_ids' => [101]]);
        $this->assertSame([2, 102, 104, 105], $this->on());
        $this->change(['status' => 0, 'all' => ['type' => 'non_veg', 'filter' => 'available'], 'except' => [105], 'expected' => 1])->assertOk();
        $this->assertSame([2, 104, 105], $this->on());
    }

    public function test_a_whole_category_goes_off_and_undo_brings_back_only_what_changed(): void
    {
        $before = $this->on();
        $changed = $this->change(['status' => 0, 'for' => '2h', 'all' => ['category_id' => 10, 'filter' => 'available'], 'expected' => 2])->assertOk()->json();
        $this->assertSame([2, 104, 105], $this->on());
        $this->assertNotNull($changed['available_again_at']);

        $this->change(['status' => 1, 'ids' => $changed['changed_ids']])->assertOk();
        $this->assertSame($before, $this->on(), 'Butter was off before and stays off');
    }

    public function test_a_list_that_changed_since_is_not_switched(): void
    {
        $this->change(['status' => 0, 'all' => ['category_id' => 10], 'expected' => 7])->assertStatus(409)->assertJson(['matching' => 3]);
        $this->assertSame([2, 101, 102, 104, 105], $this->on());
    }

    public function test_another_stores_product_is_neither_shown_nor_changed(): void
    {
        $before = DB::table('items')->find(2);
        $this->assertSame([], $this->read('items', ['ids' => '2'])['items']);
        $this->change(['status' => 0, 'ids' => [2]])->assertOk()->assertJson(['changed_ids' => []]);
        $this->putJson('/vendor-panel/item/menu/recommended', ['id' => 2, 'recommended' => true])->assertStatus(404);
        $this->assertEquals($before, DB::table('items')->find(2));
    }

    public function test_recommended_needs_the_right_to_manage_products(): void
    {
        $this->putJson('/vendor-panel/item/menu/recommended', ['id' => 101, 'recommended' => true])->assertOk();
        $this->assertEquals(1, DB::table('items')->where('id', 101)->value('recommended'));

        DB::table('stores')->where('id', 1)->update(['item_section' => 0]);
        $this->actingAs(Vendor::find(1), 'vendor');
        $this->putJson('/vendor-panel/item/menu/recommended', ['id' => 101, 'recommended' => false])->assertStatus(403);
        $this->change(['status' => 0, 'ids' => [101]])->assertStatus(403);
        $this->assertContains(101, $this->on());
    }

    public function test_the_plan_limit_holds(): void
    {
        DB::table('stores')->where('id', 1)->update(['store_business_model' => 'subscription']);
        DB::table('store_subscriptions')->where('store_id', 1)->update(['max_product' => 4]);
        $this->actingAs(Vendor::find(1), 'vendor');
        $this->change(['status' => 1, 'ids' => [103]])->assertStatus(403);
        $this->assertNotContains(103, $this->on());
    }

    public function test_a_stock_count_is_saved_and_moves_products_on_and_off(): void
    {
        DB::table('items')->where('id', 103)->update(['stock' => 0]);
        DB::table('items')->where('id', 105)->update(['variations' => '[{"type":"A","price":1,"stock":9}]']);
        $before = DB::table('items')->find(2);

        $answer = $this->putJson('/vendor-panel/item/menu/stock', ['counts' => [['id' => 101, 'stock' => 0], ['id' => 103, 'stock' => 6], ['id' => 105, 'stock' => 1], ['id' => 2, 'stock' => 1]]])->assertOk()->json();

        $this->assertSame([['id' => 101, 'stock' => 0, 'status' => 0], ['id' => 103, 'stock' => 6, 'status' => 1]], $answer['saved']);
        $this->assertSame([['id' => 105, 'reason' => 'has_variations'], ['id' => 2, 'reason' => 'not_found']], $answer['failed']);
        $this->assertSame([2, 102, 103, 104, 105], $this->on());
        $this->assertEquals($before, DB::table('items')->find(2));
        $this->putJson('/vendor-panel/item/menu/stock', ['counts' => [['id' => 101, 'stock' => -1]]])->assertStatus(403);
    }

    public function test_the_low_stock_alert_is_this_stores_own(): void
    {
        DB::table('store_configs')->insert(['store_id' => 2, 'minimum_stock_for_warning' => 1]);
        $this->putJson('/vendor-panel/item/menu/low-alert', ['low_at' => 9])->assertOk()->assertJson(['low_at' => 9]);
        $this->putJson('/vendor-panel/item/menu/low-alert', ['low_at' => -1])->assertStatus(403);

        $this->assertEquals([1 => 9, 2 => 1], DB::table('store_configs')->pluck('minimum_stock_for_warning', 'store_id')->all());
        $this->actingAs(Vendor::find(1), 'vendor');
        $this->assertSame(3, $this->read('summary')['low']);
    }

    public function test_the_stock_window_accepts_zero(): void
    {
        $save = fn (array $input) => $this->post('/vendor-panel/item/stock-update', $input);
        $item = fn (int $id) => DB::table('items')->find($id);

        $save(['product_id' => 101, 'current_stock' => 0])->assertRedirect();
        $this->assertEquals([0, 0], [$item(101)->stock, $item(101)->status]);
        $save(['product_id' => 101, 'current_stock' => 5]);
        $this->assertEquals([5, 1], [$item(101)->stock, $item(101)->status]);

        // Each choice has its own; the total is counted here, whatever is sent. Spaces and dots arrive as "_".
        DB::table('items')->where('id', 102)->update(['variations' => '[{"type":"Big 1.5","price":10,"stock":4,"sku":"x"},{"type":"Small","price":7,"stock":4}]']);
        $save(['product_id' => 102, 'current_stock' => 999, 'type' => ['Big 1.5', 'Small'], 'price_0_Big_1_5' => '12.5', 'stock_0_Big_1_5' => 0, 'price_1_Small' => 7, 'stock_1_Small' => 3]);
        $this->assertEquals([['type' => 'Big 1.5', 'price' => 12.5, 'stock' => 0, 'sku' => 'x'], ['type' => 'Small', 'price' => 7, 'stock' => 3]], json_decode($item(102)->variations, true));
        $this->assertEquals(3, $item(102)->stock);
        $save(['product_id' => 2, 'current_stock' => 0])->assertStatus(404);
    }

    public function test_the_low_stock_list_opens_the_stock_count(): void
    {
        $this->get('/vendor-panel/item/stock-limit-list')->assertRedirect(route('vendor.item.stock-count', ['filter' => 'low']));
        DB::table('modules')->update(['module_type' => 'food']);
        $this->actingAs(Vendor::find(1), 'vendor');
        $this->get('/vendor-panel/item/stock-count')->assertRedirect(route('vendor.item.list'));
    }

    public function test_signed_out_gets_nothing(): void
    {
        auth('vendor')->logout();
        $this->assertNotSame(200, $this->getJson('/vendor-panel/item/menu/items')->getStatusCode());
        $this->assertNotSame(200, $this->change(['status' => 0, 'ids' => [101]])->getStatusCode());
        $this->assertContains(101, $this->on());
    }
}
