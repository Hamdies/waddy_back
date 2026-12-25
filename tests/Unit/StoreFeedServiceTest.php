<?php

namespace Tests\Unit;

use App\Models\StoreFeed;
use App\Models\StoreFeedFile;
use App\Models\StoreFeedProduct;
use App\Services\StoreFeedReader;
use App\Services\StoreFeedService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/** Runs on an in-memory database, never the configured one. */
class StoreFeedServiceTest extends TestCase
{
    private const HEADER = ['Store No', 'Barcode', 'Product Description', 'Final Price', 'Stock Availability', 'Original Price'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.feed_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.default' => 'feed_test', 'cache.default' => 'array']);
        DB::setDefaultConnection('feed_test');
        Storage::fake('local');

        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('module_id');
        });
        Schema::create('items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('store_id');
            $t->unsignedBigInteger('catalog_product_id')->nullable();
            $t->string('name');
            $t->decimal('price', 24, 3);
            $t->decimal('discount', 24, 3)->default(0);
            $t->string('discount_type')->default('percent');
            $t->integer('stock')->default(0);
            $t->integer('status')->default(1);
            $t->text('variations')->nullable();
            $t->timestamps();
        });
        Schema::create('catalog_products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('module_id');
            $t->string('barcode')->nullable();
            $t->string('image')->nullable();
            $t->boolean('status')->default(true);
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('store_id');
            $t->string('order_status');
            foreach (['handover', 'picked_up', 'delivered', 'created_at'] as $column) {
                $t->timestamp($column)->nullable();
            }
        });
        Schema::create('order_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('order_id');
            $t->unsignedBigInteger('item_id');
            $t->integer('quantity');
        });
        (require database_path('migrations/2026_12_24_000001_create_store_feeds_tables.php'))->up();
        DB::table('stores')->insert(['id' => 1, 'module_id' => 1]);
    }

    private function feed(array $settings = []): StoreFeed
    {
        return StoreFeed::create($settings + ['store_id' => 1, 'mode' => 'live', 'stock_buffer' => 0])->refresh();
    }

    private function item(int $id, string $barcode, array $columns = []): void
    {
        DB::table('items')->insert($columns + ['id' => $id, 'store_id' => 1, 'name' => "Item {$id}", 'price' => 100, 'stock' => 10]);
        StoreFeedProduct::create(['store_feed_id' => 1, 'barcode' => $barcode, 'item_id' => $id]);
    }

    private function send(StoreFeed $feed, array $rows, string $time = '10_00_00', bool $force = false): StoreFeedFile
    {
        $path = "f{$time}" . uniqid() . '.xlsx';
        $writer = new Writer();
        $writer->openToFile(Storage::disk('local')->path($path));
        foreach (array_merge([self::HEADER], $rows) as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();
        $name = "Maadi_103_2026-12-24_{$time}.xlsx";
        $file = StoreFeedFile::create(['store_feed_id' => $feed->id, 'original_name' => $name, 'path' => $path, 'sha256' => 'x',
            'snapshot_at' => StoreFeedReader::snapshotTime($name, Carbon::parse('2026-12-24 23:00', 'Africa/Cairo'))]);

        return app(StoreFeedService::class)->process($file, $force)->refresh();
    }

    private function row(int $id): object
    {
        return DB::table('items')->find($id);
    }

    public function test_offer_becomes_price_and_discount_then_ends(): void
    {
        $feed = $this->feed();
        $this->item(1, '6221234567890');
        $this->assertSame('applied', $this->send($feed, [['103', '6221234567890', 'Milk', 80, 7, 100]])->status);
        $item = $this->row(1);
        $this->assertEquals([100, 20, 'amount', 7], [$item->price, $item->discount, $item->discount_type, $item->stock]);

        $this->send($feed, [['103', '6221234567890', 'Milk', 100, 7, 100]], '12_00_00');
        $this->assertEquals([100, 0], [$this->row(1)->price, $this->row(1)->discount]);
    }

    public function test_test_mode_reports_and_changes_nothing(): void
    {
        $feed = $this->feed(['mode' => 'test']);
        $this->item(1, '111');
        $file = $this->send($feed, [['103', '111', 'Milk', 90, 3, '']]);
        $this->assertSame('tested', $file->status);
        $this->assertSame(1, $file->counts['changed']);
        $this->assertEquals([100, 10], [$this->row(1)->price, $this->row(1)->stock]);
    }

    public function test_hidden_item_stays_hidden(): void
    {
        $feed = $this->feed();
        $this->item(1, '111', ['status' => 0]);
        $this->send($feed, [['103', '111', 'Milk', 100, 9, '']]);
        $this->assertEquals([0, 9], [$this->row(1)->status, $this->row(1)->stock]);
    }

    public function test_older_file_is_ignored(): void
    {
        $feed = $this->feed();
        $this->item(1, '111');
        $this->send($feed, [['103', '111', 'Milk', 100, 5, '']], '12_00_00');
        $this->assertSame('ignored', $this->send($feed, [['103', '111', 'Milk', 100, 50, '']], '10_00_00')->status);
        $this->assertEquals(5, $this->row(1)->stock);
    }

    public function test_big_price_change_is_held_but_stock_still_updates(): void
    {
        $feed = $this->feed();
        $this->item(1, '111');
        $file = $this->send($feed, [['103', '111', 'Milk', 10, 4, '']]);
        $this->assertSame(1, $file->counts['price_held']);
        $this->assertEquals([100, 4], [$this->row(1)->price, $this->row(1)->stock]);

        $this->send($feed, [['103', '111', 'Milk', 10, 4, '']], '10_00_00', true);
        $this->assertEquals(10, $this->row(1)->price);
    }

    public function test_orders_the_till_has_not_seen_are_subtracted(): void
    {
        $feed = $this->feed(['stock_buffer' => 1]);
        $this->item(1, '111');
        // File made at 10:00 Cairo.
        $at = fn (string $time) => Carbon::parse("2026-12-24 {$time}", 'Africa/Cairo')->setTimezone(date_default_timezone_get());
        $orders = [
            ['processing', '09:50', null],     // not packed: 2 counted
            ['handover', '09:00', '10:05'],    // packed after the file: 1 counted
            ['delivered', '08:00', '08:30'],   // already on the till
            ['canceled', '09:55', null],
        ];
        foreach ($orders as $i => [$status, $created, $handover]) {
            DB::table('orders')->insert(['id' => $i + 1, 'store_id' => 1, 'order_status' => $status,
                'created_at' => $at($created), 'handover' => $handover ? $at($handover) : null]);
            DB::table('order_details')->insert(['order_id' => $i + 1, 'item_id' => 1, 'quantity' => $i === 0 ? 2 : 1]);
        }
        $this->send($feed, [['103', '111', 'Milk', 100, 5, '']]);
        $this->assertEquals(2, $this->row(1)->stock);

        // 4 - 3 = 1 left, inside the buffer.
        $this->send($feed, [['103', '111', 'Milk', 100, 4, '']]);
        $this->assertEquals(0, $this->row(1)->stock);
    }

    public function test_missing_product_only_runs_out_when_the_file_is_the_full_list(): void
    {
        $feed = $this->feed();
        $this->item(1, '111');
        $this->item(2, '222');
        $this->item(3, '333');
        $rows = [['103', '111', 'Milk', 100, 5, ''], ['103', '333', 'Tea', 'bad', 5, '']];
        $this->send($feed, $rows);
        $this->assertEquals(10, $this->row(2)->stock);

        $feed->update(['is_full_list' => true]);
        $this->send($feed, $rows, '12_00_00');
        $this->assertEquals(0, $this->row(2)->stock);
        $this->assertEquals(10, $this->row(3)->stock, 'listed but unreadable is not missing');
    }

    public function test_half_a_file_is_held(): void
    {
        $feed = $this->feed(['is_full_list' => true, 'last_row_count' => 100]);
        $this->item(1, '111');
        $this->assertSame('held', $this->send($feed, [['103', '111', 'Milk', 100, 5, '']])->status);
        $this->assertEquals(10, $this->row(1)->stock);
    }

    public function test_unknown_barcodes_wait_for_review_and_catalogue_barcode_links(): void
    {
        $feed = $this->feed();
        DB::table('catalog_products')->insert(['id' => 7, 'module_id' => 1, 'barcode' => '0622123', 'image' => 'a.png']);
        DB::table('items')->insert(['id' => 5, 'store_id' => 1, 'catalog_product_id' => 7, 'name' => 'Rice', 'price' => 50, 'stock' => 1]);
        $file = $this->send($feed, [['103', '622123', 'Rice', 50, 8, ''], ['103', '999', 'New thing', 5, 1, '']]);
        $this->assertEquals(8, $this->row(5)->stock);
        $this->assertSame(1, $file->counts['review']);
        $this->assertSame(['999'], StoreFeedProduct::forReview()->pluck('barcode')->all());
    }

    public function test_branches(): void
    {
        $rows = [['store_no' => '103'], ['store_no' => '104']];
        $this->assertNotNull(StoreFeedService::forBranch($rows, null)[2]);
        $this->assertSame([[['store_no' => '103']], 1, null], StoreFeedService::forBranch($rows, '103'));
        $this->assertNotNull(StoreFeedService::forBranch($rows, '200')[2]);
    }

    public function test_header_only_template_is_rejected(): void
    {
        $file = $this->send($this->feed(), []);
        $this->assertSame('rejected', $file->status);
        $this->assertStringContainsString('no products', $file->message);
    }

    public function test_reader_values(): void
    {
        $this->assertSame('6221234567890', StoreFeedReader::barcode(6221234567890.0));
        $this->assertSame('622123', StoreFeedReader::barcode('0622123'));
        $this->assertNull(StoreFeedReader::barcode('6.22E+12'));
        $this->assertSame(1234.5, StoreFeedReader::number('1,234.50'));
        $this->assertSame(12.5, StoreFeedReader::number('١٢٫٥'));

        $read = StoreFeedReader::parse([1 => self::HEADER, 2 => ['103', '1', 'A', 10, 'متوفر', ''], 3 => ['103', '2', 'B', 10, 3.5, ''],
            4 => ['103', '3', 'C', 10, 1, ''], 5 => ['103', '3', 'C', 12, 1, '']]);
        $this->assertSame([true, 3], [$read['rows'][0]['available'], $read['rows'][1]['stock']]);
        $this->assertCount(2, $read['rows']);
        $this->assertStringContainsString('more than once', $read['issues'][0]['reason']);
    }
}
