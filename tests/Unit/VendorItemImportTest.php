<?php

namespace Tests\Unit;

use App\Jobs\ProcessItemImport;
use App\Models\ItemImport;
use App\Models\Vendor;
use App\Services\ItemImportService;
use App\Services\SheetDownload;
use App\Services\SheetRows;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** VD-2: product files uploaded in the dashboard, from the form to the saved products. */
class VendorItemImportTest extends VendorApiTestCase
{
    private const HEAD = ['Name', 'CategoryId', 'SubCategoryId', 'Price', 'Stock'];

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $columns = [
            'item_imports' => 'store_id action original_name path status message finished_at',
            'item_import_problems' => 'item_import_id line product reason value',
        ];
        foreach ($columns as $table => $names) {
            Schema::create($table, function ($t) use ($names, $table) {
                $t->id();
                foreach (explode(' ', $names) as $name) {
                    $name === 'line' ? $t->integer($name) : $t->string($name)->nullable();
                }
                if ($table === 'item_imports') {
                    $t->integer('total')->nullable();
                    foreach (['handled', 'added', 'updated', 'unchanged', 'for_approval', 'skipped'] as $count) {
                        $t->integer($count)->default(0);
                    }
                }
                $t->timestamps();
            });
        }
        foreach (['description', 'slug', 'stock', 'veg', 'organic', 'is_halal', 'recommended', 'available_time_starts', 'available_time_ends', 'maximum_cart_quantity'] as $column) {
            Schema::hasColumn('temp_products', $column) || Schema::table('temp_products', fn ($t) => $t->string($column)->nullable());
        }
        DB::table('stores')->update(['store_business_model' => 'commission']);
        DB::table('units')->insert(['id' => 1, 'unit' => 'kg']);
        DB::table('categories')->insert([
            ['id' => 1, 'name' => 'Food', 'parent_id' => 0, 'module_id' => 1, 'store_id' => null], ['id' => 2, 'name' => 'Rice', 'parent_id' => 1, 'module_id' => 1, 'store_id' => null],
            ['id' => 3, 'name' => 'Other module', 'parent_id' => 0, 'module_id' => 9, 'store_id' => null], ['id' => 4, 'name' => 'Of store 2', 'parent_id' => 0, 'module_id' => 1, 'store_id' => 2],
        ]);
        DB::table('items')->update(['category_ids' => '[{"id":"1","position":1}]', 'veg' => 0, 'available_time_starts' => '00:00:00', 'available_time_ends' => '23:59:59', 'description' => 'd', 'image' => '']);
        Model::clearBootedModels();
        Bus::fake([ProcessItemImport::class]);
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function send(string $text, string $action, string $name = 'p.csv')
    {
        $path = tempnam(sys_get_temp_dir(), 'vd2');
        file_put_contents($path, $text);
        $response = $this->post('/vendor-panel/item/bulk-import', ['button' => $action, 'products_file' => new UploadedFile($path, $name, null, null, true)]);
        @unlink($path);
        foreach (DB::table('item_imports')->pluck('path') as $saved) {
            $this->files[] = storage_path("app/item-imports/$saved");
        }

        return $response;
    }

