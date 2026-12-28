<?php

namespace Tests\Unit;

use App\Models\Item;
use App\Models\Store;
use App\Services\Search\CustomerSearches;
use App\Services\StoreMenuService;
use App\Services\StoreStockSpeed;
use App\Services\StoreTips;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What Home's two tips stand on (RD-7): products that keep running out, and what customers searched for in vain. */
class VendorHomeTipsTest extends VendorApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_12_31_000002_create_store_tip_tables.php'))->up();
        foreach (['translations' => 'translationable_type translationable_id locale key value', 'tags' => 'tag', 'item_tag' => 'item_id tag_id', 'orders' => 'store_id order_status', 'order_details' => 'order_id item_id quantity'] as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        config(['module.grocery.stock' => true]);
        Model::clearBootedModels();
        cache()->flush();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function store(): Store
    {
        return Store::withoutGlobalScopes()->find(1);
    }

    private function search(string $words, string $ip, ?int $module = null, array $with = []): void
    {
        $request = Request::create('/api/v1/items/search', 'GET', ['name' => $words] + $with, server: ['REMOTE_ADDR' => $ip, 'HTTP_ZONEID' => '[' . ($this->store()->zone_id ?: 1) . ']']);
        CustomerSearches::note($request, $module ?? $this->store()->module_id);
        $this->app->terminate();
        (fn () => $this->terminatingCallbacks = [])->call($this->app); // each request is a new one
    }

    private function found(): ?array
    {
        CustomerSearches::look(1);

        return CustomerSearches::missing($this->store());
    }

    public function test_letters_typed_one_after_the_other_are_one_search_and_no_customer_is_named(): void
    {
        foreach (['oa', 'oat', 'oat m', 'Oat Milk', 'oat mil'] as $words) {
            $this->search($words, '1.1.1.1');
        }
        $this->search('rice', '1.1.1.1');
        $this->assertSame(['oat milk', 'rice'], DB::table('customer_searches')->pluck('words')->all());
        $this->assertStringNotContainsString('1.1.1.1', json_encode(DB::table('customer_searches')->get()));

        foreach (['12345', 'ab', str_repeat('long words ', 6)] as $words) {
            $this->search($words, '2.2.2.2');
        }
        $this->search('next page', '2.2.2.2', null, ['offset' => 2]);
        $this->assertSame(2, DB::table('customer_searches')->count());
    }

    public function test_a_store_hears_what_three_people_nearby_looked_for_and_it_does_not_sell(): void
    {
        DB::table('stores')->where('id', 1)->update(['zone_id' => 1, 'module_id' => 1]);
        foreach (['1.1.1.1', '2.2.2.2'] as $ip) {
            $this->search('oat milk', $ip, 1);
        }
        $this->search('oat milk', '2.2.2.2', 1);
        $this->assertNull($this->found());
        $this->search('oat milk', '3.3.3.3', 99); // another kind of store
        $this->assertNull($this->found());
        $this->search('oat milk', '4.4.4.4', 1);
        $this->assertSame(['words' => 'oat milk', 'people' => 3], $this->found());

        // Sold now, even while it is switched off: nothing to add.
        $item = Item::withoutGlobalScopes()->where('store_id', 1)->first();
        DB::table('items')->where('id', $item->id)->update(['name' => 'Milk of cows', 'status' => 0]);
        $this->assertNotNull($this->found());
        $item->refresh()->update(['name' => 'Oat milk 1 L']);
        $this->assertNull(CustomerSearches::missing($this->store())); // looked again by itself
    }

    public function test_names_of_stores_and_searches_inside_another_store_are_left_out(): void
    {
        DB::table('stores')->where('id', 1)->update(['zone_id' => 1, 'module_id' => 1]);
        DB::table('stores')->where('id', 2)->update(['zone_id' => 1, 'name' => 'Koshary Corner']);
        foreach (['1.1.1.1', '2.2.2.2', '3.3.3.3'] as $ip) {
            $this->search('koshary corner', $ip, 1);
            $this->search('vanilla beans', $ip, 1, ['store_id' => 2]);
        }
        $this->assertNull($this->found());
        foreach (['1.1.1.1', '2.2.2.2', '3.3.3.3'] as $ip) {
            $this->search('green tea', $ip, 1, ['store_id' => 1]);
        }
        $this->assertSame('green tea', $this->found()['words']);

        StoreTips::skip(1, CustomerSearches::tip('green tea'));
        $this->assertNull(CustomerSearches::missing($this->store()));
        $this->assertSame([], StoreTips::skipped(2));
    }

    public function test_running_out_is_written_once_a_day_and_leads_to_a_higher_alert(): void
    {
        $item = Item::withoutGlobalScopes()->where('store_id', 1)->first();
        DB::table('items')->where('id', $item->id)->update(['stock' => 2, 'status' => 1]);
        $item->refresh();
        foreach ([1, 0, 4, 0] as $stock) {
            $item->stock = $stock;
            $item->save();
        }
        $this->assertSame(1, DB::table('item_run_outs')->count());

        $menu = $this->createMock(StoreMenuService::class);
        $lowAt = 4;
        $menu->method('lowAt')->willReturnCallback(function () use (&$lowAt) { return $lowAt; });
        $menu->method('rows')->willReturn([['id' => $item->id, 'name' => 'Milk']]);
        $speed = $this->createMock(StoreStockSpeed::class);
        $speed->method('perDay')->willReturn(6.0);
        $unknown = $this->createMock(StoreStockSpeed::class);
        $this->assertNull(StoreTips::runsOut($menu, $speed, 1));
        foreach ([1, 2] as $days) {
            DB::table('item_run_outs')->insert(['store_id' => 1, 'item_id' => $item->id, 'day' => now()->subDays($days)->toDateString()]);
        }
        $tip = StoreTips::runsOut($menu, $speed, 1);
        $this->assertSame([$item->id, 3, 12], [$tip['id'], $tip['times'], $tip['alert']]);
        $this->assertNull(StoreTips::runsOut($menu, $speed, 2));
        $this->assertNull(StoreTips::runsOut($menu, $unknown, 1));
        $lowAt = 12; // the alert was raised: not asked for again
        $this->assertNull(StoreTips::runsOut($menu, $speed, 1));
        $lowAt = 4;

        StoreTips::skip(1, "alert:$item->id");
        $this->assertNull(StoreTips::runsOut($menu, $speed, 1));
    }

    public function test_old_rows_go(): void
    {
        $this->search('oat milk', '1.1.1.1', 1);
        DB::table('item_run_outs')->insert(['store_id' => 1, 'item_id' => 1, 'day' => now()->subDays(61)->toDateString()]);
        StoreTips::skip(1, 'search:x');
        $this->travel(15)->days();
        StoreTips::forgetOld();
        $this->assertSame([0, 0, 1], [DB::table('customer_searches')->count(), DB::table('item_run_outs')->count(), DB::table('store_skipped_tips')->count()]);
    }
}
