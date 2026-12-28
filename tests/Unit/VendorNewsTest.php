<?php

namespace Tests\Unit;

use App\Events\StoreNewsCame;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\OrderComplaintService;
use App\Services\StoreNews;
use App\Services\StorePushService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

/** What an open dashboard hears besides new orders: whose it is, who may see it, its words and where it leads. */
class VendorNewsTest extends VendorApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_12_31_000003_create_store_news_table.php'))->up();
        foreach ([
            'orders' => 'store_id user_id order_status order_type scheduled schedule_at payment_method payment_status checked confirmed canceled_by', 'store_devices' => 'store_id fcm_token language',
            'employee_roles' => 'name modules store_id status', 'currencies' => 'currency_code currency_symbol', 'conversations' => 'sender_id receiver_id unread_message_count last_message_id',
        ] as $table => $columns) {
            Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        foreach (['stores' => ['active', 'push_prefs', 'pos_system', 'reviews_section', 'paused_until', 'busy_until', 'busy_extra_minutes'], 'vendor_employees' => ['f_name', 'l_name', 'email', 'employee_role_id', 'is_logged_in', 'firebase_token']] as $table => $columns) {
            foreach ($columns as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->text($column)->nullable());
            }
        }
        DB::table('stores')->update(['active' => 1, 'store_business_model' => 'commission', 'reviews_section' => 1]);
        config(['order_confirmation_model' => 'store']);
        \Illuminate\Support\Facades\Http::fake();
        Model::clearBootedModels();
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function store(int $id = 1): Store
    {
        return Store::withoutGlobalScopes()->find($id);
    }

    private function order(string $status, array $with = []): Order
    {
        return (new Order())->forceFill($with + ['id' => 55, 'store_id' => 1, 'order_status' => $status, 'order_type' => 'delivery', 'payment_method' => 'cash_on_delivery'])->setRelation('store', $this->store());
    }

    /** @return array{at: int, news: array, waiting: array} */
    private function ask(string $after = '0'): array
    {
        return $this->getJson("/vendor-panel/get-store-data?news=$after")->assertOk()->json();
    }

    private function worksWith(string ...$modules): void
    {
        DB::table('employee_roles')->insert(['id' => 1, 'name' => 'Staff', 'modules' => json_encode($modules), 'store_id' => 1, 'status' => 1]);
        DB::table('vendor_employees')->insert(['id' => 9, 'vendor_id' => 1, 'store_id' => 1, 'employee_role_id' => 1, 'status' => 1, 'is_logged_in' => 1, 'f_name' => 'E']);
        auth('vendor')->logout();
        $this->actingAs(VendorEmployee::withoutGlobalScopes()->find(9), 'vendor_employee');
    }

    public function test_a_cancel_reaches_the_open_dashboard_of_its_store_even_without_a_phone(): void
    {
        StorePushService::orderStatusChanged($this->order('canceled', ['canceled_by' => 'customer']), 'processing');

        [$news] = $this->ask()['news'];
        $this->assertSame(['cancel', 'Order #55 cancelled', route('vendor.order.details', 55)], [$news['kind'], $news['title'], $news['url']]);
        $this->assertStringContainsString('customer cancelled', $news['text']);
        $this->assertSame([], $this->ask((string) $news['id'])['news']);

        $this->actingAs(Vendor::find(2), 'vendor');
        $this->assertSame([], $this->ask()['news']);
    }

    public function test_the_stores_own_cancel_and_kinds_it_turned_off_are_not_news(): void
    {
        StorePushService::orderStatusChanged($this->order('canceled', ['canceled_by' => 'store']), 'processing');
        DB::table('stores')->where('id', 1)->update(['push_prefs' => json_encode(['cancel' => false])]);
        StorePushService::orderStatusChanged($this->order('canceled', ['canceled_by' => 'customer']), 'processing');
        $this->assertSame([], $this->ask()['news']);
    }

    public function test_it_is_in_the_language_of_the_person_who_reads_it(): void
    {
        StoreNews::say($this->store(), 'payout', 'payout', ['amount' => '500']);
        StoreNews::say($this->store(), 'message', 'message', ['text' => str_repeat("Hello\n", 60)]);
        [$payout, $message] = $this->ask()['news'];
        $this->assertSame('Payout approved', $payout['title']);
        $this->assertLessThanOrEqual(180, mb_strlen($message['text']));

        [$payout] = $this->withSession(['vendor_local' => 'ar', 'local' => 'ar'])->ask()['news'];
        $this->assertSame(__('panel.news_payout', [], 'ar'), $payout['title']);
        $this->assertStringContainsString('500', $payout['text']);
    }

    public function test_staff_see_only_what_belongs_to_their_pages(): void
    {
        foreach (['cancel', 'message', 'payout', 'review', 'document', 'approved', 'rider'] as $kind) {
            StoreNews::add($this->store(), $kind, ['en' => ['title' => $kind, 'text' => ''], 'ar' => ['title' => $kind, 'text' => '']], 5);
        }
        DB::table('orders')->insert(['id' => 70, 'store_id' => 1, 'order_status' => 'pending', 'order_type' => 'delivery', 'scheduled' => 0, 'schedule_at' => now(), 'payment_method' => 'cash_on_delivery', 'created_at' => now()]);
        $all = $this->ask();
        $this->assertCount(7, $all['news']);
        $this->assertSame([70], $all['waiting']);

        $this->worksWith('chat');
        $chat = $this->ask();
        $this->assertSame(['message'], array_column($chat['news'], 'kind'));
        $this->assertSame([], $chat['waiting']);
        $this->assertSame($all['at'], $chat['at']);
    }

    public function test_a_new_browser_starts_with_what_comes_next_and_old_news_is_left_out(): void
    {
        StoreNews::say($this->store(), 'refused', 'refused', ['name' => 'Milk']);
        $first = $this->ask('');
        $this->assertSame([], $first['news']);
        $this->assertSame([], $this->ask((string) $first['at'])['news']);

        $this->assertCount(1, $this->ask()['news']);
        DB::table('store_news')->update(['created_at' => now()->subHours(3)]);
        $this->assertSame([], $this->ask()['news']);

        StoreNews::forgetOld();
        $this->assertSame(1, DB::table('store_news')->count());
        DB::table('store_news')->update(['created_at' => now()->subDays(3)]);
        StoreNews::forgetOld();
        $this->assertSame(0, DB::table('store_news')->count());
    }

    public function test_a_complaint_and_a_rider_lead_to_the_order(): void
    {
        $refund = (new Refund())->forceFill(['refund_status' => 'pending', 'refund_amount' => 20]);
        OrderComplaintService::tellStore($this->order('delivered'), $refund);
        StorePushService::sendLocalized($this->store(), fn ($lang) => ['title' => 'Rider', 'description' => '', 'order_id' => 55, 'image' => '', 'type' => 'order_status'], 'rider');
        [$complaint, $rider] = $this->ask()['news'];
        $this->assertSame(['order', route('vendor.order.details', 55)], [$complaint['kind'], $complaint['url']]);
        $this->assertSame(['rider', route('vendor.order.board') . '#55'], [$rider['kind'], $rider['url']]);
    }

    public function test_the_live_signal_says_nothing_and_only_when_it_is_on(): void
    {
        Event::fake([StoreNewsCame::class]);
        StoreNews::say($this->store(), 'refused', 'refused', ['name' => 'Milk']);
        Event::assertNotDispatched(StoreNewsCame::class);

        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k']);
        StoreNews::say($this->store(), 'refused', 'refused', ['name' => 'Milk']);
        Event::assertDispatched(StoreNewsCame::class, fn ($event) => $event->broadcastOn()->name === 'private-store.1' && $event->broadcastWith() === []);
    }

    public function test_orders_are_still_heard_while_the_news_table_is_missing(): void
    {
        Schema::drop('store_news');
        StoreNews::say($this->store(), 'refused', 'refused', ['name' => 'Milk']);
        $this->assertSame(['waiting' => [], 'at' => 0, 'news' => []], array_intersect_key($this->ask(), array_flip(['waiting', 'at', 'news'])));
        $this->assertArrayNotHasKey('news', $this->getJson('/vendor-panel/get-store-data')->assertOk()->json());
    }

    public function test_every_sound_has_its_file_and_words(): void
    {
        foreach (['bell', 'chime', 'horn', 'ticket', 'classic'] as $tone) {
            $this->assertFileExists(public_path("assets/vendor/sounds/$tone.mp3"));
            $this->assertNotSame("panel.tone_$tone", __("panel.tone_$tone", [], 'ar'));
        }
    }
}
