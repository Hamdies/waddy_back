<?php

namespace Tests\Unit;

use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\StoreIdeas;
use App\Services\StoreOfferService;
use App\Support\ReviewReplies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The dashboard's Grow pages (RD-5): offers by the app's rules, coupons, campaigns, and reviews with ready answers. */
class VendorGrowPagesTest extends VendorApiTestCase
{
    private const NUMBERS = ['order_amount', 'delivery_charge', 'store_discount_amount', 'coupon_discount_amount', 'value', 'min_order', 'max_discount', 'budget', 'discount', 'min_purchase', 'total_limit', 'total_uses', 'limit', 'rating',
        'free_delivery_amount', 'store_offer_id', 'delivery_offer_id'];

    private const TABLES_TOO = [
        'orders' => 'store_id user_id is_guest order_status order_type order_amount delivery_charge original_delivery_charge total_tax_amount store_discount_amount coupon_code coupon_discount_amount store_offer_id delivery_offer_id free_delivery_by module_id schedule_at scheduled checked payment_method',
        'order_details' => 'order_id item_id quantity price item_details discount_on_item total_add_on_price',
        'order_transactions' => 'order_id vendor_id store_amount admin_commission admin_expense store_expense delivery_fee_comission status zone_id',
        'store_offers' => 'store_id type value min_order max_discount start_date end_date start_time end_time budget status ended_reason',
        'campaigns' => 'title description image admin_id status module_id start_date end_date start_time end_time',
        'campaign_store' => 'campaign_id store_id campaign_status',
        'item_campaigns' => 'title store_id image status start_date end_date start_time end_time price',
        'users' => 'f_name l_name phone email image',
        'currencies' => 'currency_code currency_symbol',
        'conversations' => 'sender_id receiver_id unread_message_count last_message_id',
        'employee_roles' => 'name modules store_id status',
        'admins' => 'role_id email',
        'expenses' => 'type amount order_id created_by store_id description',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $make = fn ($t, $column) => in_array($column, self::NUMBERS, true) ? $t->decimal($column)->nullable() : $t->string($column)->nullable();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::create($table, function ($t) use ($columns, $make) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $make($t, $column);
                }
                $t->timestamps();
            });
        }
        foreach (['stores' => ['active', 'busy_extra_minutes', 'busy_until', 'paused_until', 'comission', 'active_offers', 'reviews_section'], 'discounts' => ['store_offer_id', 'discount_type'], 'reviews' => ['attachment'],
            'coupons' => ['status', 'coupon_type', 'discount_type', 'discount', 'max_discount', 'min_purchase', 'start_date', 'expire_date', 'limit', 'total_limit', 'total_uses', 'module_id'],
            'vendor_employees' => ['f_name', 'l_name', 'email', 'employee_role_id', 'is_logged_in']] as $table => $columns) {
            Schema::table($table, fn ($t) => array_map(fn ($column) => $make($t, $column), $columns));
        }
        DB::table('stores')->update(['active' => 1, 'store_business_model' => 'commission', 'comission' => 15, 'reviews_section' => 1]);
        DB::table('users')->insert(['id' => 7, 'f_name' => 'Mona', 'l_name' => 'Adel']);
        DB::table('business_settings')->insert(['key' => 'store_review_reply', 'value' => '1']);
        config(['app.timezone' => 'UTC', 'app.local_timezone' => 'Africa/Cairo']);
        Carbon::setTestNow(Carbon::parse('2026-11-18 17:00', 'Africa/Cairo')->setTimezone(date_default_timezone_get()));
        Model::clearBootedModels();
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function send(string $path, array $input = [], string $method = 'POST')
    {
        return $this->json($method, "/vendor-panel/$path", $input);
    }

    private function offer(array $with = []): array
    {
        return $with + ['type' => 'percent', 'value' => 15, 'start_date' => '2026-11-18', 'end_date' => '2026-11-30'];
    }

    // ---------------------------------------------------------------- offers

    public function test_an_offer_is_the_same_from_the_dashboard_and_from_the_app(): void
    {
        $this->send('offers', $this->offer(['hours' => 1, 'start_time' => '15:00', 'end_time' => '17:59', 'min_order' => '', 'budget' => '']))->assertOk();
        $this->callAs('tok2', 'POST', 'offers', $this->offer(['start_time' => '15:00', 'end_time' => '17:59']))->assertSuccessful();
        [$panel, $app] = DB::table('store_offers')->orderBy('store_id')->get()->map(fn ($row) => array_diff_key((array) $row, ['id' => 1, 'store_id' => 1]))->all();
        $this->assertEquals($app, $panel);
        $this->assertSame('17:59:59', $panel['end_time']);
    }

    public function test_hours_count_only_when_the_box_is_ticked(): void
    {
        $this->send('offers', $this->offer(['start_time' => '15:00', 'end_time' => '18:00']))->assertOk();
        $this->assertStringStartsWith('00:00', (string) (DB::table('store_offers')->value('start_time') ?? '00:00'));
    }

    public function test_wrong_offers_are_refused_with_a_reason(): void
    {
        foreach ([['value' => ''], ['value' => 95], ['type' => 'amount', 'value' => 50, 'min_order' => 30], ['end_date' => '2026-11-10'], ['start_date' => '2026-11-01', 'end_date' => '2026-11-10'],
            ['hours' => 1, 'start_time' => '15:00', 'end_time' => '15:00'], ['type' => 'gift']] as $wrong) {
            $answer = $this->send('offers', $wrong + $this->offer())->assertStatus(422);
            $this->assertNotEmpty($answer->json('message'));
            $this->assertNotEmpty($this->send('offers/preview', $wrong + $this->offer())->assertOk()->json('wrong'));
        }
        $this->assertSame(0, DB::table('store_offers')->count());
    }

    public function test_the_preview_saves_nothing_and_says_what_it_replaces(): void
    {
        $this->send('offers', $this->offer())->assertOk();
        $answer = $this->send('offers/preview', $this->offer(['type' => 'amount', 'value' => 30, 'min_order' => 200]))->assertOk();
        $this->assertStringContainsString('15%', $answer->json('replaces'));
        $this->assertStringContainsString('200', $answer->json('about'));
        $this->assertNull($this->send('offers/preview', $this->offer(['type' => 'free_delivery', 'value' => '']))->json('replaces'));
        $this->assertSame(1, DB::table('store_offers')->count());
    }

    public function test_an_offer_pauses_runs_again_and_once_ended_stays_ended(): void
    {
        $this->send('offers', $this->offer())->assertOk();
        $id = DB::table('store_offers')->value('id');
        foreach (['paused', 'active', 'ended'] as $status) {
            $this->send("offers/$id/status", ['status' => $status])->assertOk();
            $this->assertSame($status, DB::table('store_offers')->value('status'));
        }
        $this->send("offers/$id/status", ['status' => 'active'])->assertStatus(422);
        $this->assertSame('ended', DB::table('store_offers')->value('status'));
    }

    public function test_the_insights_tip_waits_while_a_discount_is_kept(): void
    {
        $ideas = new StoreIdeas(Store::find(1));
        $this->assertFalse($ideas->hasDiscount());
        $this->send('offers', $this->offer(['type' => 'free_delivery', 'value' => '']))->assertOk();
        $this->assertFalse($ideas->hasDiscount(), 'free delivery can run beside a discount');
        $this->send('offers', $this->offer())->assertOk();
        $this->assertTrue($ideas->hasDiscount());
        $this->assertFalse((new StoreIdeas(Store::find(2)))->hasDiscount());
    }

    public function test_the_quiet_hours_are_the_ones_the_app_finds(): void
    {
        $day = array_fill(0, 24, 0);
        foreach ([10 => 4, 13 => 6, 17 => 5, 21 => 2] as $hour => $orders) {
            $day[$hour] = $orders;
        }
        $this->assertSame(['from' => 20, 'to' => 22, 'orders' => 2.0], StoreIdeas::quietPart(array_fill(0, 7, $day)));
        $this->assertNull(StoreIdeas::quietPart(array_fill(0, 7, array_fill(0, 24, 0))));
        $this->assertSame(['min' => 300, 'off' => 30], StoreIdeas::basketStep(230));
    }

    // --------------------------------------------------------------- coupons

    private function coupon(array $with = []): array
    {
        return $with + ['code' => 'fresh15', 'kind' => 'percent', 'discount' => 15, 'start_date' => '2026-11-18', 'expire_date' => '2026-12-01', 'limit' => 1];
    }

    public function test_a_new_coupon_is_saved_as_the_order_code_reads_it(): void
    {
        $this->send('coupon/store', $this->coupon())->assertOk();
        $row = DB::table('coupons')->where('code', 'FRESH15')->first();
        $this->assertEquals([1, 'vendor', 'default', 'percent', 15, 0, 1], [$row->store_id, $row->created_by, $row->coupon_type, $row->discount_type, $row->discount, $row->max_discount, $row->status]);
        $this->assertSame(['all'], json_decode($row->customer_id, true));
        $this->assertSame(['ar', 'en'], DB::table('translations')->where('translationable_id', $row->id)->orderBy('locale')->pluck('locale')->all());

        foreach ([['code' => 'FRESH15'], ['code' => 'a b'], ['code' => ''], ['discount' => 95], ['kind' => 'amount', 'discount' => 50, 'min_purchase' => 20], ['expire_date' => '2026-11-01']] as $wrong) {
            $this->assertNotEmpty($this->send('coupon/store', $wrong + $this->coupon(['code' => 'OTHER1']))->assertStatus(422)->json('message'));
        }
        $this->assertSame(3, DB::table('coupons')->count());
    }

    public function test_every_coupon_is_in_one_of_the_two_lists(): void
    {
        DB::table('coupons')->where('store_id', 1)->delete();
        $rows = ['NOLIMIT' => ['2026-12-30', null, 0], 'HALFUSED' => ['2026-12-30', 10, 5], 'USEDUP' => ['2026-12-30', 10, 10], 'PAST' => ['2026-10-30', null, 0], 'ZEROLIMIT' => ['2026-12-30', 0, 4], 'NODAY' => [null, null, null]];
        foreach ($rows as $code => [$last, $limit, $uses]) {
            DB::table('coupons')->insert(['code' => $code, 'title' => $code, 'store_id' => 1, 'created_by' => 'vendor', 'status' => 1, 'coupon_type' => 'default', 'discount_type' => 'percent', 'discount' => 5, 'min_purchase' => 0, 'max_discount' => 0, 'start_date' => '2026-10-01', 'expire_date' => $last, 'total_limit' => $limit, 'total_uses' => $uses]);
        }
        $page = fn (string $query) => $this->get("/vendor-panel/coupon/add-new$query")->assertOk()->viewData('coupons')->pluck('code')->sort()->values()->all();
        $this->assertSame(['HALFUSED', 'NOLIMIT', 'ZEROLIMIT'], $page(''));
        $this->assertSame(['NODAY', 'PAST', 'USEDUP'], $page('?show=ended'));
        $this->assertSame(['PAST'], $page('?search=pas'));
        $this->assertSame([], $page('?search=C2'), 'another store\'s code');
    }

    // ------------------------------------------------------------- campaigns

    public function test_a_store_asks_once_can_leave_and_a_refusal_stays(): void
    {
        DB::table('campaigns')->insert(['id' => 1, 'title' => 'Camp', 'status' => 1, 'module_id' => 1, 'start_date' => '2026-01-01', 'end_date' => '2099-01-01', 'start_time' => '00:00:00', 'end_time' => '23:59:59']);
        $rows = fn () => DB::table('campaign_store')->get(['store_id', 'campaign_status'])->map(fn ($row) => [(int) $row->store_id, $row->campaign_status])->all();
        $this->send('campaign/join/1')->assertOk();
        $this->send('campaign/join/1')->assertOk();
        $this->assertSame([[1, 'pending']], $rows());
        $this->send('campaign/leave/1')->assertOk();
        $this->assertSame([], $rows());

        DB::table('campaign_store')->insert([['campaign_id' => 1, 'store_id' => 1, 'campaign_status' => 'rejected'], ['campaign_id' => 1, 'store_id' => 2, 'campaign_status' => 'confirmed']]);
        $this->send('campaign/leave/1')->assertOk();
        $this->send('campaign/join/1')->assertOk();
        $this->assertSame([[1, 'rejected'], [2, 'confirmed']], $rows());
        $this->send('campaign/join/9')->assertNotFound();
    }

    // --------------------------------------------------------------- reviews

    public function test_reviews_are_the_stores_own_and_the_buttons_and_the_file_agree(): void
    {
        DB::table('reviews')->where('item_id', 1)->delete();
        foreach ([[5, 'Good', 'Thanks'], [2, 'Late', null], [3, '', ''], [4, 'Nice', null]] as $i => [$stars, $words, $reply]) {
            DB::table('reviews')->insert(['id' => 50 + $i, 'item_id' => 1, 'user_id' => 7, 'order_id' => $i, 'review_id' => "x$i", 'rating' => $stars, 'comment' => $words, 'reply' => $reply, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $page = fn (string $query) => $this->get("/vendor-panel/reviews$query")->assertOk();
        $this->assertSame([53, 52, 51, 50], $page('')->viewData('reviews')->pluck('id')->all());
        $this->assertSame([53, 52, 51], $page('?show=waiting')->viewData('reviews')->pluck('id')->all());
        $this->assertSame([52, 51], $page('?show=low')->viewData('reviews')->pluck('id')->all());
        $this->assertSame(['all' => 4, 'waiting' => 3, 'low' => 2], $page('?show=low')->viewData('count'));
        $this->assertEquals(3.5, $page('')->viewData('average'));
        $this->assertCount(0, $page('?search=I2')->viewData('reviews'));

        $file = $this->get('/vendor-panel/reviews_export?export_type=csv&show=low')->assertOk()->streamedContent();
        $this->assertStringContainsString('Late', $file);
        $this->assertStringNotContainsString('Nice', $file);
    }

    public function test_ready_answers_fit_the_stars_the_words_and_the_language(): void
    {
        $this->assertSame(__('panel.reply_about_late', [], 'en'), ReviewReplies::for(2, 'It came late and cold')[0]);
        $this->assertSame(__('panel.reply_about_late', [], 'ar'), ReviewReplies::for(1, 'الطلب اتأخر ساعة')[0]);
        $this->assertNotContains(__('panel.reply_about_late', [], 'en'), ReviewReplies::for(5, 'Never late'));
        foreach ([1, 2, 3, 4, 5] as $stars) {
            foreach (['', 'ok', 'تمام', 'late wrong missing cold'] as $words) {
                $answers = ReviewReplies::for($stars, $words, 'en');
                $this->assertGreaterThanOrEqual(2, count($answers));
                $this->assertLessThanOrEqual(3, count($answers));
                $this->assertStringNotContainsString('panel.', implode($answers));
            }
        }
    }

    public function test_every_grow_page_opens(): void
    {
        foreach (['offers', 'coupon/add-new', 'banner/list', 'campaign/list', 'advertisement', 'reviews'] as $page) {
            $this->get("/vendor-panel/$page")->assertOk()->assertSee('wd-nav', false);
        }
    }

    // ----------------------------------------------------------- permissions

    public function test_an_employee_reaches_only_what_their_role_has(): void
    {
        DB::table('employee_roles')->insert(['id' => 1, 'store_id' => 1, 'name' => 'R', 'status' => 1, 'modules' => json_encode(['reviews'])]);
        DB::table('vendor_employees')->insert(['id' => 1, 'vendor_id' => 1, 'store_id' => 1, 'employee_role_id' => 1, 'status' => 1, 'is_logged_in' => 1, 'f_name' => 'E']);
        auth('vendor')->logout();
        $this->actingAs(VendorEmployee::find(1), 'vendor_employee');

        $this->get('/vendor-panel/reviews')->assertOk();
        foreach (['offers', 'coupon/add-new', 'banner/list', 'campaign/list', 'advertisement'] as $closed) {
            $this->assertNotSame(200, $this->get("/vendor-panel/$closed")->getStatusCode(), $closed);
        }
        $this->send('offers', $this->offer());
        $this->send('coupon/store', $this->coupon());
        $this->assertSame([0, 2], [DB::table('store_offers')->count(), DB::table('coupons')->count()]);
    }
}
