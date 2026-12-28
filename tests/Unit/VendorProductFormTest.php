<?php

namespace Tests\Unit;

use App\Models\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** The dashboard's full product form and add-ons (RD-7), through their real addresses. Store 1 is signed in; item 2 is store 2's. */
class VendorProductFormTest extends VendorApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['attributes' => 'name', 'common_conditions' => 'name', 'brands' => 'name', 'system_tax_setups' => 'is_active tax_payer is_default tax_type', 'currencies' => 'currency_code currency_symbol', 'addon_categories' => 'name status',
            'orders' => 'store_id order_status', 'order_details' => 'order_id item_id quantity', 'users' => 'f_name l_name image'] as $table => $columns) {
            Schema::create($table, function ($t) use ($columns) {
                $t->id();
                array_map(fn ($column) => $t->string($column)->nullable(), explode(' ', $columns));
                $t->timestamps();
            });
        }
        Schema::table('items', fn ($t) => $t->string('is_ramadan_featured')->nullable());
        Schema::table('temp_products', function ($t) {
            foreach (['description', 'slug', 'veg', 'recommended', 'organic', 'is_halal', 'stock', 'maximum_cart_quantity', 'available_time_starts', 'available_time_ends', 'basic', 'common_condition_id', 'brand_id', 'note', 'is_ramadan_featured'] as $column) {
                $t->string($column)->nullable();
            }
        });
        DB::table('temp_products')->delete();
        DB::table('stores')->update(['store_business_model' => 'commission']);
        DB::table('attributes')->insert([['id' => 3, 'name' => 'Colour'], ['id' => 5, 'name' => 'Size']]);
        DB::table('categories')->insert([
            ['id' => 10, 'name' => 'Clothes', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => null], ['id' => 11, 'name' => 'Shirts', 'parent_id' => 10, 'module_id' => 1, 'status' => 1, 'store_id' => null],
            ['id' => 30, 'name' => 'Theirs', 'parent_id' => 0, 'module_id' => 1, 'status' => 1, 'store_id' => 2],
        ]);
        DB::table('items')->where('id', 1)->update(['category_id' => 11, 'category_ids' => json_encode([['id' => '10', 'position' => 1], ['id' => '11', 'position' => 2]]), 'description' => '<p>Soft &amp; warm</p>', 'image' => 'one.png']);
        Storage::disk('public')->put('product/one.png', 'the old photo');
        Model::clearBootedModels();
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function send(array $input, ?int $id = null, bool $photo = false)
    {
        foreach (['choices', 'variants', 'options'] as $list) {
            $input[$list] = json_encode($input[$list] ?? []);
        }

        return $this->post('/vendor-panel/item/form' . ($id ? "/$id" : ''), $input + ($photo ? ['image' => $this->photo()] : []), ['Accept' => 'application/json']);
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('a.jpg', 60, 60);
    }

    private function item(int $id = 1): object
    {
        return DB::table('items')->find($id);
    }

    private function shirt(array $more = []): array
    {
        return $more + ['name' => 'Shirt', 'category_id' => 11, 'price' => 100, 'stock' => 4];
    }

    private function codes($answer): array
    {
        return array_column($answer->assertStatus(422)->json('errors'), 'code');
    }

    private function approval(array $rules): void
    {
        DB::table('business_settings')->where('key', 'product_approval')->update(['value' => '1']);
        DB::table('business_settings')->updateOrInsert(['key' => 'product_approval_datas'], ['value' => json_encode(array_fill_keys($rules, 1))]);
    }

    public function test_the_pages_open(): void
    {
        $this->get('/vendor-panel/item/add-new')->assertOk()->assertSee('Clothes › Shirts')->assertDontSee('Theirs')->assertDontSee('jquery', false);
        $this->get('/vendor-panel/item/edit/1')->assertOk()->assertSee('Soft &amp; warm', false)->assertDontSee('&lt;p&gt;', false);
        $this->get('/vendor-panel/item/view/1')->assertOk()->assertSee('Clothes › Shirts')->assertDontSee('jquery', false);
        $this->assertContains($this->get('/vendor-panel/item/edit/2')->status(), [302, 403, 404]);
    }

    public function test_a_product_with_sizes_is_added(): void
    {
        $sizes = ['choices' => [['id' => 5, 'options' => ['S', 'Large 1.5']], ['id' => 3, 'options' => ['أزرق']]], 'variants' => [['type' => 'S-أزرق', 'price' => 90, 'stock' => 2], ['type' => 'Large1.5-أزرق', 'price' => 120, 'stock' => 3]]];
        $id = $this->send($this->shirt($sizes + ['price' => null, 'tags' => ['summer', 'summer'], 'names' => ['ar' => 'قميص']]), null, true)->assertOk()->assertJson(['waiting' => false])->json('id');

        $item = $this->item($id);
        $this->assertEquals([90, 5, 11], [$item->price, $item->stock, $item->category_id], 'the lowest price, all pieces together');
        $this->assertEquals($sizes['variants'], json_decode($item->variations, true));
        $this->assertSame(['5', '3'], json_decode($item->attributes, true));
        $this->assertSame(['S', 'Large 1.5'], json_decode($item->choice_options, true)[0]['options']);
        $this->assertSame(1, DB::table('item_tag')->where('item_id', $id)->count());
        $this->assertSame(1, $item->store_id * 1);
    }

    public function test_wrong_values_are_named_and_nothing_is_saved(): void
    {
        $this->assertEqualsCanonicalizing(['name', 'category_id', 'price', 'image'], $this->codes($this->send([])));
        $this->assertSame(['category_id'], $this->codes($this->send($this->shirt(['category_id' => 30]), null, true)));
        $this->assertSame(['discount'], $this->codes($this->send($this->shirt(['discount' => 100, 'discount_type' => 'percent']), null, true)));
        $this->assertSame(['discount'], $this->codes($this->send($this->shirt(['discount' => 100, 'discount_type' => 'amount']), null, true)));
        $two = ['id' => 5, 'options' => ['S', 'M']];
        $this->assertSame(['choices'], $this->codes($this->send($this->shirt(['choices' => [$two], 'variants' => [['type' => 'S', 'price' => 5]]]), null, true)), 'M has no price');
        $this->assertSame(['choices'], $this->codes($this->send($this->shirt(['choices' => [['id' => 5, 'options' => ['S', 'S ']]], 'variants' => [['type' => 'S', 'price' => 5]]]), null, true)));
        $many = ['name' => 'Extras', 'type' => 'multi', 'required' => false, 'values' => [['label' => 'Egg']]];
        $this->assertSame(['options'], $this->codes($this->send($this->shirt(['options' => [$many + ['max' => 2]]]), null, true)));
        $this->assertSame(['addons'], $this->codes($this->send($this->shirt(['addons' => [2]]), null, true)), "another store's extra");
        $this->assertContains($this->send($this->shirt(), 2)->status(), [302, 403, 404]);
        $this->assertSame([2, 'I2'], [DB::table('items')->count(), $this->item(2)->name]);
    }

    public function test_questions_to_the_customer_are_saved(): void
    {
        DB::table('modules')->update(['module_type' => 'food']);
        $id = $this->send(['name' => 'Burger', 'category_id' => 11, 'price' => 80, 'addons' => [1], 'options' => [
            ['name' => 'Size', 'type' => 'single', 'required' => true, 'values' => [['label' => 'S'], ['label' => 'L', 'price' => 20]]],
            ['name' => 'Extras', 'type' => 'multi', 'required' => true, 'values' => [['label' => 'Egg', 'price' => 5], ['label' => 'Ham']]],
        ]])->assertOk()->json('id');
        [$size, $extras] = json_decode($this->item($id)->food_variations, true);
        $this->assertSame(['on', 0, 0, '20'], [$size['required'], $size['min'], $size['max'], $size['values'][1]['optionPrice']]);
        $this->assertSame([1, 2], [$extras['min'], $extras['max']], 'has to answer, as many as there are');
        $this->assertSame(['1'], json_decode($this->item($id)->add_ons, true));
    }

    public function test_an_untouched_product_stays_as_it_is(): void
    {
        $was = $this->item();
        $this->send(['name' => 'I1', 'description' => 'Soft & warm', 'category_id' => 11, 'price' => 50, 'stock' => 7, 'from' => '00:00', 'to' => '23:59'], 1)->assertOk();
        $now = $this->item();
        foreach (['name', 'description', 'category_id', 'category_ids', 'price', 'stock', 'variations', 'choice_options', 'attributes', 'image', 'status', 'store_id'] as $column) {
            $this->assertEquals($was->$column, $now->$column, $column);
        }
    }

    /** As a file can bring them: prices per size, but not the kinds they belong to. */
    public function test_sizes_without_kinds_are_not_lost(): void
    {
        DB::table('items')->where('id', 1)->update(['variations' => json_encode([['type' => '100 g', 'price' => 50, 'stock' => 3], ['type' => '200 g', 'price' => 90, 'stock' => 4]]), 'category_ids' => '[{"id":"77","position":1}]']);
        $start = (new \App\Services\StoreProductForm(\App\Models\Store::find(1)))->start(\App\Models\Item::withoutGlobalScopes()->find(1));
        $this->assertSame([['id' => 5, 'options' => ['100g', '200g']]], $start['choices'], 'shown as sizes');
        $this->send(['name' => 'I1', 'category_id' => 11, 'choices' => $start['choices'], 'variants' => $start['variants']], 1)->assertOk();
        $this->assertEquals([['type' => '100g', 'price' => 50, 'stock' => 3], ['type' => '200g', 'price' => 90, 'stock' => 4]], json_decode($this->item()->variations, true));
        $this->assertEquals([11, 7], [$this->item()->category_id, $this->item()->stock], 'the category shown, not the one in the wrong path');
    }

    public function test_a_waiting_change_keeps_its_photo_and_a_refused_product_is_sent_again(): void
    {
        $this->approval(['Update_product_price', 'Add_new_product']);
        $this->send(['name' => 'I1', 'category_id' => 11, 'price' => 60], 1, true)->assertOk()->assertJson(['waiting' => true]);
        $photo = DB::table('temp_products')->value('image');
        $this->send(['name' => 'I1', 'category_id' => 11, 'price' => 61, 'temp' => 1], 1)->assertOk()->assertJson(['waiting' => true]);
        $this->assertSame([$photo, 61, 50], [DB::table('temp_products')->value('image'), DB::table('temp_products')->value('price') * 1, $this->item()->price * 1]);
        $this->get('/vendor-panel/item/pending/item/list')->assertOk()->assertSee('I1');

        $this->send(['name' => 'I1', 'category_id' => 11, 'price' => 50, 'temp' => 1], 1)->assertOk()->assertJson(['waiting' => false]);
        $this->assertSame(0, DB::table('temp_products')->count(), 'back at the old price nothing waits');

        $id = $this->send($this->shirt(), null, true)->assertOk()->assertJson(['waiting' => true])->json('id');
        DB::table('temp_products')->update(['is_rejected' => 1, 'note' => 'Unclear']);
        $this->send($this->shirt(['temp' => 1]), $id)->assertOk()->assertJson(['waiting' => true]);
        $this->assertSame([0, 0], [DB::table('temp_products')->value('is_rejected') * 1, $this->item($id)->is_approved]);
    }

    public function test_a_product_without_a_photo_gets_no_broken_one_while_it_waits(): void
    {
        DB::table('modules')->update(['module_type' => 'food']);
        $this->approval(['Add_new_product']);
        $this->send(['name' => 'Tea', 'category_id' => 11, 'price' => 8])->assertOk()->assertJson(['waiting' => true]);
        $this->assertNull(DB::table('temp_products')->value('image'));
    }

    public function test_extras_are_added_changed_and_deleted(): void
    {
        DB::table('modules')->update(['module_type' => 'food']);
        $this->postJson('/vendor-panel/addon/store', ['name' => '', 'price' => 5])->assertStatus(422);
        $this->postJson('/vendor-panel/addon/store', ['name' => 'Tahini', 'price' => 7.5])->assertOk();
        $id = DB::table('add_ons')->where('name', 'Tahini')->value('id');
        $this->postJson("/vendor-panel/addon/update/$id", ['name' => 'Tahini', 'price' => 9])->assertOk();
        $this->assertEquals([9, 1], [DB::table('add_ons')->where('id', $id)->value('price'), DB::table('add_ons')->where('id', $id)->value('store_id')]);
        $this->deleteJson("/vendor-panel/addon/delete/$id")->assertOk();
        $this->deleteJson('/vendor-panel/addon/delete/2');
        $this->assertSame(['A1', 'A2'], DB::table('add_ons')->pluck('name')->all());
    }
}
