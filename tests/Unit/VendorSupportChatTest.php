<?php

namespace Tests\Unit;

use App\Models\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Messages of the dashboard (RD-7): the store and Waddy support. Chats with customers and riders are closed. */
class VendorSupportChatTest extends VendorApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([
            'conversations' => 'sender_id sender_type receiver_id receiver_type last_message_id last_message_time unread_message_count',
            'messages' => 'conversation_id sender_id message file is_seen', 'user_infos' => 'f_name l_name phone email image user_id vendor_id deliveryman_id admin_id',
            'orders' => 'store_id order_status order_type scheduled schedule_at checked', 'employee_roles' => 'name modules store_id status', 'currencies' => 'currency_code currency_symbol',
        ] as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    str_ends_with($column, '_id') || $column === 'is_seen' ? $t->integer($column)->nullable() : $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        foreach (['active', 'pos_system', 'reviews_section', 'paused_until', 'busy_until', 'busy_extra_minutes'] as $column) {
            Schema::hasColumn('stores', $column) || Schema::table('stores', fn ($t) => $t->string($column)->nullable());
        }
        foreach (['email', 'image', 'phone', 'l_name'] as $column) {
            Schema::hasColumn('user_infos', $column) || Schema::table('user_infos', fn ($t) => $t->string($column)->nullable());
        }
        DB::table('stores')->update(['active' => 1, 'store_business_model' => 'commission']);
        Model::clearBootedModels();
        $this->actingAs(Vendor::find(1), 'vendor');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    private function say(int $chat, int $from, string $words): int
    {
        $id = DB::table('messages')->insertGetId(['conversation_id' => $chat, 'sender_id' => $from, 'message' => $words, 'is_seen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('conversations')->where('id', $chat)->update(['last_message_id' => $id, 'last_message_time' => now()]);

        return $id;
    }

    public function test_the_first_message_starts_the_chat_the_store_app_uses_too(): void
    {
        $this->get('/vendor-panel/message/list')->assertOk()->assertSee(__('panel.chat_none'))->assertSee('ch-write');
        $this->assertSame(0, DB::table('conversations')->count());

        $this->postJson('/vendor-panel/message/store', ['reply' => '   '])->assertStatus(422);
        $first = $this->postJson('/vendor-panel/message/store', ['reply' => '<b>Hi</b>'])->assertOk();
        $this->assertStringContainsString('&lt;b&gt;Hi&lt;/b&gt;', $first->json('html'));
        $me = DB::table('user_infos')->where('vendor_id', 1)->value('id');
        $this->assertEquals([$me, 0, 1], array_values((array) DB::table('conversations')->first(['sender_id', 'receiver_id', 'unread_message_count'])));

        $again = $this->postJson('/vendor-panel/message/store', ['reply' => 'Second', 'after' => $first->json('last')])->assertOk();
        $this->assertStringNotContainsString('Hi', $again->json('html'));
        $this->assertSame([1, 2, 1], [DB::table('conversations')->count(), DB::table('messages')->count(), DB::table('user_infos')->count()]);
    }

    public function test_support_is_read_and_the_stores_own_words_stay_unread_for_support(): void
    {
        DB::table('user_infos')->insert(['id' => 5, 'vendor_id' => 1, 'f_name' => 'S']);
        DB::table('conversations')->insert(['id' => 1, 'sender_id' => 5, 'receiver_id' => 0, 'unread_message_count' => 2]);
        $mine = $this->say(1, 5, 'Our question');
        $this->getJson("/vendor-panel/message/news?after=0")->assertOk();
        $this->assertEquals([2, 0], [DB::table('conversations')->value('unread_message_count'), DB::table('messages')->find($mine)->is_seen]);

        $theirs = $this->say(1, 0, 'Our answer');
        $news = $this->getJson("/vendor-panel/message/news?after=$mine")->assertOk()->assertJson(['last' => $theirs])->json('html');
        $this->assertStringContainsString('Our answer', $news);
        $this->assertStringNotContainsString('Our question', $news);
        $this->assertEquals([0, 1], [DB::table('conversations')->value('unread_message_count'), DB::table('messages')->find($theirs)->is_seen]);
    }

    public function test_old_chats_can_only_be_read_and_only_the_stores_own(): void
    {
        DB::table('user_infos')->insert([['id' => 5, 'vendor_id' => 1, 'user_id' => null, 'f_name' => 'S', 'phone' => null], ['id' => 6, 'vendor_id' => null, 'user_id' => 7, 'f_name' => 'Mona', 'phone' => '+2010'], ['id' => 8, 'vendor_id' => 2, 'user_id' => null, 'f_name' => 'T', 'phone' => null]]);
        DB::table('conversations')->insert([['id' => 1, 'sender_id' => 6, 'receiver_id' => 5], ['id' => 2, 'sender_id' => 6, 'receiver_id' => 8], ['id' => 3, 'sender_id' => 8, 'receiver_id' => 0]]);
        $this->say(1, 6, 'Is it fresh?');
        $this->say(2, 6, 'Not yours');
        $this->say(3, 8, 'Not yours either');

        $this->get('/vendor-panel/message/list')->assertOk()->assertSee('Mona')->assertDontSee('Not yours');
        $this->get('/vendor-panel/message/list?conversation=1')->assertOk()->assertSee('Is it fresh?')->assertSee('tel:+2010', false)->assertDontSee('ch-write');
        foreach ([2, 3, 99] as $id) {
            $this->get("/vendor-panel/message/list?conversation=$id")->assertNotFound();
        }
        $this->postJson('/vendor-panel/message/store', ['reply' => 'Hello', 'conversation' => 1, 'user_id' => 7])->assertOk();
        $this->assertSame(1, DB::table('messages')->where('conversation_id', 1)->count());
    }

    public function test_only_a_few_real_photos_are_taken(): void
    {
        $photo = fn ($name = 'a.png') => UploadedFile::fake()->image($name);
        $send = fn (array $images) => $this->post('/vendor-panel/message/store', ['images' => $images], ['Accept' => 'application/json']);
        $send([$photo(), $photo(), $photo(), $photo()])->assertStatus(422);
        $send([UploadedFile::fake()->create('a.php', 5, 'text/x-php')])->assertStatus(422);
        $this->assertSame(0, DB::table('messages')->count());
        $send([$photo(), $photo()])->assertOk();
        $this->assertCount(2, json_decode(DB::table('messages')->value('file'), true));
    }

    public function test_a_long_chat_comes_in_parts(): void
    {
        DB::table('user_infos')->insert(['id' => 5, 'vendor_id' => 1, 'f_name' => 'S']);
        DB::table('conversations')->insert(['id' => 1, 'sender_id' => 5, 'receiver_id' => 0]);
        for ($n = 1; $n <= 60; $n++) {
            $this->say(1, 5, "Words $n.");
        }
        $this->get('/vendor-panel/message/list')->assertOk()->assertSee('Words 60.')->assertSee('Words 11.')->assertDontSee('Words 10.')->assertSee('before=11', false);
        $this->get('/vendor-panel/message/list?before=11')->assertOk()->assertSee('Words 10.')->assertSee('Words 1.')->assertDontSee('Words 11.')->assertDontSee('ch-write');
    }
}
