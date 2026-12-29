<?php

namespace Tests\Unit;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Customer reviews of all stores in the admin (AD-5). Item 1 is store 1's in zone 1, item 2 is store 2's in zone 2. */
class AdminReviewsTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'reviews' => 'attachment', 'users' => 'f_name l_name image phone', 'orders' => 'store_id order_status', 'refunds' => 'order_status refund_status', 'offline_payments' => 'order_id status', 'store_documents' => 'store_id type status', 'currencies' => 'currency_code currency_symbol', 'module_zone' => 'module_id zone_id',
        'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at', 'messages' => 'conversation_id message sender_id',
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        Schema::hasColumn('modules', 'variant') || Schema::table('modules', fn ($t) => $t->string('variant')->nullable());
        DB::table('stores')->where('id', 2)->update(['zone_id' => 2]);
        DB::table('users')->delete();
        DB::table('users')->insert(['id' => 7, 'f_name' => 'Mona', 'l_name' => 'Ali', 'phone' => '01012345678']);
        DB::table('reviews')->delete();
        foreach ([1 => [1, 5, 'Lovely <b>bread</b>', 'Thanks', 1], 2 => [1, 2, 'It was cold', '', 1], 3 => [1, 3, null, null, 0], 4 => [2, 1, 'Never came', '  ', 1]] as $id => [$item, $stars, $words, $reply, $shown]) {
            DB::table('reviews')->insert(['id' => $id, 'item_id' => $item, 'user_id' => $id === 3 ? 99 : 7, 'order_id' => 500 + $id, 'rating' => $stars, 'comment' => $words, 'reply' => $reply, 'status' => $shown, 'review_id' => "$id", 'created_at' => "2026-12-0$id 10:00:00"]);
        }
        DB::table('reviews')->where('id', 2)->update(['attachment' => '["review\/cold.png"]']);
        Storage::fake('public')->put('review/cold.png', 'a photo');
        foreach ([1 => [null, null], 2 => [['item'], null], 3 => [['store'], null], 4 => [['customer_management'], 1]] as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'l_name' => 'X', 'email' => "a$id@x.test", 'phone' => "0100000000$id", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        Http::fake(['*' => Http::response('')]);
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

    private function shown(string $query = ''): array
    {
        return $this->get("/admin/reviews$query")->assertOk()->viewData('reviews')->pluck('id')->all();
    }

    public function test_the_list_its_filters_and_its_numbers(): void
    {
        $page = $this->get('/admin/reviews')->assertOk()->assertSee('Mona Ali')->assertSee('Lovely &lt;b&gt;bread', false)->assertSee('review/cold.png');
        $this->assertSame(['all' => 4, 'low' => 3, 'waiting' => 3, 'hidden' => 1], $page->viewData('count'));
        $this->assertSame([5 => 1, 4 => 0, 3 => 1, 2 => 1, 1 => 1], $page->viewData('stars'));
        $this->assertSame(2.75, $page->viewData('average'));
        foreach (['' => [4, 3, 2, 1], '?show=low' => [4, 3, 2], '?show=waiting' => [4, 3, 2], '?show=hidden' => [3], '?star=5' => [1], '?store=2' => [4], '?q=I2' => [4], '?q=mona' => [4, 2, 1], '?q=0123456' => [], '?q=01012345678' => [4, 2, 1], '?q=%23502' => [2], '?q=cold' => [2],
            '?star=9' => [4, 3, 2, 1], '?q[]=x&store[]=1&show[]=low' => [4, 3, 2, 1]] as $query => $ids) {
            $this->assertSame($ids, $this->shown($query), $query);
        }
        $this->withSession(['local' => 'ar'])->get('/admin/reviews')->assertOk()->assertSee('lang="ar"', false)->assertDontSee('admin.rev_');
        $this->assertNotSame('', $this->get('/admin/reviews/file?show=low')->assertOk()->streamedContent());
    }

    public function test_hiding_and_answering(): void
    {
        $this->postJson('/admin/reviews/2/turn', ['status' => 0])->assertOk();
        $this->assertEquals(0, DB::table('reviews')->find(2)->status);
        $this->postJson('/admin/reviews/2/turn', ['status' => 1])->assertOk();
        $this->postJson('/admin/reviews/2/answer', ['reply' => ' Sorry about that '])->assertOk();
        $row = DB::table('reviews')->find(2);
        $this->assertEquals(['Sorry about that', 1, 1], [$row->reply, $row->store_id, $row->status]);
        $this->assertNotNull($row->replied_at);
        $this->assertSame([4, 3], $this->shown('?show=waiting'));
        $this->postJson('/admin/reviews/2/answer', ['reply' => ''])->assertOk();
        $this->assertNull(DB::table('reviews')->find(2)->replied_at);
        $this->postJson('/admin/reviews/2/answer', ['reply' => str_repeat('x', 2001)])->assertStatus(422);
        $this->postJson('/admin/reviews/88/turn', ['status' => 0])->assertNotFound();
    }

    public function test_who_may_and_where(): void
    {
        $this->as(2)->assertSame([4, 3, 2, 1], $this->shown());
        $this->assertNotSame(200, $this->as(3)->get('/admin/reviews')->status());
        $this->postJson('/admin/reviews/1/turn', ['status' => 0]);
        $this->assertEquals(1, DB::table('reviews')->find(1)->status);
        $this->as(4)->assertSame([3, 2, 1], $this->shown());
        $this->postJson('/admin/reviews/4/turn', ['status' => 0])->assertNotFound();
        $this->as(1)->get('/admin/item/reviews')->assertRedirectContains('/admin/reviews');
        $this->get('/admin/panel/reviews')->assertRedirectContains('/admin/reviews');
    }
}
