<?php

namespace Tests\Unit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Home and Support in the admin (AD-3): what needs Waddy, for whom, and one inbox for everybody who writes. */
class AdminHomeTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'vet_clinics' => 'name name_ar phone address status is_active', 'customer_searches' => 'who words zones module_id store_id', 'store_skipped_tips' => 'store_id tip', 'place_reviews' => 'place_id user_id is_flagged', 'place_vote_reports' => 'vote_id', 'place_submissions' => 'user_id status',
        'campaigns' => 'title status end_date', 'campaign_store' => 'campaign_id store_id campaign_status', 'advertisements' => 'store_id status start_date end_date',
        'orders' => 'store_id user_id is_guest order_status order_type payment_method payment_status order_amount module_id zone_id schedule_at scheduled delivery_man_id delivery_address delivery_charge dm_tips processing_time estimated_delivery_at confirmed accepted processing handover picked_up delivered canceled refund_requested refunded parcel_category_id checked',
        'order_details' => 'order_id item_id quantity price', 'order_payments' => 'order_id amount payment_status payment_method',
        'users' => 'f_name l_name phone email image cm_firebase_token', 'refunds' => 'order_id refund_status refund_amount', 'card_refunds' => 'order_id amount status', 'offline_payments' => 'order_id status payment_info',
        'currencies' => 'currency_code currency_symbol', 'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status',
        'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id last_message_time resolved_at priority assignee_admin_id',
        'messages' => 'conversation_id sender_id message file is_seen order_id reply_to_message_id', 'user_infos' => 'user_id vendor_id deliveryman_id admin_id f_name l_name phone email image',
        'contacts' => 'name email subject message seen', 'store_documents' => 'store_id type status expires_at file details number issued_by holder_name note reviewed_by reviewed_at file_disk',
        'temp_products' => 'name store_id module_id is_rejected', 'disbursement_details' => 'disbursement_id store_id delivery_man_id disbursement_amount status payment_method admin_id', 'withdraw_requests' => 'type admin_id vendor_id delivery_man_id amount approved transaction_note withdrawal_method_id withdrawal_method_fields', 'withdrawal_methods' => 'method_name', 'delivery_man_wallets' => 'delivery_man_id total_earning total_withdrawn pending_withdraw collected_cash', 'store_wallets' => 'vendor_id total_earning total_withdrawn pending_withdraw collected_cash',
        'user_notifications' => 'data user_id delivery_man_id status', 'store_devices' => 'store_id vendor_id fcm_token platform language', 'delivery_histories' => 'order_id delivery_man_id latitude longitude time', 'store_news' => 'store_id kind about_id words',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            if (!Schema::hasTable($table)) {
                Schema::create($table, function ($t) use ($columns) {
                    $t->id();
                    foreach (explode(' ', $columns) as $column) {
                        $t->string($column)->nullable();
                    }
                    $t->timestamps();
                });
            }
        }
        foreach (['stores' => ['active', 'paused_until', 'busy_extra_minutes', 'busy_until', 'latitude', 'longitude', 'tin', 'tin_expire_date', 'push_prefs'], 'delivery_men' => ['application_status', 'active', 'current_orders', 'fcm_token'], 'zones' => ['display_name', 'coordinates'], 'modules' => ['variant'], 'vendors' => ['status', 'bank_name', 'holder_name', 'account_no'], 'user_infos' => ['admin_id', 'email', 'image']] as $table => $columns) {
            foreach ($columns as $column) {
                if (!Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn ($t) => $t->string($column)->nullable());
                }
            }
        }
        DB::table('temp_products')->delete();
        DB::table('vendors')->update(['status' => 1]);
        DB::table('stores')->update(['active' => 1, 'store_business_model' => 'commission', 'self_delivery_system' => 0, 'sub_self_delivery' => 0]);
        DB::table('delivery_men')->update(['store_id' => null, 'zone_id' => 1, 'active' => 1, 'status' => 1, 'application_status' => 'approved', 'current_orders' => 0]);
        DB::table('admin_roles')->insert([['id' => 1, 'name' => 'Main', 'modules' => null, 'status' => 1], ['id' => 2, 'name' => 'Orders', 'modules' => '["order"]', 'status' => 1], ['id' => 3, 'name' => 'Banners', 'modules' => '["banner"]', 'status' => 1], ['id' => 4, 'name' => 'Support', 'modules' => '["customer_management"]', 'status' => 1]]);
        foreach ([1, 2, 3, 4] as $id) {
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'l_name' => 'X', 'email' => "a$id@x.test", 'phone' => "0100000000$id", 'password' => 'x', 'role_id' => $id, 'is_logged_in' => 1]);
        }
        DB::table('users')->insert([['id' => 7, 'f_name' => 'Mona', 'l_name' => 'Adel', 'phone' => '+201000000007'], ['id' => 8, 'f_name' => 'Karim', 'l_name' => 'Hany', 'phone' => '+201000000008']]);
        config(['order_confirmation_model' => 'store']);
        Http::fake();
        Storage::fake('public');
        DB::connection()->getPdo()->sqliteCreateFunction('ST_AsText', fn ($shape) => $shape);
        Model::clearBootedModels();
        $this->as(1);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        Model::clearBootedModels();
        parent::tearDown();
    }

    private function as(int $id): self
    {
        auth('admin')->forgetUser();
        $this->actingAs(\App\Models\Admin::withoutGlobalScopes()->find($id), 'admin')->withHeaders(['Sec-Fetch-Site' => 'same-origin']);

        return $this;
    }

    private function order(int $id, array $with = []): int
    {
        DB::table('orders')->insert($with + ['id' => $id, 'store_id' => 1, 'user_id' => 7, 'is_guest' => 0, 'order_status' => 'pending', 'order_type' => 'delivery', 'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_amount' => 100,
            'delivery_charge' => 10, 'dm_tips' => 0, 'module_id' => 1, 'zone_id' => 1, 'scheduled' => 0, 'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** A chat whose last message is that person's. */
    private function chat(string $column, int $id, string $words = 'Hello', array $with = [], int $minutes = 5): int
    {
        $who = DB::table('user_infos')->where($column, $id)->value('id') ?? DB::table('user_infos')->insertGetId([$column => $id, 'f_name' => $id === 7 ? 'Mona' : 'Name', 'l_name' => $id === 7 ? 'Adel' : "$column$id", 'phone' => $id === 7 ? '+201000000007' : "+2011$id", 'created_at' => now()]);
        $at = now()->subMinutes($minutes);
        $chat = DB::table('conversations')->insertGetId($with + ['sender_id' => $who, 'sender_type' => ['user_id' => 'customer', 'vendor_id' => 'vendor', 'deliveryman_id' => 'delivery_man'][$column], 'receiver_id' => 0, 'receiver_type' => 'admin', 'unread_message_count' => 1, 'last_message_time' => $at, 'created_at' => $at]);
        $message = DB::table('messages')->insertGetId(['conversation_id' => $chat, 'sender_id' => $who, 'message' => $words, 'is_seen' => 0, 'created_at' => $at]);
        DB::table('conversations')->where('id', $chat)->update(['last_message_id' => $message]);

        return $chat;
    }

    /** @return array<string> the keys of the lines on Home */
    private function lines(): array
    {
        $html = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/admin/panel')->assertOk()->assertDontSee('<html', false)->getContent();
        $this->flushHeaders()->withHeaders(['Sec-Fetch-Site' => 'same-origin']);
        preg_match_all('/<li data-key="([^"]+)">(.*?)<\/li>/s', $html, $found, PREG_SET_ORDER);
        foreach ($found as [, $key, $line]) {
            $this->assertMatchesRegularExpression('/class="wh-do"/', $line, "$key has nothing to press");
        }

        return array_column($found, 1);
    }

    // ---------------------------------------------------------------------- Home

    public function test_nothing_to_do_is_said(): void
    {
        $this->get('/admin/panel')->assertOk()->assertSee(__('panel.needs_none'))->assertSee('<html', false);
        $this->assertSame([], $this->lines());
    }

    public function test_every_order_that_needs_help_is_in_one_line(): void
    {
        $this->order(1, ['created_at' => now()->subMinutes(20)]);
        $this->order(2, ['created_at' => now()->subMinutes(9)]);
        $this->order(3, ['store_id' => 2, 'created_at' => now()->subMinutes(8)]);
        $this->order(4, ['store_id' => 2, 'order_status' => 'handover', 'handover' => now()->subMinutes(11)]);
        $this->order(5, ['store_id' => 2, 'order_status' => 'processing', 'processing' => now()->subMinutes(30), 'processing_time' => 20, 'delivery_man_id' => 1]);
        $this->order(6, ['store_id' => 2, 'order_status' => 'picked_up', 'picked_up' => now()->subMinutes(90), 'delivery_man_id' => 1]);
        $this->order(7, ['store_id' => 2, 'created_at' => now()->subHours(9), 'schedule_at' => now()->subHours(9)]);
        $this->order(8, ['store_id' => 2]); // just came
        $this->assertSame(['store-1', 'new-3', 'alone-4', 'late', 'zone-1', 'open'], $this->lines());
        $this->get('/admin/panel')->assertSee('data-riders', false)->assertSee('admin/orders#help', false);
    }

    public function test_a_full_zone_asks_riders_who_are_off_once(): void
    {
        Queue::fake();
        foreach (range(1, 4) as $id) {
            $this->order($id, ['order_status' => 'processing', 'processing' => now(), 'processing_time' => 20]);
        }
        DB::table('delivery_men')->update(['active' => 1]);
        DB::table('delivery_men')->where('id', 2)->update(['active' => 0, 'fcm_token' => 'phone']);
        $this->assertContains('zone-1', $this->lines());
        $this->postJson('/admin/home/riders/1')->assertOk()->assertJson(['message' => __('admin.done_riders', ['count' => 1])]);
        $this->assertSame([2], DB::table('user_notifications')->pluck('delivery_man_id')->map(fn ($id) => (int) $id)->all());
        $this->postJson('/admin/home/riders/1')->assertStatus(422);
        $this->assertSame(1, DB::table('user_notifications')->count());
        $this->assertContains('zone-1', $this->lines()); // still full, with another button
    }

    public function test_money_that_waits(): void
    {
        $this->order(1, ['order_status' => 'refund_requested', 'refund_requested' => now()->subHour()]);
        $this->order(2, ['order_status' => 'delivered']);
        DB::table('card_refunds')->insert(['id' => 5, 'order_id' => 2, 'amount' => 40, 'status' => 'failed']);
        $this->order(3, ['payment_method' => 'offline_payment']);
        DB::table('offline_payments')->insert(['order_id' => 3, 'status' => 'pending', 'payment_info' => '{}']);
        DB::table('withdraw_requests')->insert(['vendor_id' => 1, 'amount' => 700, 'approved' => 0]);
        $this->assertSame(['refund-1', 'card-5', 'transfer', 'payouts'], $this->lines());
        $this->get('/admin/panel')->assertSee(route('admin.orders.card', 5), false)->assertSee('700');
    }

    public function test_people_and_papers_that_wait(): void
    {
        $this->chat('user_id', 7);
        DB::table('contacts')->insert([['name' => 'Nour', 'seen' => 0], ['name' => 'Old', 'seen' => 1]]);
        DB::table('vendors')->where('id', 2)->update(['status' => null]);
        DB::table('delivery_men')->where('id', 2)->update(['application_status' => 'pending']);
        DB::table('store_documents')->insert(['store_id' => 1, 'type' => 'tax_card', 'status' => 'pending']);
        DB::table('temp_products')->insert(['name' => 'New soup', 'store_id' => 1, 'item_id' => 1, 'is_rejected' => 0]);
        $this->assertSame(['chat', 'contact', 'stores', 'riders', 'papers', 'approvals'], $this->lines());
    }

    public function test_a_store_is_asked_once_for_the_paper_that_ends(): void
    {
        $paper = fn ($store, $type, $status, $days) => DB::table('store_documents')->insert(['store_id' => $store, 'type' => $type, 'status' => $status, 'expires_at' => $days === null ? null : now()->addDays($days)->toDateString()]);
        $paper(1, 'tax_card', 'verified', 10);
        $paper(2, 'health_licence', 'verified', 10);
        $paper(2, 'health_licence', 'verified', 400); // the new one is there
        $this->assertSame(['ending'], $this->lines());
        $this->postJson('/admin/home/papers')->assertOk()->assertJson(['message' => __('admin.done_papers', ['count' => 1])]);
        $this->assertSame([1], DB::table('store_news')->pluck('store_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([], $this->lines());
        $this->postJson('/admin/home/papers')->assertJson(['message' => __('admin.done_papers', ['count' => 0])]);
    }

    public function test_an_old_tax_card_counts_until_a_newer_one_is_sent(): void
    {
        DB::table('stores')->where('id', 1)->update(['tin' => '123', 'tin_expire_date' => now()->subDay()->toDateString()]);
        $this->assertSame(['ending'], $this->lines());
        DB::table('store_documents')->insert(['store_id' => 1, 'type' => 'tax_card', 'status' => 'pending']);
        $this->assertSame(['papers'], $this->lines());
    }

    public function test_everybody_sees_their_own_part_only(): void
    {
        $this->order(1, ['created_at' => now()->subMinutes(20), 'order_amount' => 4321]);
        $this->chat('user_id', 7);
        DB::table('withdraw_requests')->insert(['vendor_id' => 1, 'amount' => 700, 'approved' => 0]);

        $this->as(2)->get('/admin/panel')->assertOk()->assertDontSee('4,321')->assertDontSee(__('panel.sales_today'))->assertSee(__('admin.today_arrive'));
        $this->assertSame(['new-1'], $this->lines());
        $this->postJson('/admin/home/papers')->assertForbidden();
        $this->as(4);
        $this->assertSame(['chat'], $this->lines());
        $this->postJson('/admin/home/riders/1')->assertForbidden();
        $this->as(3)->get('/admin/panel')->assertOk()->assertDontSee('4,321')->assertDontSee(__('admin.zones_now'))->assertDontSee(__('admin.today_arrive'));
        $this->assertSame([], $this->lines());
        $this->as(1)->get('/admin/panel')->assertSee('4,321');
    }

    public function test_an_admin_of_one_zone_does_not_see_another(): void
    {
        $this->order(1, ['zone_id' => 2, 'created_at' => now()->subMinutes(20)]);
        DB::table('stores')->where('id', 1)->update(['zone_id' => 2]);
        DB::table('admins')->where('id', 2)->update(['zone_id' => 1]);
        $this->as(2);
        $this->assertSame([], $this->lines());
        $this->postJson('/admin/home/riders/2')->assertNotFound();
    }

    public function test_today_is_compared_with_yesterday_until_this_hour(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-10 15:00', 'Africa/Cairo')->utc());
        $at = fn (string $time) => \Illuminate\Support\Carbon::parse($time, 'Africa/Cairo')->timezone(date_default_timezone_get())->toDateTimeString();
        $done = ['order_status' => 'delivered', 'payment_status' => 'paid'];
        $this->order(1, $done + ['created_at' => $at('2026-11-10 12:00'), 'delivered' => $at('2026-11-10 12:30'), 'order_amount' => 150]);
        $this->order(2, ['order_status' => 'canceled', 'created_at' => $at('2026-11-10 13:00'), 'order_amount' => 900]);
        $this->order(3, $done + ['created_at' => $at('2026-11-09 12:00'), 'delivered' => $at('2026-11-09 12:40'), 'order_amount' => 100]);
        $this->order(4, $done + ['created_at' => $at('2026-11-09 19:00'), 'order_amount' => 800]); // later than this hour
        $this->order(5, ['payment_method' => 'digital_payment', 'created_at' => $at('2026-11-10 14:00'), 'order_amount' => 700]); // never paid
        $today = app(\App\Services\AdminPanel\HomeDesk::class)->today();
        $this->assertSame(['sales' => 150.0, 'orders' => 1, 'canceled' => 1, 'minutes' => 30], $today['now']);
        $this->assertSame(['sales' => 100.0, 'orders' => 1, 'canceled' => 0, 'minutes' => 40], $today['before']);
        $this->get('/admin/panel')->assertSee(__('admin.sales_more', ['pct' => 50]));
    }

    // ------------------------------------------------------------------- Support

    private function names(string $query = ''): array
    {
        preg_match_all('/data-key="chat-(\d+)"/', $this->get("/admin/message/list$query")->assertOk()->getContent(), $found);

        return array_map('intval', $found[1]);
    }

    public function test_one_inbox_for_customers_stores_and_riders(): void
    {
        $customer = $this->chat('user_id', 7, 'Where is my order', [], 5);
        $store = $this->chat('vendor_id', 1, 'Printer', [], 30);
        $rider = $this->chat('deliveryman_id', 1, 'Nobody answers', [], 10);
        $old = $this->chat('user_id', 8, 'Long ago', [], 60 * 24 * 9);
        $this->assertSame([$store, $rider, $customer, $old], $this->names()); // who waits longest first, what is old last
        DB::table('conversations')->where('id', $customer)->update(['priority' => 'high']);
        $this->assertSame([$customer, $store, $rider, $old], $this->names());
        $this->assertSame([$store], $this->names('?who=store'));
        $this->assertSame([$rider], $this->names('?who=rider'));
        $this->assertSame(4, $this->getJson('/admin/frame/counts')->json('support'));
    }

    public function test_an_answer_ends_the_waiting_and_the_chat_is_theirs(): void
    {
        $chat = $this->chat('user_id', 7);
        $this->as(4)->get("/admin/message/list?chat=$chat")->assertOk()->assertSee('Hello')->assertSee('Mona');
        $this->assertSame([$chat], $this->names()); // reading is not answering
        $html = $this->postJson('/admin/message/send', ['chat' => $chat, 'reply' => 'On its way', 'after' => 1])->assertOk()->json('html');
        $this->assertStringContainsString('On its way', $html);
        $this->assertStringContainsString('Admin4', $html);
        $this->assertSame([], $this->names());
        $this->assertSame([$chat], $this->names('?show=mine'));
        $row = DB::table('conversations')->find($chat);
        $this->assertSame([1, 4], [(int) $row->unread_message_count, (int) $row->assignee_admin_id]);
        $this->as(1);
        $this->assertSame([], $this->names('?show=mine'));
    }

    public function test_done_opens_again_when_they_write(): void
    {
        $chat = $this->chat('user_id', 7);
        $undo = $this->postJson("/admin/message/set/$chat", ['done' => 1])->assertOk()->json('undo');
        $this->assertSame([], $this->names());
        $this->postJson($undo['url'], $undo['body'])->assertOk();
        $this->assertSame([$chat], $this->names());
        $this->postJson("/admin/message/set/$chat", ['done' => 1]);
        $message = DB::table('messages')->insertGetId(['conversation_id' => $chat, 'sender_id' => 1, 'message' => 'Still there?', 'created_at' => now()->addMinute()]);
        DB::table('conversations')->where('id', $chat)->update(['last_message_id' => $message, 'last_message_time' => now()->addMinute()]);
        $this->assertSame([$chat], $this->names());
    }

    public function test_only_people_with_support_can_be_given_a_chat(): void
    {
        $chat = $this->chat('user_id', 7);
        $this->postJson("/admin/message/set/$chat", ['assignee' => 4])->assertOk();
        $this->postJson("/admin/message/set/$chat", ['assignee' => 3])->assertStatus(422);
        $this->assertSame('4', (string) DB::table('conversations')->value('assignee_admin_id'));
        $this->postJson("/admin/message/set/$chat", ['assignee' => null])->assertOk();
        $this->assertNull(DB::table('conversations')->value('assignee_admin_id'));
        $this->postJson("/admin/message/set/$chat", ['important' => 1])->assertOk();
        $this->assertSame('high', DB::table('conversations')->value('priority'));
    }

    public function test_old_ones_are_closed_together(): void
    {
        $new = $this->chat('user_id', 7);
        $this->chat('user_id', 8, 'Long ago', [], 60 * 24 * 9);
        $this->chat('vendor_id', 1, 'Long ago too', [], 60 * 24 * 20);
        $this->postJson('/admin/message/close-old')->assertOk()->assertJson(['message' => __('admin.chat_old_done', ['count' => 2])]);
        $this->assertSame([$new], $this->names());
    }

    public function test_waddy_can_write_first(): void
    {
        foreach (['customer' => 7, 'store' => 1, 'rider' => 1] as $kind => $id) {
            $this->get("/admin/message/with/$kind/$id")->assertOk()->assertSee('name="kind"', false);
            $this->assertStringContainsString('chat=', $this->postJson('/admin/message/send', ['kind' => $kind, 'id' => $id, 'reply' => 'Hello'])->assertOk()->json('url'));
            $this->get("/admin/message/with/$kind/$id")->assertRedirect();
        }
        $this->assertSame(3, DB::table('conversations')->count());
        $this->assertSame([], $this->names());
        $this->get('/admin/message/with/customer/99')->assertNotFound();
        $this->get('/admin/message/with/admin/1')->assertNotFound();
    }

    public function test_photos_but_no_other_files(): void
    {
        $chat = $this->chat('user_id', 7);
        $send = fn (array $with) => $this->post('/admin/message/send', ['chat' => $chat] + $with, ['Accept' => 'application/json']);
        $send(['images' => [UploadedFile::fake()->create('a.php', 5, 'text/x-php')]])->assertStatus(422);
        $send(['images' => array_fill(0, 4, UploadedFile::fake()->image('a.png'))])->assertStatus(422);
        $send([])->assertStatus(422);
        $send(['images' => [UploadedFile::fake()->image('a.png')]])->assertOk();
        $this->assertNotNull(DB::table('messages')->orderByDesc('id')->value('file'));
    }

    public function test_found_by_name_phone_store_and_order(): void
    {
        $mona = $this->chat('user_id', 7);
        $store = $this->chat('vendor_id', 1);
        $this->order(5551, ['user_id' => 7]);
        $name = DB::table('stores')->where('id', 1)->value('name');
        foreach (['mona' => $mona, '01000000007' => $mona, '#5551' => $mona, $name => $store] as $typed => $found) {
            $this->assertSame([$found], $this->names('?show=all&q=' . urlencode($typed)), "typed $typed");
        }
        $this->assertSame([], $this->names('?show=all&q=nobody'));
    }

    public function test_chats_between_others_and_people_without_the_right_stay_out(): void
    {
        $between = $this->chat('user_id', 7, 'To the rider', ['receiver_id' => 44, 'receiver_type' => 'delivery_man']);
        $this->assertSame([], $this->names('?show=all'));
        $this->get("/admin/message/list?chat=$between")->assertNotFound();
        $this->postJson('/admin/message/send', ['chat' => $between, 'reply' => 'x'])->assertNotFound();
        $mine = $this->chat('user_id', 8);
        $this->as(3)->getJson('/admin/message/list')->assertForbidden();
        $this->postJson('/admin/message/send', ['chat' => $mine, 'reply' => 'x'])->assertForbidden();
        $this->assertSame(0, $this->getJson('/admin/frame/counts')->json('support'));
    }

    public function test_old_addresses_lead_here(): void
    {
        $chat = $this->chat('user_id', 7);
        $this->get('/admin/panel/tickets')->assertRedirect(route('admin.message.list'));
        $this->get("/admin/message/view/$chat/1")->assertRedirect(route('admin.message.list', ['chat' => $chat, 'show' => 'all']));
        $this->get("/admin/message/list?conversation=$chat&user=1")->assertOk()->assertSee('Hello');
    }

    public function test_words_people_write_are_shown_as_words(): void
    {
        $chat = $this->chat('user_id', 7, '<script>alert(1)</script>');
        $this->get("/admin/message/list?chat=$chat")->assertDontSee('<script>alert(1)', false);
        $this->get('/admin/panel')->assertDontSee('<script>alert(1)', false);
    }
}
