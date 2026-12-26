<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** A store's reviews in the customer app, which asks for them each time a store page opens. */
class StoreReviewsTest extends VendorApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['users' => 'f_name l_name phone image', 'campaigns' => 'title status', 'campaign_store' => 'campaign_id store_id'] as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        Schema::table('reviews', fn ($t) => $t->string('attachment')->nullable());
        DB::table('users')->insert(['id' => 1, 'f_name' => 'Mona', 'l_name' => 'Hassan', 'phone' => '+201000000009']);
    }

    /** Products 101… of store 1, and reviews 1001…, all given at the same moment and shared out over the products. */
    private function addReviews(int $reviews, int $products): void
    {
        $item = array_diff_key((array) DB::table('items')->find(1), ['id' => 1]);
        foreach (range(1, $products) as $n) {
            DB::table('items')->insert(['id' => 100 + $n, 'name' => "P$n", 'image' => "p$n.png"] + $item);
        }
        foreach (range(1, $reviews) as $n) {
            DB::table('reviews')->insert(['id' => 1000 + $n, 'item_id' => 101 + $n % $products, 'user_id' => $n % 3 ? 1 : 99, 'order_id' => $n, 'review_id' => "r$n",
                'store_id' => 1, 'rating' => 1 + $n % 5, 'comment' => "c$n", 'attachment' => '["a.png"]', 'status' => 1, 'created_at' => '2026-01-01 10:00:00', 'updated_at' => '2026-01-01 10:00:00']);
        }
        DB::table('reviews')->where('id', 1)->update(['created_at' => '2025-01-01 10:00:00']);
    }

    private function reviews(array $input = []): array
    {
        return $this->withHeaders(['moduleId' => 1, 'zoneId' => '[1]'])->getJson('/api/v1/stores/reviews?' . http_build_query(['store_id' => 1] + $input))->assertStatus(200)->json();
    }

    public function test_each_review_has_its_customer_and_product(): void
    {
        $this->addReviews(6, 2);
        DB::table('reviews')->where('id', 1002)->update(['status' => 0]);
        Storage::disk('public')->put('product/p2.png', 'x');

        $rows = $this->reviews();

        $this->assertSame([1006, 1005, 1004, 1003, 1001, 1], array_column($rows, 'id'));
        $row = $rows[1];
        $this->assertSame(['P2', 'Mona Hassan', 'c5', ['a.png']], [$row['item_name'], $row['customer_name'], $row['comment'], $row['attachment']]);
        $this->assertStringEndsWith('p2.png', $row['item_image_full_url']);
        $this->assertSame([102, 'S1', 'grocery', []], [$row['item']['id'], $row['item']['store_name'], $row['item']['module_type'], $row['item']['variations']]);
        $this->assertNull($rows[0]['customer_name'], 'the customer deleted their account');
        $this->assertArrayNotHasKey('customer', $row);
    }

    public function test_a_store_with_many_reviews_costs_the_same_queries(): void
    {
        $this->addReviews(60, 30);
        $queries = function (int $limit) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertCount($limit, $this->reviews(['limit' => $limit]));
            return count(DB::getQueryLog());
        };
        $queries(5); // settings are cached by the first call

        $this->assertLessThanOrEqual($queries(5), $queries(60));
    }

    public function test_reviews_come_in_pages_and_never_more_than_100(): void
    {
        $this->addReviews(120, 3);

        $this->assertCount(100, $this->reviews());
        $this->assertCount(100, $this->reviews(['limit' => 5000]));
        $this->assertCount(100, $this->reviews(['limit' => 'x', 'offset' => -1]));

        $ids = [];
        foreach ([1, 2, 3] as $page) {
            array_push($ids, ...array_column($this->reviews(['limit' => 50, 'offset' => $page]), 'id'));
        }
        $this->assertSame([...range(1120, 1001), 1], $ids);
        $this->assertSame([], $this->reviews(['limit' => 50, 'offset' => 4]));
    }
}
