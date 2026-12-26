<?php

namespace Tests\Unit;

use App\Models\Cart;
use App\Models\Item;
use App\Models\ItemCampaign;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What belongs to a product is saved under its full class name, and must be found there. */
class ProductTypeNameTest extends VendorApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['item_campaigns' => 'title name store_id module_id image status', 'users' => 'f_name l_name phone image'] as $table => $columns) {
            Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        DB::table('item_campaigns')->insert(['id' => 1, 'title' => 'Campaign 1', 'store_id' => 1, 'module_id' => 1, 'status' => 1]);
        app()->setLocale('ar');
    }

    private function translate(int $id, string $key, string $value, string $type = Item::class): void
    {
        DB::table('translations')->insert(['translationable_type' => $type, 'translationable_id' => $id, 'locale' => 'ar', 'key' => $key, 'value' => $value]);
    }

    public function test_translations_taxes_and_photo_storage_are_found(): void
    {
        $this->translate(1, 'name', 'حليب');
        $this->translate(1, 'title', 'عرض', ItemCampaign::class);
        DB::table('taxables')->insert(['taxable_type' => Item::class, 'taxable_id' => 1, 'tax_id' => 4]);
        DB::table('storages')->insert(['data_type' => Item::class, 'data_id' => 1, 'key' => 'image', 'value' => 's3']);

        $item = Item::withoutGlobalScopes()->with('taxVats', 'storage')->find(1);

        $this->assertSame('حليب', $item->name);
        $this->assertSame('I1', $item->getRawOriginal('name'));
        $this->assertSame(['4'], $item->taxVats->pluck('tax_id')->map(fn ($id) => (string) $id)->all());
        $this->assertSame(['s3'], $item->storage->pluck('value')->all());
        $this->assertSame(['عرض'], ItemCampaign::withoutGlobalScopes()->find(1)->translations()->pluck('value')->all());
    }

    public function test_the_store_app_gets_the_translated_name(): void
    {
        $this->translate(1, 'name', 'حليب');
        $this->withHeaders(['X-localization' => 'ar']);

        $this->assertSame('حليب', $this->callAs('tok1', 'GET', 'get-items-list')->assertStatus(200)->json('items.0.name'));
        $this->assertSame('حليب', $this->callAs('tok1', 'GET', 'item/reviews')->assertStatus(200)->json('0.item_name'));
    }

    public function test_reviews_of_a_product_with_only_a_translated_description(): void
    {
        $this->translate(1, 'description', 'وصف');

        $this->withHeaders(['X-localization' => 'ar']);
        $this->assertSame('I1', $this->callAs('tok1', 'GET', 'item/reviews')->assertStatus(200)->json('0.item_name'));
    }

    public function test_cart_lines_keep_the_name_that_checkout_knows(): void
    {
        ItemCampaign::withoutGlobalScopes()->find(1)->carts()->save(new Cart(['item_id' => 1]));
        Item::withoutGlobalScopes()->find(1)->carts()->save(new Cart(['item_id' => 1]));

        $this->assertSame(['App\Models\ItemCampaign', 'App\Models\Item'], DB::table('carts')->orderBy('id')->pluck('item_type')->all());
    }

    public function test_older_cart_lines_still_open_and_are_renamed(): void
    {
        DB::table('carts')->insert([['item_id' => 1, 'item_type' => 'ItemCampaign'], ['item_id' => 1, 'item_type' => 'Item'], ['item_id' => 1, 'item_type' => Item::class]]);
        $classes = fn () => Cart::orderBy('id')->get()->map(fn ($line) => $line->item()->withoutGlobalScopes()->first()::class)->all();
        $expected = [ItemCampaign::class, Item::class, Item::class];

        $this->assertSame($expected, $classes());
        (require database_path('migrations/2026_12_26_000001_use_full_type_names_in_carts.php'))->up();
        $this->assertSame($expected, $classes());
        $this->assertSame($expected, DB::table('carts')->orderBy('id')->pluck('item_type')->all());
    }

    public function test_deleting_a_product_removes_what_belongs_to_it(): void
    {
        $this->translate(1, 'name', 'حليب');
        $this->translate(2, 'name', 'خبز');
        DB::table('taxables')->insert(['taxable_type' => Item::class, 'taxable_id' => 1, 'tax_id' => 4]);
        DB::table('carts')->insert(['item_id' => 1, 'item_type' => Item::class]);

        $this->callAs('tok1', 'DELETE', 'item/delete?id=1')->assertStatus(200);

        $this->assertSame(['خبز'], DB::table('translations')->pluck('value')->all());
        $this->assertSame([0, 0], [DB::table('taxables')->count(), DB::table('carts')->count()]);
    }
}