    private static function csv(array $head, array ...$rows): string
    {
        $out = fopen('php://memory', 'w+');
        foreach ([$head, ...$rows] as $row) {
            fputcsv($out, $row, ',', '"', '');
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /** Uploads and does the background work at once. */
    private function upload(string $action, array $head, array ...$rows): ItemImport
    {
        $this->send(self::csv($head, ...$rows), $action)->assertRedirect();
        $import = ItemImport::latest('id')->first();
        $this->assertNotNull($import, json_encode(session('toastr::messages')));
        (new ItemImportService())->process($import);

        return $import->fresh();
    }

    private function reasons(ItemImport $import): array
    {
        return $import->problems()->pluck('reason', 'line')->all();
    }

    private function item(int $id): object
    {
        return DB::table('items')->find($id);
    }

    public function test_an_upload_is_answered_at_once_and_the_work_has_its_own_queue(): void
    {
        $this->send(self::csv(self::HEAD, ['Rice', 1, '', 10, 1]), 'import')->assertRedirect(route('vendor.item.bulk-import.show', 1));

        $this->assertSame(2, DB::table('items')->count());
        Bus::assertDispatched(ProcessItemImport::class, fn ($job) => $job->connection === 'imports');
        $this->getJson('/vendor-panel/item/bulk-import/1/status')->assertOk()->assertJson(['status' => 'queued', 'active' => true, 'percent' => 0]);

        // One at a time.
        $this->send(self::csv(self::HEAD, ['Tea', 1, '', 10, 1]), 'import');
        $this->assertSame(1, ItemImport::count());
    }

    public function test_good_rows_are_added_and_wrong_rows_are_listed(): void
    {
        $import = $this->upload('import', [...self::HEAD, 'Discount', 'DiscountType', 'UnitId', 'Status'],
            ['Rice', 1, 2, 10.5, 7, 5, 'percent', 1, 'active'],
            ['', 1, 2, 10, 1],
            ['Tea', 99, '', 10, 1],
            ['Milk', 1, 4, 10, 1],
            ['Jam', 1, '', 'abc', 1],
            ['Oil', 1, '', 10, 1, 10, 'amount'],
            ['Salt', 1, '', 10, 1, '', '', 77],
            ['Taken', 4, '', 10, 1],
            ['قهوة', 2, '', '١٢٫٥', '٣', '', '', '', 'inactive'],
            ['rice ', 1, 2, 11, 1, '', '', 1],
        );

        $this->assertSame(['done', 10, 2, 8], [$import->status, $import->total, $import->added, $import->skipped]);
        $this->assertSame([3 => 'row_missing', 4 => 'row_no_such_category', 5 => 'row_wrong_sub_category', 6 => 'row_wrong_value', 7 => 'row_discount_too_high',
            8 => 'row_no_such_unit', 9 => 'row_no_such_category', 11 => 'row_already_exists'], $this->reasons($import));

        $rice = DB::table('items')->where('name', 'Rice')->first();
        $this->assertEquals([1, 1, 2, 10.5, 7, 1, 1], [$rice->store_id, $rice->module_id, $rice->category_id, $rice->price, $rice->stock, $rice->status, $rice->is_approved]);
        // As text: the customer app looks for the category that way.
        $this->assertSame('[{"id":"1","position":1},{"id":"2","position":2}]', $rice->category_ids);
        $this->assertNotEmpty($rice->slug);

        $coffee = DB::table('items')->where('name', 'قهوة')->first();
        $this->assertEquals([12.5, 3, 0, '[{"id":"1","position":1},{"id":"2","position":2}]'], [$coffee->price, $coffee->stock, $coffee->status, $coffee->category_ids]);
    }

    public function test_the_same_file_twice_adds_nothing_the_second_time(): void
    {
        $this->upload('import', self::HEAD, ['Rice', 1, '', 10, 1], ['Tea', 1, '', 5, 1]);
        $again = $this->upload('import', self::HEAD, ['Rice', 1, '', 10, 1], ['Tea', 1, '', 5, 1], ['Milk', 1, '', 5, 1]);

        $this->assertSame([1, 2], [$again->added, $again->skipped]);
        $this->assertSame(5, DB::table('items')->count());
    }

    public function test_a_run_that_stopped_goes_on_where_it_was(): void
    {
        $this->send(self::csv(self::HEAD, ['A', 1, '', 1, 1], ['B', 1, '', 1, 1], ['C', 1, '', 1, 1]), 'import');
        ItemImport::where('id', 1)->update(['status' => 'running', 'total' => 3, 'handled' => 2, 'added' => 2]);

        (new ItemImportService())->process(ItemImport::find(1));

        $this->assertSame([3, 3, 'done'], [ItemImport::find(1)->handled, ItemImport::find(1)->added, ItemImport::find(1)->status]);
        $this->assertSame(['C'], DB::table('items')->where('id', '>', 2)->pluck('name')->all());
    }

    public function test_an_update_needs_only_the_id_and_what_changes(): void
    {
        $other = $this->item(2);
        $before = $this->item(1);
        $import = $this->upload('update', ['Id', 'Price', 'Name'], [1, 60, ''], [2, 1, 'Taken'], [999, 1, 'New'], ['x', 1, '']);

        $this->assertSame([1, 0, 3], [$import->updated, $import->unchanged, $import->skipped]);
        $this->assertSame([3 => 'row_not_your_product', 4 => 'row_not_your_product', 5 => 'row_not_your_product'], $this->reasons($import));
        $this->assertEquals($other, $this->item(2));
        $this->assertSame(2, DB::table('items')->count());
        $this->assertEquals(array_diff_key((array) $before, ['price' => 1, 'updated_at' => 1]), array_diff_key((array) $this->item(1), ['price' => 1, 'updated_at' => 1]));
        $this->assertEquals(60, $this->item(1)->price);

        $this->assertSame([0, 1], array_values($this->upload('update', ['Id', 'Price'], [1, 60])->only(['updated', 'unchanged'])));
    }

    public function test_stock_moves_a_product_on_and_off_the_menu_unless_the_file_says_the_status(): void
    {
        $this->upload('update', ['Id', 'Stock'], [1, 0]);
        $this->assertEquals([0, 0], [$this->item(1)->stock, $this->item(1)->status]);
        $this->assertNotNull($this->item(1)->unavailable_since);

        $this->upload('update', ['Id', 'Stock'], [1, 4]);
        $this->assertEquals([4, 1, null], [$this->item(1)->stock, $this->item(1)->status, $this->item(1)->unavailable_since]);

        $this->upload('update', ['Id', 'Stock', 'Status'], [1, 0, 'active']);
        $this->assertEquals([0, 1], [$this->item(1)->stock, $this->item(1)->status]);
    }

    public function test_a_new_name_replaces_the_same_old_name_in_a_language(): void
    {
        $row = ['translationable_type' => 'App\Models\Item', 'translationable_id' => 1, 'key' => 'name'];
        DB::table('translations')->insert([$row + ['locale' => 'en', 'value' => 'I1'], $row + ['locale' => 'ar', 'value' => 'منتج']]);

        $this->upload('update', ['Id', 'Name'], [1, 'New name']);

        $this->assertSame(['en' => 'New name', 'ar' => 'منتج'], DB::table('translations')->pluck('value', 'locale')->all());
    }

    public function test_the_plan_limit_stops_new_products_and_keeps_the_rest(): void
    {
        DB::table('stores')->where('id', 1)->update(['store_business_model' => 'subscription']);
        DB::table('store_subscriptions')->where('store_id', 1)->update(['max_product' => 3]);
        $store = \App\Models\Store::withoutGlobalScopes()->find(1);
        $path = storage_path('app/item-imports/vd2-limit.csv');
        @mkdir(dirname($path), 0775, true);
        file_put_contents($this->files[] = $path, self::csv(self::HEAD, ['A', 1, '', 1, 1], ['B', 1, '', 1, 1], ['C', 1, '', 1, 1]));
        $import = ItemImport::create(['store_id' => $store->id, 'action' => 'import', 'original_name' => 'x', 'path' => 'vd2-limit.csv', 'status' => 'queued']);

        (new ItemImportService())->process($import);

        $this->assertSame([2, 1], [$import->fresh()->added, $import->fresh()->skipped]);
        $this->assertSame([4 => 'row_plan_limit'], $this->reasons($import));
        $this->assertEquals(0, DB::table('stores')->where('id', 1)->value('item_section'));
    }

    private function approval(array $rules): void
    {
        DB::table('business_settings')->where('key', 'product_approval')->update(['value' => '1']);
        DB::table('business_settings')->insert(['key' => 'product_approval_datas', 'value' => json_encode($rules)]);
        DB::table('temp_products')->delete();
    }

    public function test_changes_that_need_approval_wait_and_stock_does_not(): void
    {
        $this->approval(['Update_product_price' => 1]);
        DB::table('tags')->insert(['id' => 5, 'tag' => 't']);
        DB::table('item_tag')->insert(['item_id' => 1, 'tag_id' => 5]);
        DB::table('translations')->insert(['translationable_type' => 'App\Models\Item', 'translationable_id' => 1, 'locale' => 'ar', 'key' => 'name', 'value' => 'منتج']);

        $import = $this->upload('update', ['Id', 'Price', 'Stock'], [1, 99, 3], [2, 99, 3]);

        $this->assertSame([1, 1, 1], [$import->updated, $import->for_approval, $import->skipped]);
        $this->assertEquals([50, 3], [$this->item(1)->price, $this->item(1)->stock]);
        $waiting = DB::table('temp_products')->get();
        $this->assertCount(1, $waiting);
        $this->assertEquals([1, 1, 99, 3, '[5]'], [$waiting[0]->item_id, $waiting[0]->store_id, $waiting[0]->price, $waiting[0]->stock, str_replace('"', '', $waiting[0]->tag_ids)]);
        $this->assertSame('منتج', DB::table('translations')->where('translationable_type', 'App\Models\TempProduct')->value('value'));

        // The same change again keeps one waiting copy; a change of name needs no approval here.
        $this->upload('update', ['Id', 'Price'], [1, 98]);
        $this->assertEquals([98], DB::table('temp_products')->pluck('price')->all());
        $this->assertSame(0, $this->upload('update', ['Id', 'Name'], [1, 'N'])->for_approval);
        $this->assertSame('N', $this->item(1)->name);
    }

    public function test_new_products_wait_for_approval_when_the_admin_wants_it(): void
    {
        $this->approval(['Add_new_product' => 1]);
        $import = $this->upload('import', self::HEAD, ['Rice', 1, '', 10, 1]);

        $this->assertSame([1, 1], [$import->added, $import->for_approval]);
        $item = DB::table('items')->where('name', 'Rice')->first();
        $this->assertEquals(0, $item->is_approved);
        $this->assertEquals([$item->id], DB::table('temp_products')->pluck('item_id')->all());
    }

    public function test_a_linked_product_keeps_the_catalogue_name(): void
    {
        DB::table('items')->where('id', 1)->update(['catalog_product_id' => 8]);
        $this->upload('update', ['Id', 'Name', 'Price'], [1, 'Mine', 70]);
        $this->assertEquals(['I1', 70], [$this->item(1)->name, $this->item(1)->price]);
    }

    public function test_an_add_on_of_another_store_is_refused(): void
    {
        $import = $this->upload('update', ['Id', 'AddOns'], [1, '["2"]'], [1, '["1"]'], [1, 'x']);
        $this->assertSame([2 => 'row_not_your_add_on', 4 => 'row_wrong_value'], $this->reasons($import));
        $this->assertSame('["1"]', $this->item(1)->add_ons);
    }

    public function test_the_export_goes_back_in_without_a_change(): void
    {
        DB::table('items')->where('id', 1)->update(['name' => '=SUM(1)', 'description' => "Line\n\"two\" ", 'variations' => '[{"type":"Red","price":12,"stock":1}]', 'image' => 'a.png', 'unit_id' => 1]);
        $path = $this->files[] = tempnam(sys_get_temp_dir(), 'vd2');
        SheetDownload::write($path, ItemImportService::EXPORT_TITLES, ItemImportService::export(DB::table('items')->where('store_id', 1), 'grocery'));
        $before = $this->item(1);

        $this->assertSame(1, (new SheetRows($path, 'xlsx'))->count());
        $this->send(file_get_contents($path), 'update', 'Items.xlsx');
        (new ItemImportService())->process(ItemImport::find(1));

        $this->assertSame([], $this->reasons(ItemImport::find(1)));
        $this->assertSame(1, ItemImport::find(1)->unchanged);
        $this->assertEquals($before, $this->item(1));

        $download = $this->post('/vendor-panel/item/bulk-export', ['type' => 'all'])->assertOk();
        $this->assertStringStartsWith('PK', $download->streamedContent());
    }

    public function test_choices_of_a_food_product_go_out_and_come_back(): void
    {
        DB::table('modules')->update(['module_type' => 'food']);
        $choices = '[{"name":"Size","type":"single","min":0,"max":0,"required":"on","values":[{"label":"Large","optionPrice":"10"}]}]';
        DB::table('items')->where('id', 1)->update(['food_variations' => $choices, 'variations' => '[]', 'stock' => 0]);
        $path = $this->files[] = tempnam(sys_get_temp_dir(), 'vd2');
        SheetDownload::write($path, ItemImportService::EXPORT_TITLES, ItemImportService::export(DB::table('items')->where('store_id', 1), 'food'));
        $row = iterator_to_array((new SheetRows($path, 'xlsx'))->rows());
        $this->assertSame($choices, reset($row)['variations']);

        $this->send(file_get_contents($path), 'update', 'Items.xlsx');
        (new ItemImportService())->process(ItemImport::find(1));
        $this->assertSame([1, 0], [ItemImport::find(1)->unchanged, ItemImport::find(1)->skipped]);

        $this->assertSame(1, $this->upload('update', ['Id', 'Variations'], [1, str_replace('"10"', '"12"', $choices)])->updated);
        $this->assertSame('12', json_decode($this->item(1)->food_variations, true)[0]['values'][0]['optionPrice']);
        $this->assertSame('[]', $this->item(1)->variations);
        $this->assertSame([2 => 'row_wrong_value'], $this->reasons($this->upload('update', ['Id', 'Variations'], [1, '{broken'])));

        // A restaurant does not count stock, so 0 does not take a dish off the menu.
        $this->upload('update', ['Id', 'Stock'], [1, 5]);
        $this->upload('update', ['Id', 'Stock'], [1, 0]);
        $this->assertEquals(1, $this->item(1)->status);
    }

    public function test_files_that_cannot_be_used_are_refused_at_once(): void
    {
        $this->send('not a sheet', 'import', 'p.xlsx');
        $this->send('hello', 'import', 'p.pdf');
        $this->send(self::csv(['Name', 'Price'], ['a', 1]), 'import');
        $this->send(self::csv(['Name', 'Price'], ['a', 1]), 'update');
        DB::table('stores')->where('id', 1)->update(['item_section' => 0]);
        $this->actingAs(Vendor::find(1), 'vendor');
        $this->send(self::csv(self::HEAD, ['a', 1, '', 1, 1]), 'import');

        $this->assertSame(0, ItemImport::count());
    }

    public function test_an_arabic_windows_csv_is_read(): void
    {
        $this->send(iconv('UTF-8', 'Windows-1256', "Name;CategoryId;Price\nأرز مصري;1;12,5\n"), 'import');
        (new ItemImportService())->process(ItemImport::find(1));
        $this->assertEquals(12.5, DB::table('items')->where('name', 'أرز مصري')->value('price'));
    }

    public function test_a_store_sees_only_its_own_files(): void
    {
        $import = ItemImport::create(['store_id' => 2, 'action' => 'import', 'original_name' => 'secret.csv', 'path' => 'x.csv', 'status' => 'done']);
        foreach (['', '/status', '/problems'] as $page) {
            $this->get("/vendor-panel/item/bulk-import/$import->id$page")->assertStatus(404);
        }
    }
}
