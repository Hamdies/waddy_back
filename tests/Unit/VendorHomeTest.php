<?php

namespace Tests\Unit;

use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\StoreHome;
use App\Services\StoreSalesReportService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** The dashboard's Home and search window (RD-2). Store 1 is signed in; nothing of store 2 may show. */
class VendorHomeTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'orders' => 'store_id user_id is_guest order_status order_type payment_method payment_status order_amount module_id zone_id schedule_at scheduled delivery_man_id prescription_order delivery_address processing_time canceled_by confirmed processing handover picked_up delivered canceled failed promised_delivery_at rider_at_store_at transaction_reference',
        'order_details' => 'order_id item_id quantity price item_details discount_on_item total_add_on_price',
        'order_transactions' => 'order_id vendor_id store_amount admin_commission admin_expense delivery_fee_comission status',
        'refunds' => 'order_id refund_amount refund_status',
        'users' => 'f_name l_name phone email image',
        'currencies' => 'currency_code currency_symbol',
        'conversations' => 'sender_id receiver_id unread_message_count last_message_id',
        'messages' => 'conversation_id sender_id message',
        'employee_roles' => 'name modules store_id status',
        'store_documents' => 'store_id type status number issued_by holder_name expires_at file file_disk details note reviewed_by reviewed_at',
        'catalog_products' => 'barcode name',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_12_31_000002_create_store_tip_tables.php'))->up();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    in_array($column, ['order_amount', 'quantity'], true) ? $t->decimal($column)->nullable() : $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        Schema::table('stores', function ($t) {
            foreach (['active', 'busy_extra_minutes', 'busy_until', 'paused_until', 'pos_system', 'reviews_section', 'tin', 'tin_expire_date', 'comission'] as $column) {
                $t->string($column)->nullable();
            }
        });
        Schema::table('vendor_employees', function ($t) {
            foreach (['f_name', 'l_name', 'email', 'employee_role_id', 'is_logged_in'] as $column) {
                $t->string($column)->nullable();
            }
        });
        DB::table('stores')->update(['active' => 1, 'store_business_model' => 'commission', 'self_delivery_system' => 0, 'sub_self_delivery' => 0, 'reviews_section' => 1]);
        DB::table('business_settings')->insert(['key' => 'store_review_reply', 'value' => '1']);
        DB::table('users')->insert(['id' => 7, 'f_name' => 'Mona', 'l_name' => 'Adel', 'phone' => '+201000000007']);
        config(['order_confirmation_model' => 'store', 'app.timezone' => 'UTC', 'app.local_timezone' => 'Africa/Cairo']);
        cache()->put('store_kitchen_minutes_1', [], 600);
        // 5 pm in Cairo, whatever the time of the test.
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

    private function order(int $id, array $with = [], int $item = 1, int $quantity = 1): void
    {
        DB::table('orders')->insert($with + ['id' => $id, 'store_id' => 1, 'user_id' => 7, 'is_guest' => 0, 'order_status' => 'pending', 'order_type' => 'delivery', 'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid', 'order_amount' => 100, 'module_id' => 1, 'zone_id' => 1, 'scheduled' => 0, 'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_details')->insert(['order_id' => $id, 'item_id' => $item, 'quantity' => $quantity, 'price' => 50, 'item_details' => '{}', 'discount_on_item' => 0, 'total_add_on_price' => 0]);
    }

    private function home(?array $may = null, int $store = 1): StoreHome
    {
        return new StoreHome(Store::find($store), fn ($module) => $may === null || in_array($module, $may, true));
    }

    /** @return array<string, array> key => line */
    private function needs(?array $may = null): array
    {
        return array_column($this->home($may)->needs(), null, 'key');
    }

    private function asEmployee(array $modules): void
    {
        DB::table('employee_roles')->insert(['id' => 1, 'name' => 'R', 'modules' => json_encode($modules), 'store_id' => 1, 'status' => 1]);
        DB::table('vendor_employees')->insert(['id' => 1, 'vendor_id' => 1, 'store_id' => 1, 'f_name' => 'Sara', 'employee_role_id' => 1, 'is_logged_in' => 1, 'status' => 1]);
        auth('vendor')->logout();
        $this->actingAs(VendorEmployee::find(1), 'vendor_employee');
    }

    public function test_a_calm_day_says_so(): void
    {
        $this->assertSame([], $this->needs());
        $this->get('/vendor-panel')->assertOk()->assertSee(__('panel.needs_none'))->assertSee('wh-today', false);
        $this->get('/vendor-panel/home')->assertOk()->assertDontSee('<html', false);
    }

    public function test_waiting_and_late_orders_are_named_with_a_way_to_open_them(): void
    {
        $this->order(1, ['created_at' => now()->subMinutes(7)]);
        $this->order(2, ['created_at' => now()->subMinutes(2)]); // not long yet
        foreach ([3 => 5, 4 => 30, 5 => 10, 6 => 20, 7 => -5] as $id => $late) {
            $this->order($id, ['order_status' => 'processing', 'processing' => now()->subMinutes(20 + $late), 'processing_time' => 20]);
        }
        $this->order(8, ['store_id' => 2, 'created_at' => now()->subHour()]);

        $needs = $this->needs(['order']);
        $this->assertSame(['new-1', 'late-4', 'late-6', 'late-5', 'late'], array_keys($needs));
        $this->assertStringEndsWith('/order/board#4', $needs['late-4']['url']);
        $this->assertStringContainsString('30 min late', $needs['late-4']['title']);
        $this->assertSame([], $this->needs([]), 'nothing without permission');
    }

    public function test_more_time_is_suggested_only_when_there_is_more_than_usual(): void
    {
        for ($day = 1; $day <= 6; $day++) { // one order in the kitchen at this time on six days
            $at = now()->subDays($day)->subMinutes(10);
            $this->order(100 + $day, ['order_status' => 'delivered', 'created_at' => $at, 'handover' => $at->copy()->addMinutes(25), 'delivered' => $at->copy()->addMinutes(40)]);
        }
        foreach (range(1, 4) as $id) {
            $this->order($id);
        }
        $this->assertSame(1.0, $this->home()->usual());
        $this->assertArrayNotHasKey('busy', $this->needs());
        $this->order(5);
        $this->assertSame('extra10', $this->needs()['busy']['status']);
        $this->assertArrayNotHasKey('busy', $this->needs(['order']), 'needs the permission to change the store status');

        $this->postJson('/vendor-panel/store-status', ['status' => 'extra10'])->assertOk();
        $this->assertArrayNotHasKey('busy', $this->needs(), 'done already');
    }

    public function test_no_suggestion_without_enough_days_to_compare(): void
    {
        foreach (range(1, 9) as $id) {
            $this->order($id);
        }
        $this->assertNull($this->home()->usual());
        $this->assertArrayNotHasKey('busy', $this->needs());
    }

    public function test_products_that_sell_and_cannot_be_bought(): void
    {
        DB::table('items')->where('id', 1)->update(['status' => 0]);
        $this->order(1, ['order_status' => 'delivered', 'created_at' => now()->subDays(3)], 1, 2);
        $this->assertArrayNotHasKey('gone-1', $this->needs(), 'two in two weeks are not missed');
        cache()->forget('store_sold_1');
        $this->order(2, ['order_status' => 'delivered', 'created_at' => now()->subDays(2)], 1, 4);
        $line = $this->needs()['gone-1'];
        $this->assertSame(1, $line['switch']);
        $this->assertStringContainsString('6', $line['about']);

        $this->putJson('/vendor-panel/item/menu/status', ['ids' => [1], 'status' => true])->assertOk();
        $this->assertArrayNotHasKey('gone-1', $this->needs());

        DB::table('items')->where('id', 1)->update(['status' => 0, 'available_again_at' => now()->addHour()]);
        $this->assertArrayNotHasKey('gone-1', $this->needs(), 'comes back by itself');
        DB::table('items')->where('id', 1)->update(['status' => 1, 'stock' => 0, 'available_again_at' => null]);
        $needs = $this->needs();
        $this->assertStringContainsString('stock-count?search=I1', $needs['gone-1']['url']);
        $this->assertArrayHasKey('low', $needs);
    }

    public function test_a_search_in_vain_can_be_added_or_put_away_by_who_may_change_products(): void
    {
        DB::table('stores')->where('id', 1)->update(['item_section' => 1, 'zone_id' => 1, 'module_id' => 1]);
        foreach (['a', 'b', 'c'] as $who) {
            DB::table('customer_searches')->insert(['who' => $who, 'words' => 'oat milk', 'zones' => ',1,', 'module_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $line = collect($this->needs())->firstWhere('skip', 'search:oat milk');
        $this->assertStringContainsString('name=oat%20milk', $line['url']);
        $this->get('/vendor-panel')->assertOk()->assertSee('data-skip="search:oat milk"', false);
        $this->assertNull(collect($this->needs(['order']))->firstWhere('skip', 'search:oat milk'));

        $this->postJson('/vendor-panel/home/skip', ['tip' => 'anything'])->assertStatus(422);
        $this->postJson('/vendor-panel/home/skip', ['tip' => 'search:oat milk'])->assertOk()->assertJson(['message' => __('panel.need_skip_done')]);
        $this->assertNull(collect($this->needs())->firstWhere('skip', 'search:oat milk'));
        $this->assertEquals([1], DB::table('store_skipped_tips')->pluck('store_id')->all());

        $this->asEmployee(['order']);
        $this->postJson('/vendor-panel/home/skip', ['tip' => 'search:rice']);
        $this->assertSame(1, DB::table('store_skipped_tips')->count());
    }

    public function test_messages_count_only_when_the_other_side_wrote_last(): void
    {
        DB::table('user_infos')->insert([['id' => 1, 'vendor_id' => 1, 'user_id' => null, 'f_name' => 'S1'], ['id' => 2, 'vendor_id' => null, 'user_id' => 7, 'f_name' => 'Mona']]);
        DB::table('messages')->insert([['id' => 1, 'conversation_id' => 1, 'sender_id' => 1, 'message' => 'from us'], ['id' => 2, 'conversation_id' => 1, 'sender_id' => 2, 'message' => 'Are you open?']]);
        DB::table('conversations')->insert(['id' => 1, 'sender_id' => 2, 'receiver_id' => 1, 'unread_message_count' => 1, 'last_message_id' => 1]);
        $this->assertArrayNotHasKey('messages', $this->needs());
        DB::table('conversations')->update(['last_message_id' => 2]);
        $this->assertStringContainsString('Are you open?', $this->needs()['messages']['about']);
        $this->assertArrayNotHasKey('messages', $this->needs(['order', 'item']));
    }

    public function test_a_low_review_is_answered_from_home(): void
    {
        DB::table('reviews')->update(['rating' => 2, 'comment' => 'Cold <b>food</b>']);
        $line = $this->needs()['review-1'];
        $this->assertArrayNotHasKey('review-2', $this->needs(), 'store 2');
        $this->get('/vendor-panel/home')->assertDontSee('<b>food</b>', false);
        $this->postJson("/vendor-panel/store-reply/{$line['review']['id']}", ['reply' => 'Sorry'])->assertOk()->assertJson(['message' => __('panel.need_review_done')]);
        $this->assertArrayNotHasKey('review-1', $this->needs());
        $this->postJson('/vendor-panel/store-reply/2', ['reply' => 'x'])->assertNotFound();
        DB::table('business_settings')->where('key', 'store_review_reply')->update(['value' => '0']);
        DB::table('reviews')->update(['reply' => null]);
        $this->assertArrayNotHasKey('review-1', $this->needs(), 'answers are switched off');
    }

    public function test_papers_that_end_or_were_refused_are_sent_from_home(): void
    {
        Storage::fake('local');
        $paper = fn (string $type, string $status, ?string $ends, int $store = 1) => DB::table('store_documents')->insert(['store_id' => $store, 'type' => $type, 'status' => $status, 'expires_at' => $ends, 'created_at' => now()]);
        $paper('health_licence', 'verified', now()->addDays(12)->toDateString());
        $paper('commercial_register', 'verified', now()->addYear()->toDateString());
        $paper('national_id', 'rejected', null, 2);
        $this->assertSame(['paper-health_licence'], array_keys($this->needs(['my_shop'])));

        $this->postJson('/vendor-panel/document', ['type' => 'health_licence', 'file' => UploadedFile::fake()->create('a.txt', 5, 'text/plain')])->assertStatus(422);
        $this->postJson('/vendor-panel/document', ['type' => 'bank', 'file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])->assertStatus(422);
        $this->postJson('/vendor-panel/document', ['type' => 'health_licence', 'file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])->assertOk();
        $this->assertSame([], $this->needs(['my_shop']), 'Waddy is checking it');
        $this->assertSame(1, DB::table('store_documents')->where(['store_id' => 1, 'type' => 'health_licence', 'status' => 'pending'])->count());

        $this->asEmployee(['order']);
        $this->postJson('/vendor-panel/document', ['type' => 'health_licence', 'file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])->assertRedirect();
        $this->assertSame(2, DB::table('store_documents')->where('store_id', 1)->where('type', 'health_licence')->count());
    }

    public function test_a_store_closed_by_hand_in_its_hours_is_told(): void
    {
        DB::table('stores')->where('id', 1)->update(['active' => 0]);
        $this->assertArrayNotHasKey('closed', $this->needs(), 'no hours known');
        DB::table('store_schedule')->insert(['store_id' => 1, 'day' => now('Africa/Cairo')->dayOfWeek, 'opening_time' => '09:00:00', 'closing_time' => '16:00:00']);
        $this->assertArrayNotHasKey('closed', $this->needs());
        DB::table('store_schedule')->update(['closing_time' => '23:00:00']);
        $this->assertSame('open', $this->needs()['closed']['status']);
        DB::table('stores')->where('id', 1)->update(['paused_until' => now()->addMinutes(10)]);
        $this->assertArrayNotHasKey('closed', $this->needs(), 'opens by itself');
    }

    public function test_today_equals_the_apps_report(): void
    {
        $id = 1;
        foreach ([0, 1] as $day) {
            foreach ([9 => 'delivered', 12 => 'delivered', 13 => 'canceled', 16 => 'delivered', 21 => 'delivered'] as $hour => $status) {
                $at = Carbon::parse('2026-11-18', 'Africa/Cairo')->subDays($day)->setTime($hour, 10)->setTimezone(date_default_timezone_get());
                if ($at->isFuture()) {
                    continue;
                }
                $this->order($id++, ['order_status' => $status, 'canceled_by' => $status === 'canceled' ? 'customer' : null, 'order_amount' => 50 + 10 * $hour + $day, 'created_at' => $at, 'processing' => $at, 'handover' => $at->copy()->addMinutes(10 + $hour)]);
            }
        }
        $this->order(99, ['store_id' => 2, 'order_status' => 'delivered', 'order_amount' => 9999]);
        $today = $this->home()->today();
        $report = StoreSalesReportService::build(Store::find(1), 'today');
        foreach (['now' => 'current', 'before' => 'previous'] as $ours => $theirs) {
            $this->assertEquals($report[$theirs]['sales'], $today[$ours]['sales']);
            $this->assertSame($report[$theirs]['orders'], $today[$ours]['orders']);
            $this->assertSame($report[$theirs]['prep_minutes'], $today[$ours]['prep']);
        }
        $this->assertSame([3, 3, 1, 1], [$today['now']['orders'], $today['before']['orders'], $today['now']['canceled'], $today['before']['canceled']]);
        $hours = array_column($today['hours'], null, 'hour');
        $this->assertSame([1, 1], [$hours['9 am']['today'], $hours['9 am']['yesterday']]);
        $this->assertSame([null, 1], [$hours['9 pm']['today'], $hours['9 pm']['yesterday']], 'later today is empty, not zero');
    }

    public function test_the_next_hours(): void
    {
        $this->order(1, ['scheduled' => 1, 'schedule_at' => now()->addHours(3)]);
        $this->order(2, ['scheduled' => 1, 'schedule_at' => now()->addHours(2), 'order_status' => 'confirmed', 'confirmed' => now()]);
        $this->order(3, ['scheduled' => 1, 'schedule_at' => now()->addDays(2)]);
        for ($id = 20; $id < 32; $id++) {
            $this->order($id, ['order_status' => 'delivered', 'created_at' => now()->subWeek()->addHours(1)]);
        }
        $next = $this->home()->next();
        $this->assertSame(['6 pm', '7:00 pm', '8:00 pm'], array_column($next, 'when'));
        $this->assertStringContainsString('6:50 pm', $next[1]['text'], 'ten minutes before, as the store page promises');
        $this->assertStringContainsString('not accepted yet', $next[2]['text']);
    }

    public function test_an_employee_sees_no_money(): void
    {
        $this->order(1, ['order_status' => 'delivered', 'order_amount' => 777]);
        $this->asEmployee(['order']);
        $this->get('/vendor-panel')->assertOk()->assertDontSee('777')->assertDontSee('wh-today', false);
        $this->get('/vendor-panel/section/money')->assertRedirect();
    }

    public function test_this_years_earnings_are_the_stores_own(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction('MONTH', fn ($date) => (int) substr($date, 5, 2));
        DB::table('order_transactions')->insert([
            ['order_id' => 1, 'vendor_id' => 1, 'store_amount' => 80, 'admin_commission' => 20, 'admin_expense' => 0, 'delivery_fee_comission' => 0, 'status' => null, 'created_at' => now()],
            ['order_id' => 2, 'vendor_id' => 2, 'store_amount' => 900, 'admin_commission' => 90, 'admin_expense' => 0, 'delivery_fee_comission' => 0, 'status' => null, 'created_at' => now()],
        ]);
        $year = $this->home()->year();
        $this->assertSame([80.0, 20.0, 0.0], [$year[10]['earned'], $year[10]['commission'], $year[9]['earned']]);
    }

    private function find(string $typed): array
    {
        return array_map(fn ($row) => preg_replace('/[\x{2068}\x{2069}]/u', '', $row['text']), $this->getJson('/vendor-panel/find?q=' . urlencode($typed))->assertOk()->json('rows'));
    }

    public function test_search_finds_this_stores_orders_and_products(): void
    {
        $this->order(11);
        $this->order(12, ['order_status' => 'delivered']);
        $this->order(13, ['store_id' => 2]);
        $this->order(14, ['user_id' => 900, 'is_guest' => 1, 'order_status' => 'delivered', 'delivery_address' => json_encode(['contact_person_name' => 'سارة', 'contact_person_number' => '+201234567890'], JSON_UNESCAPED_UNICODE)]);
        DB::table('catalog_products')->insert(['id' => 5, 'barcode' => '6221234567890']);
        DB::table('items')->where('id', 1)->update(['catalog_product_id' => 5, 'name' => 'Milk']);
        DB::table('items')->where('id', 2)->update(['name' => 'Milk two']);

        $this->assertSame(['#11 Mona Adel'], $this->find(''), 'running orders at once');
        $this->assertSame(['#12 Mona Adel', '#11 Mona Adel'], $this->find('mona'));
        $this->assertSame('#11 Mona Adel', $this->find('11')[0]);
        $this->assertSame([], $this->find('13'));
        $this->assertSame(['#12 Mona Adel', '#11 Mona Adel'], $this->find('0100 000 0007'));
        $this->assertSame(['#14 سارة'], $this->find('سارة'));
        $this->assertSame(['#14 سارة'], $this->find('01234567890'));
        $this->assertSame(['Milk'], $this->find('milk'));
        $this->assertSame(['Milk'], $this->find('6221234567890'));
        $this->assertSame([], $this->find('100%'));

        $links = array_column($this->getJson('/vendor-panel/find?q=mona')->json('rows'), 'url');
        $this->assertStringEndsWith('/order/details/12', $links[0]);
        $this->assertStringEndsWith('/order/board#11', $links[1]);

        $this->asEmployee(['item']);
        $this->assertSame([], $this->find('mona'));
        $this->assertSame(['Milk'], $this->find('milk'));
    }
}
