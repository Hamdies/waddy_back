<?php

namespace Tests\Unit;

use App\CentralLogics\BannerLogic;
use App\CentralLogics\CouponLogic;
use App\Models\Admin;
use App\Models\Banner;
use App\Models\Coupon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Coupons, cashback and banners of Waddy (AD-7). */
class AdminGrowTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at',
        'messages' => 'conversation_id message sender_id', 'contacts' => 'name seen', 'module_zone' => 'module_id zone_id', 'refunds' => 'order_id refund_status', 'offline_payments' => 'order_id status', 'store_documents' => 'store_id type status', 'currencies' => 'currency_code currency_symbol',
        'users' => 'f_name l_name phone email', 'orders' => 'order_status store_id zone_id module_id user_id coupon_code order_amount coupon_discount_amount original_delivery_charge', 'user_level_prizes' => 'user_id coupon_id', 'scratch_codes' => 'code coupon_id',
        'coupons' => 'start_date expire_date min_purchase max_discount discount discount_type coupon_type limit total_limit total_uses module_id status slug', 'cash_backs' => 'title customer_id cashback_type same_user_limit total_used cashback_amount min_purchase max_discount start_date end_date status is_rental',
        'cash_back_histories' => 'cash_back_id order_id user_id calculated_amount', 'banners' => 'featured', 'items' => 'order_count', 'cuisines' => 'name status', 'cuisine_store' => 'store_id cuisine_id',
    ];

    private const NUMBERS = ['order_amount', 'coupon_discount_amount', 'original_delivery_charge', 'total_uses', 'total_used', 'calculated_amount', 'featured', 'is_rental', 'order_count', 'min_purchase', 'max_discount', 'discount', 'cashback_amount'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => in_array($column, self::NUMBERS, true) ? $t->decimal($column, 24, 2)->default(0) : (in_array($column, ['limit', 'total_limit', 'same_user_limit'], true) ? $t->integer($column)->nullable() : $t->string($column)->nullable()));
            }
        }
        Schema::hasColumn('zones', 'display_name') || Schema::table('zones', fn ($t) => $t->string('display_name')->nullable());
        Schema::hasColumn('modules', 'variant') || Schema::table('modules', fn ($t) => $t->string('variant')->nullable());
        DB::table('zones')->insert(['id' => 2, 'name' => 'Z2', 'status' => 1]);
        DB::table('modules')->delete();
        DB::table('modules')->insert([['id' => 1, 'module_name' => 'Mart', 'module_type' => 'grocery', 'status' => 1], ['id' => 2, 'module_name' => 'Food', 'module_type' => 'food', 'status' => 1]]);
        DB::table('module_zone')->insert([['module_id' => 1, 'zone_id' => 1], ['module_id' => 2, 'zone_id' => 1], ['module_id' => 1, 'zone_id' => 2], ['module_id' => 2, 'zone_id' => 2]]);
        DB::table('vendors')->update(['status' => 1]);
        DB::table('stores')->update(['status' => 1, 'store_business_model' => 'commission', 'module_id' => 1, 'zone_id' => 1]);
        DB::table('stores')->where('id', 2)->update(['zone_id' => 2, 'module_id' => 2]);
        DB::table('items')->update(['status' => 1, 'is_approved' => 1]);
        DB::table('coupons')->delete();
        DB::table('banners')->delete();
        DB::table('users')->delete();
        foreach ([7 => ['Mona', 'Adel', '+201012345678'], 8 => ['Omar', null, '+201112345678']] as $id => [$first, $last, $phone]) {
            DB::table('users')->insert(['id' => $id, 'f_name' => $first, 'l_name' => $last, 'phone' => $phone]);
        }
        DB::table('business_settings')->insert(['key' => 'wallet_status', 'value' => '1']);
        // 1 owner, 2 offers in every zone, 3 offers in zone 1, 4 banners only
        foreach ([1 => [null, null], 2 => [['coupon', 'cashback', 'banner'], null], 3 => [['coupon', 'cashback', 'banner'], 1], 4 => [['banner'], null]] as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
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
        auth('admin')->forgetUser();
        $this->actingAs(Admin::withoutGlobalScopes()->find($id), 'admin')->withHeaders(['Sec-Fetch-Site' => 'same-origin']);

        return $this;
    }

    private function coupon(array $more = []): array
    {
        return $more + ['code' => 'fresh15', 'kind' => 'percent', 'discount' => 15, 'where' => 'all', 'start_date' => now()->toDateString(), 'expire_date' => now()->addDays(9)->toDateString(), 'limit' => 1];
    }

    private function made(string $code): ?Coupon
    {
        return Coupon::withoutGlobalScopes()->where('code', $code)->first();
    }

    private function codes(string $query = ''): array
    {
        return $this->get("/admin/grow/coupons$query")->assertOk()->viewData('coupons')->pluck('code')->all();
    }

    private function banner(array $more = []): array
    {
        return $more + ['title_en' => 'Ramadan', 'title_ar' => 'رمضان', 'image' => UploadedFile::fake()->image('b.png', 90, 30), 'opens' => 'store', 'store' => 1];
    }

    private function inApp(int $zone, ?int $module = 1, bool $featured = false): array
    {
        config(['module.current_module_data' => $module ? ['id' => $module, 'module_type' => 'grocery', 'all_zone_service' => 0] : null]);
        auth('admin')->forgetUser();

        return array_map(fn ($banner) => [$banner['type'], $banner['title']], BannerLogic::get_banners("[$zone]", $featured));
    }

    public function test_every_page_opens_in_both_languages_and_old_addresses_lead_here(): void
    {
        $this->postJson('/admin/grow/coupons', $this->coupon(['where' => 'stores', 'stores' => [1], 'customers' => [7]]))->assertOk();
        $this->postJson('/admin/grow/coupons', $this->coupon(['code' => 'ZONE', 'where' => 'zones', 'zones' => [1, 2]]))->assertOk();
        $this->postJson('/admin/grow/cashback', ['title_en' => 'Back', 'kind' => 'percentage', 'value' => 5, 'most' => 20, 'each' => 2, 'start_date' => now()->toDateString(), 'expire_date' => now()->toDateString()])->assertOk();
        foreach (['store' => ['store' => 1], 'product' => ['product' => 1], 'link' => ['link' => 'https://waddy.test', 'module' => 1]] as $opens => $more) {
            $this->postJson('/admin/grow/banners', $this->banner(['opens' => $opens] + $more))->assertOk();
        }
        foreach (['en', 'ar'] as $language) {
            foreach ([1, 3] as $who) {
                foreach (['coupons', 'coupons?show=ended', 'coupons?show=rewards', 'coupons?show=stores', 'coupons?q=none', 'coupons?add=1', 'cashback', 'banners', 'banners?show=stores'] as $page) {
                    $answer = $this->as($who)->withSession(['local' => $language])->get("/admin/grow/$page")->assertOk()->assertDontSee('panel.');
                    foreach (['offer_', 'coupons_', 'cash_', 'banner_', 'banners_', 'pick_', 'bonus_', 'page_'] as $word) {
                        $answer->assertDontSee("admin.$word");
                    }
                }
            }
        }
        $this->as(1);
        foreach (['coupon' => 'coupons', 'coupon/edit/3' => 'coupons', 'panel/promotions' => 'coupons', 'users/cashback' => 'cashback', 'users/cashback/edit/2' => 'cashback', 'banner' => 'banners', 'banner/edit/1' => 'banners', 'promotional-banner/add-new' => 'banners', 'promotional-banner/edit/4' => 'banners'] as $old => $new) {
            $this->assertStringEndsWith("/admin/grow/$new", $this->get("/admin/$old")->assertRedirect()->headers->get('Location'), $old);
        }
        $this->as(4)->get('/admin/grow/coupons')->assertRedirect();
        $this->get('/admin/grow/cashback')->assertRedirect();
        $this->get('/admin/grow/banners')->assertOk();
    }

    public function test_a_coupon_says_whom_it_is_for(): void
    {
        $this->postJson('/admin/grow/coupons', $this->coupon(['max_discount' => 40, 'module' => 2]))->assertOk();
        $all = $this->made('FRESH15');
        $this->assertSame(['default', 'percent', 15.0, 40.0, 1, '["all"]', 'admin'], [$all->coupon_type, $all->discount_type, $all->discount, $all->max_discount, $all->status, $all->customer_id, $all->created_by]);
        $this->assertEquals(2, $all->module_id);
        $this->assertSame(['en' => '15% off', 'ar' => __('panel.off_percent', ['value' => 15], 'ar')], DB::table('translations')->where('translationable_type', Coupon::class)->where('translationable_id', $all->id)->pluck('value', 'locale')->all());

        $this->postJson('/admin/grow/coupons', $this->coupon(['code' => 'FIRST', 'where' => 'first', 'limit' => 9]))->assertOk();
        $this->assertSame(['first_order', 1, null], [$this->made('FIRST')->coupon_type, $this->made('FIRST')->limit, $this->made('FIRST')->module_id]);

        // Two stores of different kinds: any kind, but only these stores.
        $this->postJson('/admin/grow/coupons', $this->coupon(['code' => 'BOTH', 'where' => 'stores', 'stores' => [1, 2], 'module' => 1]))->assertOk();
        $this->assertSame(['store_wise', '["1","2"]', null], [$this->made('BOTH')->coupon_type, $this->made('BOTH')->data, $this->made('BOTH')->module_id]);
        $this->postJson('/admin/grow/coupons', $this->coupon(['code' => 'ONE1', 'where' => 'stores', 'stores' => [2], 'customers' => [7]]))->assertOk();
        $one = $this->made('ONE1');
        $this->assertSame([200, 404, 408], [CouponLogic::is_valide($one, 7, 2, 2), CouponLogic::is_valide($one, 7, 1, 2), CouponLogic::is_valide($one, 8, 2, 2)]);

        // A free delivery is for all stores.
        $this->postJson('/admin/grow/coupons', $this->coupon(['code' => 'FREE', 'kind' => 'free_delivery', 'where' => 'zones', 'discount' => '']))->assertOk();
        $this->assertSame(['free_delivery', 0.0, '""'], [$this->made('FREE')->coupon_type, $this->made('FREE')->discount, $this->made('FREE')->data]);

        foreach ([['code' => 'ab'], ['code' => 'FREE'], ['code' => 'عربي'], ['discount' => 101], ['discount' => 0], ['where' => 'zones'], ['where' => 'zones', 'zones' => [99]], ['where' => 'stores'], ['where' => 'stores', 'stores' => [99]], ['customers' => [99]], ['expire_date' => '2020-01-01'], ['module' => 55], ['kind' => 'amount', 'discount' => 50, 'min_purchase' => 30]] as $wrong) {
            $this->postJson('/admin/grow/coupons', $this->coupon($wrong + ['code' => 'WRONG']))->assertStatus(422);
        }
        $this->assertNull($this->made('WRONG'));
    }

    public function test_changing_a_coupon_keeps_what_was_not_changed(): void
    {
        $this->postJson('/admin/grow/coupons', $this->coupon(['where' => 'zones', 'zones' => [1]]))->assertOk();
        $id = $this->made('FRESH15')->id;
        DB::table('coupons')->where('id', $id)->update(['total_uses' => 6]);
        $this->postJson("/admin/grow/coupons/$id/turn", ['status' => 0])->assertOk();
        $this->postJson("/admin/grow/coupons/$id", $this->coupon(['discount' => 20, 'where' => 'zones', 'zones' => [1], 'title_ar' => 'خصم']))->assertOk();
        $now = $this->made('FRESH15');
        $this->assertSame([0, 6, 20.0, '["1"]'], [$now->status, $now->total_uses, $now->discount, $now->data], 'A paused coupon stays paused');
        $this->assertSame('خصم', DB::table('translations')->where('translationable_id', $id)->where('locale', 'ar')->where('translationable_type', Coupon::class)->value('value'));
        $this->deleteJson("/admin/grow/coupons/$id")->assertOk();
        $this->assertNull($this->made('FRESH15'));
        $this->assertSame(0, DB::table('translations')->where('translationable_type', Coupon::class)->count());
    }

    public function test_the_lists_keep_rewards_and_stores_apart_and_count_what_a_code_brought(): void
    {
        $day = ['start_date' => now()->subDays(9)->toDateString(), 'expire_date' => now()->addDay()->toDateString(), 'discount' => 10, 'discount_type' => 'percent', 'coupon_type' => 'default', 'customer_id' => '["all"]', 'status' => 1, 'created_by' => 'admin', 'module_id' => 1, 'store_id' => null];
        foreach ([1 => ['code' => 'NOW1'], 2 => ['code' => 'OLD1', 'expire_date' => '2026-01-01'], 3 => ['code' => 'FULL', 'total_limit' => 2, 'total_uses' => 2], 4 => ['code' => 'WADDY-XP', 'customer_id' => '["7"]'], 5 => ['code' => 'WADDY-SC', 'customer_id' => '["8"]'], 6 => ['code' => 'THEIRS', 'created_by' => 'vendor', 'store_id' => 1], 7 => ['code' => 'FAR', 'created_by' => 'vendor', 'store_id' => 2], 8 => ['code' => 'SHIP', 'coupon_type' => 'free_delivery', 'module_id' => 2]] as $id => $row) {
            DB::table('coupons')->insert(['id' => $id] + $row + $day);
        }
        DB::table('user_level_prizes')->insert(['user_id' => 7, 'coupon_id' => 4]);
        DB::table('scratch_codes')->insert(['code' => 'X', 'coupon_id' => 5]);
        foreach ([['now1', 'delivered', 200, 20, 15, 1], ['NOW1', 'delivered', 100, 10, 15, 2], ['NOW1', 'canceled', 900, 90, 15, 1], ['SHIP', 'delivered', 80, 0, 25, 1]] as [$code, $status, $amount, $cut, $delivery, $zone]) {
            DB::table('orders')->insert(['coupon_code' => mb_strtoupper($code), 'order_status' => $status, 'order_amount' => $amount, 'coupon_discount_amount' => $cut, 'original_delivery_charge' => $delivery, 'zone_id' => $zone, 'store_id' => $zone]);
        }
        $this->assertSame(['SHIP', 'NOW1'], $this->codes());
        $this->assertSame(['FULL', 'OLD1'], $this->codes('?show=ended'));
        $this->assertSame(['WADDY-SC', 'WADDY-XP'], $this->codes('?show=rewards'));
        $this->assertSame(['FAR', 'THEIRS'], $this->codes('?show=stores'));
        $this->assertSame(['NOW1'], $this->codes('?kind=grocery'));
        $this->assertSame(['WADDY-SC', 'WADDY-XP'], $this->codes('?q=waddy'));
        $sales = $this->get('/admin/grow/coupons')->viewData('sales');
        $this->assertSame([2, 300.0, 30.0], [(int) $sales['NOW1']->orders, (float) $sales['NOW1']->sales, (float) $sales['NOW1']->cut]);
        $file = $this->get('/admin/grow/coupons/file?as=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('SHIP', $file);
        $this->assertStringNotContainsString('WADDY-XP', $file);

        // A reward and a store's code can be paused, not changed.
        foreach ([4, 6] as $id) {
            $this->postJson("/admin/grow/coupons/$id/turn", ['status' => 0])->assertOk();
            $this->postJson("/admin/grow/coupons/$id", $this->coupon())->assertStatus(422);
            $this->deleteJson("/admin/grow/coupons/$id")->assertStatus(422);
        }

        // Of zone 1: only what stays in it.
        $this->as(3);
        $this->assertSame(['THEIRS'], $this->codes('?show=stores'));
        $this->assertSame(200.0, (float) $this->get('/admin/grow/coupons')->viewData('sales')['NOW1']->sales);
        foreach ([1, 4, 7] as $id) {
            $this->postJson("/admin/grow/coupons/$id/turn", ['status' => 0])->assertStatus(422);
        }
        $this->postJson('/admin/grow/coupons/6/turn', ['status' => 1])->assertOk();
        $this->deleteJson('/admin/grow/coupons/1')->assertStatus(422);
        foreach ([['where' => 'all'], ['kind' => 'free_delivery'], ['where' => 'zones', 'zones' => [2]], ['where' => 'zones', 'zones' => [1, 2]], ['where' => 'stores', 'stores' => [2]]] as $wide) {
            $this->postJson('/admin/grow/coupons', $this->coupon($wide))->assertStatus(422);
        }
        $this->postJson('/admin/grow/coupons', $this->coupon(['where' => 'stores', 'stores' => [1]]))->assertOk();
        $id = $this->made('FRESH15')->id;
        $this->postJson("/admin/grow/coupons/$id/turn", ['status' => 0])->assertOk();
        $this->deleteJson("/admin/grow/coupons/$id")->assertOk();
    }

    public function test_cashback(): void
    {
        $said = ['title_en' => 'Back', 'title_ar' => 'رجوع', 'kind' => 'percentage', 'value' => 5, 'most' => 20, 'least' => 100, 'each' => 2, 'customers' => [7], 'start_date' => now()->toDateString(), 'expire_date' => now()->addDays(3)->toDateString()];
        $this->postJson('/admin/grow/cashback', $said)->assertOk();
        $made = DB::table('cash_backs')->first();
        $this->assertSame(['["7"]', 'percentage', 5.0, 20.0, 100.0], [$made->customer_id, $made->cashback_type, (float) $made->cashback_amount, (float) $made->max_discount, (float) $made->min_purchase]);
        foreach ([['title_en' => '', 'title_ar' => ''], ['value' => 101], ['most' => ''], ['each' => 0], ['customers' => [99]], ['expire_date' => '2020-01-01'], ['kind' => 'amount', 'value' => 150]] as $wrong) {
            $this->postJson('/admin/grow/cashback', $wrong + $said)->assertStatus(422);
        }
        DB::table('orders')->insert([['id' => 1, 'order_status' => 'delivered'], ['id' => 2, 'order_status' => 'canceled']]);
        DB::table('cash_back_histories')->insert([['cash_back_id' => $made->id, 'order_id' => 1, 'calculated_amount' => 12], ['cash_back_id' => $made->id, 'order_id' => 2, 'calculated_amount' => 9]]);
        $this->assertSame([$made->id => 12.0], $this->get('/admin/grow/cashback')->assertDontSee(__('admin.cash_closed'))->viewData('given')->all());
        $this->postJson("/admin/grow/cashback/$made->id/turn", ['status' => 0])->assertOk();
        $this->postJson("/admin/grow/cashback/$made->id", ['kind' => 'amount', 'value' => 10, 'customers' => []] + $said)->assertOk();
        $now = DB::table('cash_backs')->first();
        $this->assertSame(['["all"]', 'amount', '0'], [$now->customer_id, $now->cashback_type, (string) $now->status]);
        // It counts in every zone.
        $this->as(3)->get('/admin/grow/cashback')->assertOk()->assertDontSee('gr-cash');
        $this->postJson('/admin/grow/cashback', $said)->assertForbidden();
        $this->deleteJson("/admin/grow/cashback/$made->id")->assertForbidden();
        $this->as(2)->deleteJson("/admin/grow/cashback/$made->id")->assertOk();
        $this->assertSame(0, DB::table('cash_backs')->count());
        DB::table('business_settings')->where('key', 'wallet_status')->update(['value' => '0']);
        $this->get('/admin/grow/cashback')->assertSee(__('admin.cash_closed'));
    }

    public function test_a_banner_shows_where_its_store_product_or_page_is_for(): void
    {
        $this->postJson('/admin/grow/banners', $this->banner())->assertOk();
        $this->postJson('/admin/grow/banners', $this->banner(['title_en' => 'Item', 'opens' => 'product', 'product' => 1, 'featured' => 1]))->assertOk();
        $this->postJson('/admin/grow/banners', $this->banner(['title_en' => 'All', 'opens' => 'link', 'link' => 'https://waddy.test', 'module' => 1]))->assertOk();
        $this->postJson('/admin/grow/banners', $this->banner(['title_en' => 'Two', 'opens' => 'link', 'link' => 'https://waddy.test', 'module' => 1, 'zone' => 2]))->assertOk();
        $rows = DB::table('banners')->orderBy('id')->get();
        $this->assertSame([['store_wise', '1', '1'], ['item_wise', '1', '1'], ['default', '0', null], ['default', '0', '2']], $rows->map(fn ($b) => [$b->type, (string) $b->data, $b->zone_id === null ? null : (string) $b->zone_id])->all());
        Storage::disk('public')->assertExists("banner/{$rows[0]->image}");

        $this->assertSame([['store_wise', 'Ramadan'], ['item_wise', 'Item'], ['default', 'All']], $this->inApp(1));
        $this->assertSame([['default', 'All'], ['default', 'Two']], $this->inApp(2));
        $this->assertSame([], $this->inApp(1, 2));
        $this->assertSame([['item_wise', 'Item']], $this->inApp(1, null, true));

        // A product that is off has nothing to open, and a banner switched off goes at once.
        DB::table('items')->where('id', 1)->update(['status' => 0]);
        $this->as(1)->get('/admin/grow/banners')->assertSee(__('admin.banner_off_product'));
        $this->postJson("/admin/grow/banners/{$rows[0]->id}/turn", ['status' => 0])->assertOk();
        $this->assertSame([['default', 'All']], $this->inApp(1));

        $this->as(1);
        foreach ([['image' => ''], ['title_en' => '', 'title_ar' => ''], ['store' => 99], ['store' => ''], ['opens' => 'product', 'product' => 99], ['opens' => 'link', 'link' => 'waddy', 'module' => 1], ['opens' => 'link', 'link' => 'https://waddy.test'], ['opens' => 'link', 'link' => 'https://waddy.test', 'module' => 1, 'zone' => 9]] as $wrong) {
            $this->postJson('/admin/grow/banners', $this->banner($wrong))->assertStatus(422);
        }
        // Without a new picture the old one stays.
        $this->postJson("/admin/grow/banners/{$rows[0]->id}", ['image' => null, 'opens' => 'link', 'link' => 'https://waddy.test', 'module' => 2] + $this->banner())->assertOk();
        $now = Banner::withoutGlobalScopes()->find($rows[0]->id);
        $this->assertSame([$rows[0]->image, 'default', 2, null, false], [$now->image, $now->type, $now->module_id, $now->zone_id, $now->status]);
        $this->deleteJson("/admin/grow/banners/{$rows[0]->id}")->assertOk();
        Storage::disk('public')->assertMissing("banner/{$rows[0]->image}");
    }

    public function test_banners_of_one_zone_and_of_the_stores(): void
    {
        DB::table('banners')->insert([['id' => 1, 'title' => 'All', 'type' => 'default', 'data' => '0', 'zone_id' => null, 'module_id' => 1, 'created_by' => 'admin', 'status' => 1], ['id' => 2, 'title' => 'Mine', 'type' => 'store_wise', 'data' => '1', 'zone_id' => 1, 'module_id' => 1, 'created_by' => 'admin', 'status' => 1],
            ['id' => 3, 'title' => 'Own1', 'type' => 'store_wise', 'data' => '1', 'zone_id' => 1, 'module_id' => 1, 'created_by' => 'store', 'status' => 1], ['id' => 4, 'title' => 'Own2', 'type' => 'store_wise', 'data' => '2', 'zone_id' => 2, 'module_id' => 2, 'created_by' => 'store', 'status' => 1]]);
        $shown = fn (string $query = '') => $this->get("/admin/grow/banners$query")->assertOk()->viewData('banners')->pluck('id')->all();
        $this->assertSame([2, 1], $shown());
        $this->assertSame([4, 3], $shown('?show=stores'));
        $this->assertSame([1], $shown('?zone=2'));
        $this->postJson('/admin/grow/banners/4/turn', ['status' => 0])->assertOk();
        $this->postJson('/admin/grow/banners/4', $this->banner())->assertNotFound();
        $this->deleteJson('/admin/grow/banners/4')->assertNotFound();

        $this->as(3);
        $this->assertSame([2], $shown());
        $this->assertSame([3], $shown('?show=stores'));
        $this->postJson('/admin/grow/banners/1/turn', ['status' => 0])->assertNotFound();
        $this->postJson('/admin/grow/banners', $this->banner(['store' => 2]))->assertStatus(422);
        $this->postJson('/admin/grow/banners', $this->banner(['opens' => 'link', 'link' => 'https://waddy.test', 'module' => 1]))->assertStatus(422);
        $this->postJson('/admin/grow/banners', $this->banner(['opens' => 'link', 'link' => 'https://waddy.test', 'module' => 1, 'zone' => 1]))->assertOk();
    }

    public function test_looking_up_stores_products_and_customers(): void
    {
        DB::table('stores')->where('id', 1)->update(['name' => 'Koshary Corner']);
        DB::table('stores')->where('id', 2)->update(['name' => 'Koshary Far']);
        DB::table('items')->where('id', 1)->update(['name' => 'Oat milk', 'store_id' => 1]);
        $found = fn (string $what, string $typed) => array_column($this->getJson("/admin/grow/pick/$what?q=" . urlencode($typed))->assertOk()->json('rows'), 'id');
        $this->assertSame([1, 2], $found('stores', 'koshary'));
        $this->assertSame([1], $found('products', 'oat'));
        $this->assertSame([7], $found('customers', '010 1234 5678'));
        $this->assertSame([], $found('customers', ' '));
        $this->as(3);
        $this->assertSame([1], $found('stores', 'koshary'));
        $this->as(4);
        $this->assertSame([1, 2], $found('stores', 'koshary'));
        $this->getJson('/admin/grow/pick/customers?q=mona')->assertForbidden();
        $this->getJson('/admin/grow/pick/admins?q=a')->assertForbidden();
    }
}
