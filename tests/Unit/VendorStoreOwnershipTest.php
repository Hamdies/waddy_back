<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;

/**
 * LC-1: a store login must never read or change another store's records.
 * Goes through the real routes and login check, on an in-memory database.
 * Store 1 is signed in. Every record has a twin: id 1 (own) and id 2 (store 2's).
 */
class VendorStoreOwnershipTest extends VendorApiTestCase
{
    /** method, address, input; {id} becomes the record's id. The last value: does it write? */
    public static function endpoints(): array
    {
        $dates = date('m/d/Y') . ' - ' . date('m/d/Y', strtotime('+3 days'));

        return [
            'item status' => ['GET', 'item/status', ['id' => '{id}', 'status' => 0], true],
            'item details' => ['GET', 'item/details/{id}', [], false],
            'item update' => ['PUT', 'item/update', ['id' => '{id}', 'category_id' => 1, 'price' => 60, 'discount' => 0, 'discount_type' => 'percent', 'tags' => 'new-tag', 'translations' => self::text('Renamed')], true],
            'item delete' => ['DELETE', 'item/delete', ['id' => '{id}'], true],
            'waiting item delete' => ['DELETE', 'item/delete', ['id' => '{id}', 'temp_product' => 1], true],
            'item organic' => ['GET', 'item/organic', ['id' => '{id}', 'organic' => 1], true],
            'item recommended' => ['GET', 'item/recommended', ['id' => '{id}', 'status' => 1], true],
            'waiting item view' => ['GET', 'item/requested/item/view/{id}', [], false],
            'review reply' => ['PUT', 'item/reply-update', ['id' => '{id}', 'reply' => 'Thanks'], true],
            'item stock' => ['PUT', 'item/stock-update', ['product_id' => '{id}', 'current_stock' => 777], true],
            'add-on update' => ['PUT', 'addon/update', ['id' => '{id}', 'name' => 'N', 'price' => 9, 'addon_category_id' => 1, 'translations' => [['locale' => 'en', 'key' => 'name', 'value' => 'N']]], true],
            'add-on status' => ['GET', 'addon/status', ['id' => '{id}', 'status' => 0], true],
            'add-on delete' => ['DELETE', 'addon/delete', ['id' => '{id}'], true],
            'banner view' => ['GET', 'banner/edit/{id}', [], false],
            'banner update' => ['PUT', 'banner/update', ['id' => '{id}', 'translations' => self::text('N')], true],
            'banner status' => ['GET', 'banner/status', ['id' => '{id}', 'status' => 0], true],
            'banner delete' => ['DELETE', 'banner/delete', ['id' => '{id}'], true],
            'advert update' => ['POST', 'advertisement/update/{id}', ['id' => '{id}', 'advertisement_type' => 'store_promotion', 'dates' => $dates, 'title' => ['N'], 'description' => ['d'], 'translations' => self::text('N')], true],
            'advert status' => ['PUT', 'advertisement/status', ['id' => '{id}', 'status' => 'paused', 'pause_note' => 'later'], true],
            'advert delete' => ['DELETE', 'advertisement/delete/{id}', [], true],
            'advert copy' => ['POST', 'advertisement/copy-add-post', ['id' => '{id}', 'advertisement_type' => 'store_promotion', 'dates' => $dates, 'translations' => self::text('N')], true],
            'coupon view' => ['GET', 'coupon/view', ['coupon_id' => '{id}'], false],
            'coupon view, all languages' => ['GET', 'coupon/view-without-translate', ['coupon_id' => '{id}'], false],
            'rider status' => ['GET', 'delivery-man/status', ['delivery_man_id' => '{id}', 'status' => 0], true],
            'rider update' => ['POST', 'delivery-man/update/{id}', ['f_name' => 'N', 'email' => 'new@x.test', 'phone' => '+201200000000'], true],
            'rider delete' => ['DELETE', 'delivery-man/delete', ['delivery_man_id' => '{id}'], true],
            'payout default' => ['POST', 'withdraw-method/make-default', ['id' => '{id}', 'is_default' => 1], true],
            'payout delete' => ['DELETE', 'withdraw-method/delete', ['id' => '{id}'], true],
        ];
    }

