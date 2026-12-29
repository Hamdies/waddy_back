<?php

namespace Tests\Unit;

use App\CentralLogics\Helpers;
use App\CentralLogics\ProductLogic;
use App\Jobs\SendPushNotification;
use App\Models\Admin;
use App\Models\Advertisement;
use App\Models\Item;
use App\Services\AdminPanel\Frame;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use ReflectionClass;

/** Campaigns, flash sales, ads and notifications (AD-7 part 2). */
class AdminPromoTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at',
        'messages' => 'conversation_id message sender_id', 'contacts' => 'name seen', 'module_zone' => 'module_id zone_id', 'refunds' => 'order_id refund_status', 'offline_payments' => 'order_id status', 'store_documents' => 'store_id type status', 'currencies' => 'currency_code currency_symbol',
        'users' => 'f_name l_name phone email cm_firebase_token zone_id', 'orders' => 'order_status store_id zone_id module_id user_id', 'store_devices' => 'store_id vendor_id vendor_employee_id fcm_token language platform last_seen_at', 'delivery_men' => 'fcm_token zone_id store_id application_status',
        'campaigns' => 'title description image module_id admin_id start_date end_date start_time end_time status', 'campaign_store' => 'campaign_id store_id campaign_status', 'item_campaigns' => 'title description image store_id module_id price start_date end_date start_time end_time status',
        'flash_sales' => 'title start_date end_date module_id is_publish admin_discount_percentage vendor_discount_percentage', 'flash_sale_items' => 'flash_sale_id item_id stock sold available_stock discount_type discount discount_amount price status',
        'advertisements' => 'store_id module_id module_type add_type title description start_date end_date status is_paid is_updated is_rating_active is_review_active priority pause_note cancellation_note cover_image profile_image video_attachment created_by_id created_by_type',
        'notifications' => 'title description image tergat zone_id status', 'user_notifications' => 'data vendor_id user_id delivery_man_id status', 'zones' => 'display_name store_wise_topic deliveryman_wise_topic customer_wise_topic', 'modules' => 'variant', 'items' => 'order_count variations', 'cuisines' => 'name status', 'cuisine_store' => 'store_id cuisine_id',
    ];

    private const NUMBERS = ['stock', 'sold', 'available_stock', 'discount', 'discount_amount', 'price', 'is_publish', 'admin_discount_percentage', 'vendor_discount_percentage', 'order_count', 'is_paid', 'is_updated'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => match (true) {
                    in_array($column, self::NUMBERS, true) => $t->decimal($column, 24, 2)->default(0), $column === 'priority' => $t->integer($column)->nullable(), default => $t->string($column)->nullable(),
                });
            }
        }
        DB::table('zones')->insert(['id' => 2, 'name' => 'Z2', 'status' => 1]);
        DB::table('modules')->delete();
        DB::table('modules')->insert([['id' => 1, 'module_name' => 'Mart', 'module_type' => 'grocery', 'status' => 1], ['id' => 2, 'module_name' => 'Food', 'module_type' => 'food', 'status' => 1]]);
        DB::table('module_zone')->insert([['module_id' => 1, 'zone_id' => 1], ['module_id' => 1, 'zone_id' => 2]]);
        DB::table('vendors')->update(['status' => 1]);
        DB::table('stores')->update(['status' => 1, 'store_business_model' => 'commission', 'module_id' => 1, 'zone_id' => 1]);
        DB::table('stores')->where('id', 2)->update(['zone_id' => 2]);
        DB::table('items')->update(['status' => 1, 'is_approved' => 1, 'module_id' => 1, 'stock' => 50, 'price' => 100, 'discount' => 0]);
        // 1 owner, 2 all zones, 3 zone 1, 4 coupons only
        foreach ([1 => [null, null], 2 => [['campaign', 'advertisement', 'notification'], null], 3 => [['campaign', 'advertisement', 'notification'], 1], 4 => [['coupon'], null]] as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        foreach (['campaign_join_approval', 'campaign_join_rejaction', 'advertisement_create_by_admin', 'advertisement_approval', 'advertisement_deny', 'advertisement_pause', 'advertisement_resume'] as $key) {
            DB::table('notification_settings')->insert(['type' => 'store', 'key' => "store_$key", 'push_notification_status' => 'active']);
            DB::table('store_notification_settings')->insert(['store_id' => 1, 'key' => "store_$key", 'push_notification_status' => 'active']);
        }
        Http::fake(['*' => Http::response('')]);
        Storage::fake('public');
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        Model::clearBootedModels();
        $this->as(1);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function as(int $id): self
    {
        auth('admin')->setUser(Admin::withoutGlobalScopes()->find($id));

        return $this->actingAs(auth('admin')->user(), 'admin');
    }

    private function send(string $to, array $with = [])
    {
        return $this->postJson("/admin/grow/$to", $with);
    }

    private function picture(): UploadedFile
    {
        return UploadedFile::fake()->image('a.jpg', 60, 20);
    }

    private function campaign(array $with = []): int
    {
        $this->send('campaigns', $with + ['image' => $this->picture(), 'title_en' => 'Iftar', 'title_ar' => 'إفطار', 'text_en' => 'Eat', 'module' => 1, 'start_date' => now()->toDateString(), 'end_date' => now()->addWeek()->toDateString()])->assertOk();

        return (int) DB::table('campaigns')->max('id');
    }

    private function sale(array $with = []): int
    {
        $this->send('sales', $with + ['title_en' => 'Night sale', 'module' => 1, 'start_date' => now()->subDay()->toDateString(), 'from_time' => '10:00', 'end_date' => now()->addDay()->toDateString(), 'until_time' => '22:00', 'share' => 60])->assertOk();

        return (int) DB::table('flash_sales')->max('id');
    }

    private function item(int $store): int
    {
        return (int) DB::table('items')->where('store_id', $store)->min('id');
    }

    private function ad(array $with = []): int
    {
        return DB::table('advertisements')->insertGetId($with + ['store_id' => 1, 'module_id' => 1, 'add_type' => 'store_promotion', 'title' => 'Fresh bread', 'start_date' => now()->toDateString(), 'end_date' => now()->addWeek()->toDateString(), 'status' => 'pending', 'cover_image' => 'c.png', 'profile_image' => 'p.png', 'is_rating_active' => 1, 'is_review_active' => 1, 'created_at' => now()]);
    }

    // ------------------------------------------------------------------- pages

    public function test_the_pages_open_in_both_languages_and_only_with_the_right(): void
    {
        $campaign = $this->campaign();
        DB::table('campaign_store')->insert(['campaign_id' => $campaign, 'store_id' => 1, 'campaign_status' => 'pending']);
        $sale = $this->sale();
        $this->send("sales/$sale/products", ['product' => $this->item(1), 'kind' => 'percent', 'discount' => 10, 'stock' => 5])->assertOk();
        $this->ad();
        DB::table('notifications')->insert(['title' => 'Hello', 'description' => 'All', 'tergat' => 'customer', 'status' => 1, 'created_at' => now()]);
        foreach (['en', 'ar'] as $language) {
            foreach (['campaigns', 'campaigns?show=ended', 'sales', "sales/$sale", 'ads', 'ads?show=running', 'ads?show=ended', 'push', 'push?who=store'] as $page) {
                foreach ([1, 3] as $who) {
                    $this->as($who)->withSession(['local' => $language])->get("/admin/grow/$page")->assertOk()->assertDontSee('admin.camp_')->assertDontSee('admin.sale')->assertDontSee('admin.ad')->assertDontSee('admin.push')->assertDontSee('panel.');
                }
            }
        }
        foreach (['campaigns', 'sales', "sales/$sale", 'ads', 'push'] as $page) {
            $this->assertNotSame(200, $this->as(4)->get("/admin/grow/$page")->status());
        }
    }

    public function test_the_old_addresses_lead_to_the_new_pages(): void
    {
        foreach (['campaign/basic/list' => 'campaigns', 'campaign/item/view/3' => 'campaigns', 'flash-sale/add-new' => 'sales', 'flash-sale/add-product/7' => 'sales/7', 'advertisement' => 'ads', 'advertisement/requests' => 'ads?show=waiting', 'advertisement/details/4' => 'ads', 'notification/add-new' => 'push'] as $before => $now) {
            $this->get("/admin/$before")->assertRedirect("/admin/grow/$now");
        }
    }

    // --------------------------------------------------------------- campaigns

    public function test_a_campaign_is_made_changed_and_kept_in_both_languages(): void
    {
        $this->send('campaigns', ['title_en' => 'No picture', 'module' => 1, 'start_date' => '2030-01-01', 'end_date' => '2030-01-02'])->assertStatus(422)->assertJsonPath('field', 'image');
        $this->send('campaigns', ['image' => $this->picture(), 'title_en' => 'Late', 'module' => 1, 'start_date' => '2030-01-02', 'end_date' => '2030-01-01'])->assertStatus(422)->assertJsonPath('field', 'end_date');
        $id = $this->campaign(['hours' => 1, 'start_time' => '10:00', 'end_time' => '14:00']);
        $this->assertDatabaseHas('campaigns', ['id' => $id, 'title' => 'Iftar', 'start_time' => '10:00', 'status' => 1]);
        $this->assertDatabaseHas('translations', ['translationable_id' => $id, 'key' => 'title', 'locale' => 'ar', 'value' => 'إفطار']);
        DB::table('campaign_store')->insert(['campaign_id' => $id, 'store_id' => 1, 'campaign_status' => 'confirmed']);
        $new = ['title_en' => 'Suhoor', 'module' => 1, 'start_date' => '2030-01-01', 'end_date' => '2030-01-03'];
        $this->send("campaigns/$id", ['module' => 2] + $new)->assertStatus(422)->assertJsonPath('field', 'module');
        $this->send("campaigns/$id", $new)->assertOk();
        $this->assertDatabaseHas('campaigns', ['id' => $id, 'title' => 'Suhoor', 'start_time' => null]);
        $this->send("campaigns/$id/turn", ['status' => 0])->assertOk();
        $this->assertDatabaseHas('campaigns', ['id' => $id, 'status' => 0]);
        $this->deleteJson("/admin/grow/campaigns/$id")->assertOk();
        $this->assertSame([0, 0], [DB::table('campaigns')->count(), DB::table('campaign_store')->count()]);
    }

    public function test_stores_are_answered_and_each_zone_answers_its_own(): void
    {
        $id = $this->campaign();
        foreach ([1, 2] as $store) {
            DB::table('campaign_store')->insert(['campaign_id' => $id, 'store_id' => $store, 'campaign_status' => 'pending']);
        }
        $this->as(2);
        $this->assertSame(2, Frame::counts()['joins']);
        $this->as(3);
        $this->assertSame(1, Frame::counts()['joins']);
        $this->send("campaigns/$id/stores/2", ['say' => 'confirmed'])->assertNotFound();
        $this->send("campaigns/$id/stores", ['stores' => [2]])->assertStatus(422);
        $this->send("campaigns/$id/stores/1", ['say' => 'confirmed'])->assertOk();
        $this->assertDatabaseHas('campaign_store', ['store_id' => 1, 'campaign_status' => 'confirmed']);
        $this->assertStringContainsString('"type":"campaign"', DB::table('user_notifications')->value('data'));
        $this->send("campaigns/$id/turn", ['status' => 0])->assertForbidden();
        $this->send("campaigns/$id", ['title_en' => 'x'])->assertForbidden();
        $this->deleteJson("/admin/grow/campaigns/$id")->assertForbidden();
        $this->as(1)->send("campaigns/$id/stores", ['stores' => [1, 2]])->assertOk();
        $this->assertSame(2, DB::table('campaign_store')->where('campaign_status', 'confirmed')->count());
        $this->send("campaigns/$id/stores/2", ['say' => 'out'])->assertOk();
        $this->assertSame(1, DB::table('campaign_store')->count());
        DB::table('stores')->where('id', 2)->update(['module_id' => 2]);
        $this->send("campaigns/$id/stores", ['stores' => [2]])->assertStatus(422);
    }

    public function test_the_app_shows_a_campaign_only_with_a_store_that_is_in_it_and_at_once(): void
    {
        $id = $this->campaign();
        DB::table('campaign_store')->insert(['campaign_id' => $id, 'store_id' => 1, 'campaign_status' => 'pending']);
        config(['module.current_module_data' => ['id' => 1, 'all_zone_service' => 0]]);
        $seen = fn () => count(app(\App\Http\Controllers\Api\V1\BannerController::class)->get_banners(tap(request()->duplicate(), fn ($r) => $r->headers->set('zoneId', '[1]')))->getData(true)['campaigns'] ?? []);
        $this->assertSame(0, $seen());
        $this->send("campaigns/$id/stores/1", ['say' => 'confirmed'])->assertOk();
        config(['module.current_module_data' => ['id' => 1, 'all_zone_service' => 0]]);
        $this->assertSame(1, $seen());
        $this->send("campaigns/$id/turn", ['status' => 0])->assertOk();
        config(['module.current_module_data' => ['id' => 1, 'all_zone_service' => 0]]);
        $this->assertSame(0, $seen());
    }

    // -------------------------------------------------------------- flash sales

    public function test_a_flash_sale_takes_only_products_and_discounts_that_make_sense(): void
    {
        $sale = $this->sale();
        $this->assertDatabaseHas('flash_sales', ['id' => $sale, 'admin_discount_percentage' => 60, 'vendor_discount_percentage' => 40, 'is_publish' => 0]);
        $this->send("sales/$sale/turn", ['status' => 1])->assertStatus(422);
        $add = fn (array $with) => $this->send("sales/$sale/products", $with + ['product' => $this->item(1), 'kind' => 'amount', 'discount' => 30, 'stock' => 5]);
        $add(['discount' => 100])->assertStatus(422)->assertJsonPath('field', 'discount');
        $add(['kind' => 'percent', 'discount' => 100])->assertStatus(422);
        $add(['stock' => 60])->assertStatus(422)->assertJsonPath('field', 'stock');
        $add(['stock' => 0])->assertStatus(422);
        $add([])->assertOk();
        $this->assertDatabaseHas('flash_sale_items', ['flash_sale_id' => $sale, 'price' => 70, 'discount_amount' => 30, 'available_stock' => 5]);
        $add([])->assertStatus(422)->assertJsonPath('field', 'product');
        $this->send("sales/$sale/turn", ['status' => 1])->assertOk();

        // Another sale in the same hours cannot have it, a later one can, and cannot be moved over the first.
        $other = $this->sale();
        $this->send("sales/$other/products", ['product' => $this->item(1), 'kind' => 'percent', 'discount' => 10, 'stock' => 5])->assertStatus(422);
        $later = $this->sale($days = ['start_date' => now()->addDays(5)->toDateString(), 'end_date' => now()->addDays(6)->toDateString()]);
        $this->send("sales/$later/products", ['product' => $this->item(1), 'kind' => 'percent', 'discount' => 10, 'stock' => 5])->assertOk();
        $move = ['title_en' => 'Later', 'module' => 1, 'from_time' => '10:00', 'until_time' => '22:00', 'share' => 0];
        $this->send("sales/$later", ['start_date' => now()->toDateString(), 'end_date' => now()->toDateString()] + $move)->assertStatus(422)->assertJsonPath('field', 'start_date');
        $this->send("sales/$later", $days + $move)->assertOk();
        $this->send("sales/$later", ['module' => 2] + $days + $move)->assertStatus(422)->assertJsonPath('field', 'module');

        // Fewer pieces than are sold already.
        $row = DB::table('flash_sale_items')->where('flash_sale_id', $sale)->value('id');
        DB::table('flash_sale_items')->where('id', $row)->update(['sold' => 3, 'available_stock' => 2]);
        $this->send("sales/$sale/products/$row", ['kind' => 'percent', 'discount' => 10, 'stock' => 2])->assertStatus(422);
        $this->send("sales/$sale/products/$row", ['kind' => 'percent', 'discount' => 10, 'stock' => 8])->assertOk();
        $this->assertDatabaseHas('flash_sale_items', ['id' => $row, 'available_stock' => 5, 'price' => 90]);
        $this->deleteJson("/admin/grow/sales/$sale")->assertOk();
        $this->assertSame(0, DB::table('flash_sale_items')->where('flash_sale_id', $sale)->count());
    }

    public function test_a_zone_changes_only_products_of_its_own_stores_in_a_flash_sale(): void
    {
        $sale = $this->sale();
        foreach ([1, 2] as $store) {
            $this->send("sales/$sale/products", ['product' => $this->item($store), 'kind' => 'percent', 'discount' => 10, 'stock' => 5])->assertOk();
        }
        [$mine, $theirs] = DB::table('flash_sale_items')->orderBy('id')->pluck('id')->all();
        $this->as(3)->get("/admin/grow/sales/$sale")->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('id')->all() === [$mine]);
        $this->deleteJson("/admin/grow/sales/$sale/products/$theirs")->assertNotFound();
        $this->send("sales/$sale/products/$mine/turn", ['status' => 0])->assertOk();
        $this->send("sales/$sale/turn", ['status' => 1])->assertForbidden();
        $this->send('sales', [])->assertForbidden();
        $this->deleteJson("/admin/grow/sales/$sale")->assertForbidden();
    }

    public function test_the_flash_price_ends_when_the_pieces_are_sold(): void
    {
        $sale = $this->sale();
        $this->send("sales/$sale/products", ['product' => $this->item(1), 'kind' => 'percent', 'discount' => 20, 'stock' => 2])->assertOk();
        $this->send("sales/$sale/turn", ['status' => 1])->assertOk();
        $item = Item::withoutGlobalScopes()->find($this->item(1));
        $gives = function () use ($item) {
            (new ReflectionClass(Helpers::class))->setStaticPropertyValue('flashSaleItemIds', null);

            return Helpers::product_discount_calculate($item, 100, $item->store);
        };
        $this->assertSame(['flash_sale', 20.0, 12.0], [$gives()['discount_type'], (float) $gives()['discount_amount'], (float) $gives()['admin_discount_amount']]);
        ProductLogic::update_flash_stock($item, 2)->save();
        $this->assertNotSame('flash_sale', $gives()['discount_type']);
        $this->assertNull(ProductLogic::update_flash_stock($item, 1));
    }

    // --------------------------------------------------------------------- ads

    public function test_an_ad_of_a_store_is_answered_and_the_store_reads_why(): void
    {
        $id = $this->ad();
        $this->as(2);
        $this->assertSame(1, Frame::counts()['ads']);
        $decide = fn (string $status, ?string $why = null) => $this->send("ads/$id/decide", ['status' => $status, 'why' => $why]);
        $decide('paused')->assertStatus(422);
        $decide('denied')->assertStatus(422)->assertJsonPath('field', 'why');
        $decide('denied', 'Blurry')->assertOk();
        $this->assertDatabaseHas('advertisements', ['id' => $id, 'status' => 'denied', 'cancellation_note' => 'Blurry']);
        $decide('approved')->assertOk();
        $this->assertDatabaseHas('advertisements', ['id' => $id, 'status' => 'approved', 'cancellation_note' => null]);
        $decide('denied', 'Too late')->assertStatus(422);
        $decide('paused', 'Sold out')->assertOk();
        $decide('approved')->assertOk();
        $this->assertSame(4, DB::table('user_notifications')->where('vendor_id', DB::table('stores')->where('id', 1)->value('vendor_id'))->count());
        $this->send("ads/$id/paid", ['status' => 1])->assertOk();
        $this->assertDatabaseHas('advertisements', ['id' => $id, 'is_paid' => 1]);
    }

    public function test_waddy_makes_an_ad_uses_it_again_and_keeps_the_order(): void
    {
        $said = ['store' => 1, 'kind' => 'store_promotion', 'title_en' => 'Bread', 'title_ar' => 'خبز', 'from' => now()->toDateString(), 'until' => now()->addDays(3)->toDateString(), 'rating' => 1];
        $files = fn () => ['cover_image' => $this->picture(), 'profile_image' => $this->picture()];
        $this->send('ads', $said)->assertStatus(422)->assertJsonPath('field', 'cover_image');
        $this->send('ads', ['kind' => 'video_promotion'] + $said)->assertStatus(422)->assertJsonPath('field', 'video_attachment');
        $this->send('ads', ['store' => ''] + $said + $files())->assertStatus(422)->assertJsonPath('field', 'store');
        $this->send('ads', $said + $files() + ['place' => 1])->assertOk();
        $first = Advertisement::latest('id')->first();
        $this->assertSame(['approved', 1, 1], [$first->status, $first->is_paid, $first->priority]);
        $this->send('ads', $said + $files() + ['place' => 1])->assertOk();
        $this->assertSame(2, (int) DB::table('advertisements')->where('id', $first->id)->value('priority'));

        // Used again it has files of its own, so deleting the first leaves it whole.
        $this->send('ads', $said + ['again' => $first->id])->assertOk();
        $again = Advertisement::latest('id')->first();
        $this->assertNotSame($first->cover_image, $again->cover_image);
        $this->deleteJson("/admin/grow/ads/$first->id")->assertOk();
        Storage::disk('public')->assertMissing("advertisement/$first->cover_image");
        Storage::disk('public')->assertExists("advertisement/$again->cover_image");

        // Changed to a video, the pictures go.
        $this->send("ads/$again->id", ['kind' => 'video_promotion', 'video_attachment' => UploadedFile::fake()->create('a.mp4', 100, 'video/mp4')] + $said)->assertOk();
        $this->assertNull($again->fresh()->cover_image);
        Storage::disk('public')->assertMissing("advertisement/$again->cover_image");
    }

    public function test_a_zone_sees_only_ads_of_its_stores(): void
    {
        [$mine, $theirs] = [$this->ad(), $this->ad(['store_id' => 2])];
        $this->as(3);
        $this->assertSame(1, Frame::counts()['ads']);
        $this->send("ads/$theirs/decide", ['status' => 'approved'])->assertNotFound();
        $this->deleteJson("/admin/grow/ads/$theirs")->assertNotFound();
        $this->send("ads/$mine/decide", ['status' => 'approved'])->assertOk();
    }

    // ----------------------------------------------------------- notifications

    public function test_a_notification_is_sent_once_and_only_when_phones_can_be_reached(): void
    {
        $said = ['who' => 'customer', 'title' => 'Hello', 'text' => 'Free delivery today'];
        $this->send('push', ['title' => ''] + $said)->assertStatus(422)->assertJsonPath('field', 'title');
        $this->send('push', $said)->assertStatus(422); // push is not set up: nothing is kept
        $this->assertSame(0, DB::table('notifications')->count());
        $this->send('push', ['who' => 'store', 'zone' => 2] + $said)->assertStatus(422)->assertJsonPath('field', 'zone');

        Queue::fake();
        DB::table('business_settings')->insert(['key' => 'push_notification_service_file_content', 'value' => json_encode(['project_id' => 'test'])]);
        $this->send('push', ['zone' => 1] + $said)->assertOk();
        Queue::assertPushed(SendPushNotification::class, 1);
        $this->assertDatabaseHas('notifications', ['title' => 'Hello', 'zone_id' => 1, 'tergat' => 'customer', 'status' => 1]);
        $this->send('push', ['zone' => 1] + $said)->assertStatus(422)->assertJsonPath('message', __('admin.push_same'));
        Queue::assertPushed(SendPushNotification::class, 1);
        DB::table('notifications')->delete();

        DB::table('notifications')->insert(['title' => 'Hello', 'description' => 'Free delivery today', 'tergat' => 'customer', 'status' => 1, 'created_at' => now()]);
        $this->send('push', $said)->assertStatus(422)->assertJsonPath('message', __('admin.push_same'));
        $id = DB::table('notifications')->value('id');
        $this->send("push/$id/turn", ['status' => 0])->assertOk();
        $this->assertDatabaseHas('notifications', ['id' => $id, 'status' => 0]);
        $this->as(3)->send("push/$id/turn", ['status' => 1])->assertNotFound(); // to every zone, so not this person's
        $this->send('push', $said)->assertStatus(422)->assertJsonPath('field', 'zone');
        $this->as(1)->deleteJson("/admin/grow/push/$id")->assertOk();
        $this->assertSame(0, DB::table('notifications')->count());
    }
}
