<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `slim=1` on the store app's order lists: smaller, with everything the app
 * reads. Without it nothing changes (version 1.0 of the app is in the stores).
 */
class VendorLightOrdersTest extends VendorApiTestCase
{
    /** What the app's OrderModel reads that depends on a dropped block. */
    private const STILL_THERE = ['module_type', 'store_name', 'store_address', 'store_phone', 'store_lat', 'store_lng', 'store_logo_full_url', 'min_delivery_time', 'max_delivery_time', 'details_count', 'item_campaign', 'delivery_address'];

    protected function setUp(): void
    {
        parent::setUp();
        $tables = [
            'orders' => 'user_id store_id module_id zone_id delivery_man_id order_status order_type order_amount payment_status payment_method delivery_address schedule_at scheduled pending accepted confirmed processing is_guest order_attachment order_proof voice_instruction',
            'order_payments' => 'order_id amount payment_status payment_method',
            'd_m_reviews' => 'delivery_man_id user_id order_id rating comment status',
            'delivery_man_wallets' => 'delivery_man_id collected_cash',
            'refunds' => 'order_id user_id refund_status',
            'order_details' => 'order_id item_id item_campaign_id quantity price',
            'users' => 'f_name l_name phone email image wallet_balance cm_firebase_token temp_token last_active_at hide_phone',
        ];
        foreach ($tables as $name => $columns) {
            Schema::create($name, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        Schema::table('delivery_men', fn ($t) => $t->string('active')->nullable());
        Schema::table('delivery_men', fn ($t) => $t->string('application_status')->nullable());
        foreach (['address', 'latitude', 'longitude'] as $column) {
            Schema::table('stores', fn ($t) => $t->string($column)->nullable());
        }
        DB::table('users')->insert(['id' => 7, 'f_name' => 'Mona', 'l_name' => 'A', 'phone' => '+201000000007', 'email' => 'm@x.test', 'wallet_balance' => '125.5', 'cm_firebase_token' => 'push-token', 'temp_token' => 'sign-in', 'hide_phone' => 0]);
        $this->orders(1, 3);
    }

    private function orders(int $from, int $to, string $status = 'confirmed'): void
    {
        foreach (range($from, $to) as $id) {
            DB::table('orders')->insert(['id' => $id, 'user_id' => 7, 'store_id' => 1, 'module_id' => 1, 'zone_id' => 1, 'order_status' => $status, 'order_type' => 'delivery', 'order_amount' => '80', 'payment_status' => 'unpaid', 'payment_method' => 'cash_on_delivery', 'delivery_address' => '{"address":"Road 9"}', 'schedule_at' => now(), 'scheduled' => 0, 'confirmed' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('order_details')->insert(['order_id' => $id, 'item_id' => 1, 'quantity' => 2, 'price' => 40]);
        }
    }

    public function test_the_light_list_is_the_full_one_without_the_unused_parts(): void
    {
        $full = $this->callAs('tok1', 'GET', 'current-orders')->assertOk()->json();
        $slim = $this->callAs('tok1', 'GET', 'current-orders', ['slim' => 1])->assertOk()->json();

        $this->assertCount(3, $full);
        foreach (['store', 'module', 'customer'] as $block) {
            $this->assertIsArray($full[0][$block]);
        }

        foreach ($slim as $i => $order) {
            $this->assertArrayNotHasKey('store', $order);
            $this->assertArrayNotHasKey('module', $order);
            $this->assertEqualsCanonicalizing(['id', 'f_name', 'l_name', 'phone', 'email', 'image_full_url'], array_keys($order['customer']));
            foreach (self::STILL_THERE as $key) {
                $this->assertArrayHasKey($key, $order);
            }
            $this->assertSame('grocery', $order['module_type']);

            $rest = $full[$i];
            $rest['customer'] = array_intersect_key($rest['customer'], $order['customer']);
            unset($rest['store'], $rest['module']);
            $this->assertEquals($rest, $order);
        }
    }

    /** Every answer that carries an order, for every version of the app. */
    public function test_no_order_answer_carries_the_customers_private_fields(): void
    {
        $this->orders(30, 30, 'delivered');
        $this->orders(31, 31, 'canceled');
        DB::table('orders')->where('id', 3)->update(['order_type' => 'parcel']);
        DB::table('order_details')->where('order_id', 3)->delete();
        DB::table('orders')->insert(['id' => 40, 'user_id' => 7, 'store_id' => 1, 'module_id' => 1, 'zone_id' => 1, 'order_type' => 'pos', 'order_status' => 'delivered', 'payment_method' => 'cash', 'created_at' => now()]);
        $page = ['limit' => 10, 'offset' => 1, 'status' => 'all'];
        $allowed = ['id', 'f_name', 'l_name', 'phone', 'email', 'image_full_url', 'created_at', 'updated_at'];

        foreach ([['current-orders', [], '0'], ['completed-orders', $page, 'orders.0'], ['canceled-orders', $page, 'orders.0'],
            ['all-orders', [], '0'], ['order', ['order_id' => 1], null], ['order-details', ['order_id' => 3], null], ['pos/orders', [], '0']] as [$path, $input, $at]) {
            $answer = $this->callAs('tok1', 'GET', $path, $input);
            $this->assertSame(200, $answer->status(), "$path: " . substr($answer->getContent(), 0, 300));
            $this->assertEqualsCanonicalizing($allowed, array_keys(data_get($answer->json(), $at)['customer']), $path);
            foreach (['push-token', 'sign-in', '125.5'] as $private) {
                $this->assertStringNotContainsString($private, $answer->getContent(), $path);
            }
        }
    }

    public function test_a_store_sees_who_the_rider_is_but_not_their_id_or_push_token(): void
    {
        DB::table('delivery_men')->where('id', 1)->update(['fcm_token' => 'rider-push', 'identity_number' => '2990101', 'identity_type' => 'nid', 'identity_image' => '["id-photo.png"]', 'zone_id' => 1]);
        DB::table('orders')->where('id', 1)->update(['delivery_man_id' => 1]);
        DB::table('d_m_reviews')->insert(['delivery_man_id' => 1, 'user_id' => 7, 'order_id' => 1, 'rating' => 5, 'status' => 1]);

        $order = $this->callAs('tok1', 'GET', 'order', ['order_id' => 1])->assertOk();
        $this->assertEqualsCanonicalizing(['id', 'f_name', 'l_name', 'phone', 'email', 'image_full_url', 'zone_id', 'active', 'application_status'],
            array_keys($order->json('delivery_man')));
        $this->assertSame(['D1', '+201100000001'], [$order->json('delivery_man.f_name'), $order->json('delivery_man.phone')]);
        foreach (['rider-push', '2990101', 'id-photo'] as $private) {
            $this->assertStringNotContainsString($private, $order->getContent());
        }

        // The store's own riders: it edits their ID, but never needs the token.
        foreach ([['GET', 'delivery-man/list', []], ['GET', 'delivery-man/preview', ['delivery_man_id' => 1]], ['POST', 'delivery-man/search', ['search' => 'D1']]] as [$method, $path, $input]) {
            $answer = $this->callAs('tok1', $method, $path, $input);
            $this->assertSame(200, $answer->status(), "$path: " . substr($answer->getContent(), 0, 300));
            $this->assertStringContainsString('2990101', $answer->getContent(), $path);
            foreach (['rider-push', 'push-token', 'sign-in', '125.5'] as $private) {
                $this->assertStringNotContainsString($private, $answer->getContent(), $path);
            }
        }
        $this->assertSame('Mona', $this->callAs('tok1', 'GET', 'delivery-man/preview', ['delivery_man_id' => 1])->json('reviews.0.customer.f_name'));
    }

    public function test_a_hidden_phone_number_stays_hidden_in_every_answer(): void
    {
        DB::table('users')->update(['hide_phone' => 1]);
        DB::table('order_details')->where('order_id', 3)->delete();
        DB::table('orders')->where('id', 3)->update(['order_type' => 'parcel']);
        foreach ([['current-orders', []], ['order', ['order_id' => 1]], ['order-details', ['order_id' => 3]]] as [$path, $input]) {
            $this->assertStringNotContainsString('+201000000007', $this->callAs('tok1', 'GET', $path, $input)->assertOk()->getContent(), $path);
        }
    }

    public function test_more_orders_need_no_more_queries(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->callAs('tok1', 'GET', 'current-orders', ['slim' => 1])->assertOk();
            return count(DB::getQueryLog());
        };
        $count();
        $few = $count();
        $this->orders(4, 20);
        $this->assertSame($few, $count());
    }

    public function test_the_same_orders_give_the_same_answer_when_only_the_customer_was_seen(): void
    {
        $before = $this->callAs('tok1', 'GET', 'current-orders', ['slim' => 1])->getContent();
        DB::table('users')->update(['last_active_at' => now()->addMinutes(3), 'updated_at' => now()->addMinutes(3)]);
        $this->assertSame($before, $this->callAs('tok1', 'GET', 'current-orders', ['slim' => 1])->getContent());
    }

    public function test_past_orders_can_be_light_too(): void
    {
        $this->orders(30, 31, 'delivered');
        $ask = ['limit' => 10, 'offset' => 1, 'status' => 'all'];
        $full = $this->callAs('tok1', 'GET', 'completed-orders', $ask)->assertOk()->json();
        $slim = $this->callAs('tok1', 'GET', 'completed-orders', $ask + ['slim' => 1])->assertOk()->json();
        $this->assertSame([2, 2], [$full['total_size'], $slim['total_size']]);
        $this->assertArrayHasKey('store', $full['orders'][0]);
        $this->assertArrayNotHasKey('store', $slim['orders'][0]);
        $this->assertSame($full['orders'][0]['store_name'], $slim['orders'][0]['store_name']);
    }
}