    private function withId(array|string $value, int $id): array|string
    {
        return is_array($value)
            ? array_map(fn ($v) => $v === '{id}' ? $id : $v, $value)
            : str_replace('{id}', (string) $id, $value);
    }

    private function snapshot(): array
    {
        return collect(self::TABLES)->map(fn ($columns, $table) => DB::table($table)->get()->toArray())->all();
    }

    /** @dataProvider endpoints */
    public function test_another_stores_record_is_not_found_and_not_touched(string $method, string $path, array $input): void
    {
        $before = $this->snapshot();

        $this->callAs('tok1', $method, $this->withId($path, 2), $this->withId($input, 2))->assertStatus(404);

        $this->assertEquals($before, $this->snapshot());
    }

    /** @dataProvider endpoints */
    public function test_the_stores_own_record_still_works(string $method, string $path, array $input, bool $writes): void
    {
        $before = $this->snapshot();

        $this->callAs('tok1', $method, $this->withId($path, 1), $this->withId($input, 1))->assertStatus(200);

        $writes ? $this->assertNotEquals($before, $this->snapshot()) : $this->assertEquals($before, $this->snapshot());
    }

    public function test_a_store_cannot_touch_a_platform_rider(): void
    {
        DB::table('delivery_men')->insert(['id' => 3, 'phone' => '+201300000000', 'store_id' => null, 'status' => 1, 'auth_token' => 'dm3']);

        $this->callAs('tok1', 'GET', 'delivery-man/status', ['delivery_man_id' => 3, 'status' => 0])->assertStatus(404);

        $this->assertSame('dm3', DB::table('delivery_men')->where('id', 3)->value('auth_token'));
    }

    public function test_an_unknown_login_type_is_refused(): void
    {
        $this->callAs('anything', 'GET', 'unit', [], 'nobody')->assertStatus(403);
    }

    public function test_cancelling_a_plan_needs_the_stores_own_login(): void
    {
        $canceled = fn (int $id) => (int) DB::table('store_subscriptions')->where('id', $id)->value('is_canceled');
        $input = ['store_id' => 2, 'subscription_id' => 2];

        $this->callAs(null, 'POST', 'cancel-subscription', $input)->assertStatus(401);
        $this->callAs('tok1', 'POST', 'cancel-subscription', $input);
        $this->assertSame(0, $canceled(2));

        $this->callAs('tok2', 'POST', 'cancel-subscription', $input)->assertStatus(200);
        $this->assertSame(1, $canceled(2));
        $this->assertSame(0, $canceled(1));
    }

    public function test_plan_limits_need_a_login(): void
    {
        $this->callAs(null, 'GET', 'check-product-limits', ['store_id' => 2, 'package_id' => 1])->assertStatus(401);
        $this->callAs('tok1', 'GET', 'check-product-limits', ['store_id' => 1, 'package_id' => 1])->assertStatus(200);
    }

    public function test_only_the_store_itself_can_change_a_plan_it_already_has(): void
    {
        $model = fn () => DB::table('stores')->where('id', 2)->value('store_business_model');
        $input = ['store_id' => 2, 'business_plan' => 'commission'];

        $this->callAs(null, 'POST', 'business_plan', $input)->assertStatus(401);
        $this->callAs('tok1', 'POST', 'business_plan', $input)->assertStatus(404);
        $this->assertSame('subscription', $model());

        $this->callAs('tok2', 'POST', 'business_plan', $input)->assertStatus(200);
        $this->assertSame('commission', $model());
    }

    public function test_a_store_whose_plan_ended_can_renew_with_its_login(): void
    {
        DB::table('stores')->where('id', 2)->update(['store_business_model' => 'unsubscribed']);

        $this->callAs('tok2', 'POST', 'business_plan', ['store_id' => 2, 'business_plan' => 'commission'])->assertStatus(200);
    }

    public function test_a_new_store_can_still_pick_its_first_plan_before_signing_in(): void
    {
        DB::table('stores')->where('id', 2)->update(['store_business_model' => 'none']);

        $this->callAs(null, 'POST', 'business_plan', ['store_id' => 2, 'business_plan' => 'commission'])->assertStatus(200);
        $this->callAs(null, 'POST', 'business_plan', ['store_id' => 99, 'business_plan' => 'commission'])->assertStatus(404);
    }
}
