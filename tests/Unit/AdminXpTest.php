<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\User;
use App\Models\XpChallenge;
use App\Models\XpSetting;
use App\Services\ChallengeService;
use App\Services\ScratchCardService;
use App\Services\XpService;
use App\Support\AppClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** XP, levels, challenges and scratch cards (AD-7 part 3). */
class AdminXpTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at',
        'messages' => 'conversation_id message sender_id', 'contacts' => 'name seen', 'module_zone' => 'module_id zone_id', 'refunds' => 'order_id refund_status customer_reason refund_amount', 'offline_payments' => 'order_id status', 'store_documents' => 'store_id type status', 'currencies' => 'currency_code currency_symbol',
        'users' => 'f_name l_name phone email cm_firebase_token zone_id image status total_xp level loyalty_point wallet_balance ref_by', 'orders' => 'order_status store_id zone_id module_id user_id is_guest order_amount', 'campaigns' => 'status', 'campaign_store' => 'campaign_id store_id campaign_status',
        'levels' => 'level_number name xp_required description badge_image status', 'level_prizes' => 'level_id title description prize_type value min_order_amount usage_limit max_uses_per_period period_type applicable_modules is_claimable validity_days status',
        'user_level_prizes' => 'user_id level_prize_id status uses_count unlocked_at expires_at claimed_at used_at coupon_id order_id last_used_at period_started_at', 'xp_challenges' => 'title description challenge_type frequency conditions xp_reward time_limit_hours status',
        'user_challenges' => 'user_id xp_challenge_id status progress started_at expires_at completed_at claimed_at next_available_at', 'xp_transactions' => 'user_id reference_type reference_id xp_source xp_amount balance_after description is_reversed acknowledged_at admin_id',
        'xp_season_scores' => 'user_id period_type period xp_earned', 'scratch_batches' => 'name quantity outcome_mix zone_id active use_before', 'scratch_codes' => 'batch_id card_no code outcome_type value min_order user_id bound_at order_id used_at coupon_id', 'scratch_ranges' => 'batch_id from_no to_no holder_type holder_name zone_id handed_at notes',
        'coupons' => 'start_date expire_date min_purchase max_discount discount discount_type coupon_type limit status total_uses module_id', 'zones' => 'display_name', 'modules' => 'variant', 'customer_addresses' => 'user_id',
    ];

    private const NUMBERS = ['total_xp', 'level', 'loyalty_point', 'wallet_balance', 'level_number', 'xp_required', 'xp_amount', 'balance_after', 'xp_earned', 'xp_reward', 'time_limit_hours', 'quantity', 'card_no', 'from_no', 'to_no', 'uses_count', 'validity_days', 'order_amount', 'is_guest', 'limit'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => in_array($column, self::NUMBERS, true) ? $t->integer($column)->default(0) : $t->string($column)->nullable());
            }
        }
        Schema::table('xp_season_scores', fn ($t) => $t->unique(['user_id', 'period_type', 'period']));
        DB::table('zones')->insert(['id' => 2, 'name' => 'Z2', 'status' => 1]);
        DB::table('modules')->delete();
        DB::table('modules')->insert([['id' => 1, 'module_name' => 'Mart', 'module_type' => 'grocery', 'status' => 1], ['id' => 2, 'module_name' => 'Food', 'module_type' => 'food', 'status' => 1]]);
        // 1 owner, 2 all zones, 3 zone 1, 4 coupons only
        foreach ([1 => [null, null], 2 => [['customer_management'], null], 3 => [['customer_management'], 1], 4 => [['coupon'], null]] as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        foreach ([1 => ['Explorer', 0], 2 => ['Chilling', 200], 3 => ['Rising', 600]] as $number => [$name, $from]) {
            DB::table('levels')->insert(['id' => $number, 'level_number' => $number, 'name' => $name, 'xp_required' => $from, 'status' => 1]);
        }
        DB::table('level_prizes')->insert(['id' => 1, 'level_id' => 2, 'title' => 'Free ride', 'prize_type' => 'free_delivery', 'is_claimable' => 1, 'validity_days' => 30, 'status' => 1]);
        DB::table('users')->insert([['id' => 1, 'f_name' => 'Mona', 'phone' => '+201000000001', 'zone_id' => 1, 'status' => 1, 'total_xp' => 150, 'level' => 1], ['id' => 2, 'f_name' => 'Samir', 'phone' => '+201000000002', 'zone_id' => 2, 'status' => 1, 'total_xp' => 900, 'level' => 3]]);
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

    private function challenge(array $with = []): int
    {
        $this->send('xp/challenges', $with + ['title_en' => 'Big basket', 'title_ar' => 'سلة كبيرة', 'kind' => 'min_order_amount', 'amount' => 600, 'often' => 'weekly', 'points' => 80])->assertOk();

        return (int) DB::table('xp_challenges')->max('id');
    }

    private function box(array $with = []): int
    {
        $this->send('scratch', $with + ['name' => 'W1', 'quantity' => 50, 'free' => 20, 'less' => 10, 'value' => 25, 'least' => 100, 'use_before' => now()->addMonth()->toDateString()])->assertOk();

        return (int) DB::table('scratch_batches')->max('id');
    }

    // ------------------------------------------------------------------- pages

    public function test_the_pages_open_in_both_languages_and_only_with_the_right(): void
    {
        $this->challenge();
        DB::table('xp_challenges')->insert(['title' => 'Coffee', 'description' => 'Coffee', 'challenge_type' => 'specific_category', 'frequency' => 'daily', 'xp_reward' => 10, 'time_limit_hours' => 24, 'status' => 1]);
        $box = $this->box();
        $this->send("scratch/$box/hands", ['from_no' => 1, 'to_no' => 20, 'holder_type' => 'rider', 'holder_name' => 'Omar', 'handed_at' => now()->toDateString()])->assertOk();
        DB::table('user_level_prizes')->insert(['user_id' => 1, 'level_prize_id' => 1, 'status' => 'unlocked', 'expires_at' => now()->addDay()]);
        DB::table('user_challenges')->insert(['user_id' => 1, 'xp_challenge_id' => 1, 'status' => 'active', 'started_at' => now(), 'expires_at' => now()->addDay()]);
        foreach (['completion_bonus', 'item_purchase', 'place_vote:2026-W52', 'admin_manual', 'level_up', 'something_new'] as $source) {
            DB::table('xp_transactions')->insert(['user_id' => 1, 'reference_type' => 'x', 'reference_id' => 5, 'xp_source' => $source, 'xp_amount' => 5, 'balance_after' => 9, 'description' => 'D', 'created_at' => now()]);
        }
        foreach (['en', 'ar'] as $language) {
            foreach (['grow/xp', 'grow/xp/challenges', 'grow/xp/people', 'grow/xp/people?show=week', 'grow/xp/people?show=few', 'grow/xp/people?show=refunded', 'grow/xp/rules', 'grow/scratch', "grow/scratch/$box", 'people/customers/1/xp'] as $page) {
                foreach ([1, 3] as $who) {
                    $this->as($who)->withSession(['local' => $language])->get("/admin/$page")->assertOk()->assertDontSee('admin.xp_')->assertDontSee('admin.scr_')->assertDontSee('panel.');
                }
            }
        }
        foreach (['grow/xp', 'grow/xp/challenges', 'grow/xp/people', 'grow/xp/rules', 'grow/scratch', "grow/scratch/$box", "grow/scratch/$box/file", 'people/customers/1/xp'] as $page) {
            $this->assertNotSame(200, $this->as(4)->get("/admin/$page")->status());
        }
    }

    public function test_the_old_addresses_lead_to_the_new_pages(): void
    {
        foreach (['xp/levels' => 'grow/xp', 'xp/levels/edit/3' => 'grow/xp', 'xp/challenges' => 'grow/xp/challenges', 'xp/challenges/edit/3' => 'grow/xp/challenges', 'xp/settings' => 'grow/xp/rules', 'xp/users' => 'grow/xp/people', 'xp/users/7' => 'people/customers/7/xp', 'xp/monitoring' => 'grow/xp/people?show=week', 'scratch-cards' => 'grow/scratch', 'scratch-cards/4' => 'grow/scratch/4'] as $before => $now) {
            $this->get("/admin/users/customer/$before")->assertRedirect("/admin/$now");
        }
    }

    public function test_somebody_of_one_zone_only_looks_and_sees_their_own_customers(): void
    {
        $box = $this->box();
        $other = $this->box(['name' => 'Box of zone two', 'zone' => 2]);
        $this->as(3);
        foreach (['xp/levels/1' => ['name_en' => 'X', 'starts' => 0], 'xp/levels/1/turn' => ['status' => 0], 'xp/levels/2/prizes' => ['title_en' => 'X', 'kind' => 'badge'], 'xp/levels/2/prizes/1/turn' => ['status' => 0], 'xp/challenges' => ['title_en' => 'X'], 'xp/rules' => [], 'scratch' => [], "scratch/$box/turn" => ['status' => 1], "scratch/$box/day" => [], "scratch/$box/hands" => [], 'scratch/rules' => []] as $to => $with) {
            $this->send($to, $with)->assertForbidden();
        }
        $this->get("/admin/grow/scratch/$box/file")->assertForbidden(); // the codes are worth money
        $this->get('/admin/grow/scratch')->assertOk()->assertSee('W1')->assertDontSee('Box of zone two');
        $this->get("/admin/grow/scratch/$other")->assertNotFound();
        $this->get('/admin/grow/xp/people')->assertOk()->assertSee('Mona')->assertDontSee('Samir');
        $this->get('/admin/people/customers/2/xp')->assertNotFound();
    }

    // --------------------------------------------------------- levels and prizes

    public function test_a_level_is_changed_in_both_languages_and_stays_between_its_neighbours(): void
    {
        $said = ['name_en' => 'Warming up', 'name_ar' => 'بداية', 'text_en' => 'Keep going', 'text_ar' => 'استمر', 'starts' => 250];
        $this->send('xp/levels/2', ['image' => UploadedFile::fake()->image('b.png', 40, 40)] + $said)->assertOk();
        $level = DB::table('levels')->find(2);
        $this->assertSame(['Warming up', 'Keep going', 250], [$level->name, $level->description, (int) $level->xp_required]);
        $this->assertNotNull($level->badge_image);
        Storage::disk('public')->assertExists("level/$level->badge_image");
        $this->assertSame('بداية', DB::table('translations')->where(['translationable_type' => 'App\Models\Level', 'translationable_id' => 2, 'locale' => 'ar', 'key' => 'name'])->value('value'));
        foreach ([0, 600, 700] as $wrong) {
            $this->send('xp/levels/2', ['starts' => $wrong] + $said)->assertStatus(422)->assertJsonPath('field', 'starts');
        }
        $this->send('xp/levels/2', ['name_en' => '', 'name_ar' => ''] + $said)->assertStatus(422);
        $this->send('xp/levels/2/turn', ['status' => 0])->assertOk();
        $this->assertEquals(0, DB::table('levels')->find(2)->status);
    }

    public function test_a_prize_is_one_the_app_can_give(): void
    {
        $prize = fn (array $with) => $this->send('xp/levels/3/prizes', $with + ['title_en' => 'Gift', 'title_ar' => 'هدية', 'valid' => 20]);
        $prize(['kind' => 'free_item'])->assertStatus(422);
        $prize(['kind' => 'wallet_credit'])->assertStatus(422)->assertJsonPath('field', 'value');
        $prize(['kind' => 'discount', 'value' => 20, 'modules' => [1, 9]])->assertStatus(422);
        $prize(['kind' => 'discount', 'value' => 20, 'least' => 150, 'modules' => [2]])->assertOk();
        $made = DB::table('level_prizes')->orderByDesc('id')->first();
        $this->assertSame(['discount', '20', '150', '[2]', '20', 'Gift'], [$made->prize_type, (string) (int) $made->value, (string) (int) $made->min_order_amount, $made->applicable_modules, (string) $made->validity_days, $made->title]);
        // Every kind ticked is the same as none: also a kind that comes later.
        $prize(['kind' => 'free_delivery', 'modules' => [1, 2]])->assertOk();
        $this->assertNull(DB::table('level_prizes')->orderByDesc('id')->value('applicable_modules'));
        // What does not belong to the kind is not kept.
        $prize(['kind' => 'badge', 'value' => 50, 'least' => 9])->assertOk();
        $badge = DB::table('level_prizes')->orderByDesc('id')->first();
        $this->assertNull($badge->value);
        $this->assertEquals(0, $badge->is_claimable);

        DB::table('level_prizes')->insert(['id' => 50, 'level_id' => 3, 'title' => 'Meal', 'description' => 'Up to 100', 'prize_type' => 'free_item', 'value' => 100, 'validity_days' => 30, 'status' => 0]);
        $this->send('xp/levels/3/prizes/50/turn', ['status' => 1])->assertStatus(422);
        $this->get('/admin/grow/xp')->assertSee(__('admin.xp_gives_nothing'));
        $this->send('xp/levels/3/prizes/50', ['title_en' => 'Meal', 'kind' => 'wallet_credit', 'value' => 100, 'valid' => 30])->assertOk();
        $this->assertNull(DB::table('level_prizes')->find(50)->description);
        $this->send('xp/levels/3/prizes/50/turn', ['status' => 1])->assertOk();
        $this->send('xp/levels/2/prizes/50', ['title_en' => 'Meal', 'kind' => 'badge'])->assertNotFound(); // of another level
    }

    public function test_a_prize_somebody_won_is_not_deleted(): void
    {
        DB::table('user_level_prizes')->insert(['user_id' => 1, 'level_prize_id' => 1, 'status' => 'unlocked']);
        $this->deleteJson('/admin/grow/xp/levels/2/prizes/1')->assertStatus(422);
        $this->assertSame(1, DB::table('level_prizes')->where('id', 1)->count());
        $this->send('xp/levels/2/prizes/1/turn', ['status' => 0])->assertOk();
        DB::table('user_level_prizes')->delete();
        $this->deleteJson('/admin/grow/xp/levels/2/prizes/1')->assertOk();
        $this->assertSame(0, DB::table('level_prizes')->where('id', 1)->count());
    }

    // --------------------------------------------------------------- challenges

    public function test_a_challenge_reaches_the_customer_in_their_language(): void
    {
        $id = $this->challenge();
        $kept = XpChallenge::find($id);
        $this->assertSame([['min_amount' => 600], 168, true], [$kept->conditions, $kept->time_limit_hours, $kept->status]);
        app()->setLocale('ar');
        $given = ChallengeService::getAvailableChallenges(User::find(1))['weekly'];
        $this->assertSame('سلة كبيرة', $given['title']);
        $this->assertStringContainsString('600', $given['description']); // nobody wrote a line: what to do
        $this->assertStringContainsString('اطلب', $given['description']);
        app()->setLocale('en');
        // Our own line follows the amount; the window does not offer it as theirs.
        $this->assertStringNotContainsString('text_en&quot;:&quot;Spend', $this->get('/admin/grow/xp/challenges')->getContent());
        $this->send("xp/challenges/$id", ['title_en' => 'Big basket', 'title_ar' => 'سلة كبيرة', 'kind' => 'min_order_amount', 'amount' => 900, 'often' => 'weekly', 'points' => 80])->assertOk();
        $this->assertMatchesRegularExpression('/^[\x20-\x7E£]*900[\x20-\x7E£]*$/u', XpChallenge::find($id)->description);
        $this->assertSame('Big basket', XpChallenge::find($id)->title);

        $store = (int) DB::table('stores')->min('id');
        $this->send("xp/challenges/$id", ['title_en' => 'Three', 'kind' => 'multiple_orders', 'orders' => 3, 'amount' => 600, 'store' => $store, 'often' => 'daily', 'points' => 50, 'hours' => 48, 'text_en' => 'Go'])->assertOk();
        $kept = XpChallenge::find($id);
        $this->assertSame([['order_count' => 3, 'store_id' => $store], 48, 'daily', 'Go'], [$kept->conditions, $kept->time_limit_hours, $kept->frequency, $kept->description]);
        // A new store cannot be a certain store.
        $this->send("xp/challenges/$id", ['title_en' => 'New', 'kind' => 'new_store', 'store' => $store, 'often' => 'daily', 'points' => 50])->assertOk();
        $this->assertSame([], XpChallenge::find($id)->conditions);
    }

    public function test_a_challenge_nobody_can_finish_does_not_go_on_and_one_somebody_has_is_not_deleted(): void
    {
        $this->send('xp/challenges', ['title_en' => 'X', 'kind' => 'specific_category', 'often' => 'daily', 'points' => 5])->assertStatus(422);
        $this->send('xp/challenges', ['title_en' => 'X', 'kind' => 'min_order_amount', 'often' => 'daily', 'points' => 5])->assertStatus(422)->assertJsonPath('field', 'amount');
        $old = DB::table('xp_challenges')->insertGetId(['title' => 'Coffee', 'description' => 'C', 'challenge_type' => 'specific_category', 'frequency' => 'daily', 'xp_reward' => 10, 'time_limit_hours' => 24, 'status' => 0]);
        $this->send("xp/challenges/$old/turn", ['status' => 1])->assertStatus(422);
        $id = $this->challenge();
        DB::table('user_challenges')->insert(['user_id' => 1, 'xp_challenge_id' => $id, 'status' => 'completed']);
        $this->deleteJson("/admin/grow/xp/challenges/$id")->assertStatus(422);
        $this->send("xp/challenges/$id/turn", ['status' => 0])->assertOk();
        $this->deleteJson("/admin/grow/xp/challenges/$old")->assertOk();
        $this->assertSame([$id], DB::table('xp_challenges')->pluck('id')->all());
    }

    // ------------------------------------------------------- rules and customers

    public function test_the_rules_count_at_once(): void
    {
        $rules = ['on' => 1, 'xp_per_order' => 15, 'xp_per_currency_unit' => 0.2, 'xp_per_review' => 5, 'streak_bonus_xp' => 0, 'xp_signup_bonus' => 7, 'xp_referral_bonus' => 60, 'multiplier_food' => 1.5, 'multiplier_grocery' => 0.5];
        $this->send('xp/rules', $rules)->assertOk();
        $this->assertSame([15, 60, 0], [XpSetting::getInt('xp_per_order'), XpSetting::getInt('xp_referral_bonus'), XpSetting::getInt('streak_bonus_xp', 10)]);
        $this->assertSame([60, 20], [XpService::calculateItemXp(200, 1, 'food'), XpService::calculateItemXp(200, 1, 'grocery')]);
        $this->send('xp/rules', $rules + ['happy' => 1, 'times' => 2, 'end_day' => now()->addDay()->toDateString(), 'end_time' => '18:00'])->assertOk();
        $this->assertSame(120, XpService::calculateItemXp(200, 1, 'food'));
        $this->get('/admin/grow/xp/rules')->assertOk()->assertSee('value="18:00"', false);
        $this->send('xp/rules', $rules + ['happy' => 1, 'times' => 2, 'end_day' => now()->subDay()->toDateString()])->assertStatus(422)->assertJsonPath('field', 'end_day');
        $this->send('xp/rules', ['xp_per_order' => -1] + $rules)->assertStatus(422)->assertJsonPath('field', 'xp_per_order');
        $this->send('xp/rules', ['on' => 0] + $rules)->assertOk();
        $this->assertFalse(XpSetting::isEnabled());
        $this->assertSame(60, XpService::calculateItemXp(200, 1, 'food')); // the happy hour ended with it
    }

    public function test_xp_from_waddy_comes_every_time_and_says_who_gave_it(): void
    {
        $give = fn (array $with = []) => $this->postJson('/admin/people/customers/1/xp', $with + ['points' => 30, 'why' => 'Late order', 'once' => 'once-' . uniqid()]);
        $give(['once' => 'the-same-one'])->assertOk();
        $give(['once' => 'the-same-one'])->assertStatus(422);
        $give()->assertOk(); // the old page gave nothing the second time
        $this->assertSame([210, 2], [(int) DB::table('users')->find(1)->total_xp, (int) DB::table('users')->find(1)->level]);
        $this->assertSame([1, 1], DB::table('xp_transactions')->where('xp_source', 'admin_manual')->pluck('admin_id')->map(fn ($by) => (int) $by)->all());
        $this->assertSame('unlocked', DB::table('user_level_prizes')->where('user_id', 1)->value('status')); // level 2 came with its prize
        $this->get('/admin/people/customers/1/xp')->assertOk()->assertSee('Late order')->assertSee('Admin1')->assertSee('Free ride');
        $give(['points' => 0])->assertStatus(422);
        $give(['points' => 10001])->assertStatus(422);
        $give(['why' => ''])->assertStatus(422);
        XpSetting::setValue('leveling_status', 0);
        $give()->assertStatus(422);
        $this->assertSame(210, (int) DB::table('users')->find(1)->total_xp);
    }

    public function test_the_list_shows_who_stands_out(): void
    {
        DB::table('users')->insert(['id' => 3, 'f_name' => 'Laila', 'zone_id' => 1, 'status' => 1, 'total_xp' => 900, 'level' => 3]);
        foreach (range(1, 12) as $i) {
            DB::table('orders')->insert(['user_id' => 3, 'order_status' => 'delivered', 'is_guest' => 0]);
        }
        DB::table('orders')->insert([['user_id' => 1, 'order_status' => 'refunded', 'is_guest' => 0], ['user_id' => 1, 'order_status' => 'refunded', 'is_guest' => 0], ['user_id' => 3, 'order_status' => 'refunded', 'is_guest' => 0], ['user_id' => 3, 'order_status' => 'refunded', 'is_guest' => 1]]);
        DB::table('xp_season_scores')->insert([['user_id' => 3, 'period_type' => 'weekly', 'period' => AppClock::weekPeriod(), 'xp_earned' => 40], ['user_id' => 1, 'period_type' => 'weekly', 'period' => '2020-W01', 'xp_earned' => 99]]);
        $seen = fn (string $show) => $this->get("/admin/grow/xp/people?show=$show")->assertOk()->viewData('people')->pluck('id')->all();
        $this->assertSame([2, 3, 1], $seen('all'));
        $this->assertSame([3], $seen('week'));
        $this->assertSame([2], $seen('few')); // 900 XP and not one order
        $this->assertSame([1], $seen('refunded')); // a guest's order is nobody's
        $this->assertSame([3], $this->get('/admin/grow/xp/people?q=lail')->viewData('people')->pluck('id')->all());
    }

    // ------------------------------------------------------------ scratch cards

    public function test_a_box_has_exactly_the_winners_and_its_file_every_card(): void
    {
        $id = $this->box();
        $this->assertSame([20, 10], [DB::table('scratch_codes')->where('outcome_type', 'free_delivery')->count(), DB::table('scratch_codes')->where('outcome_type', 'discount')->count()]);
        $this->assertEquals(0, DB::table('scratch_batches')->find($id)->active);
        $file = $this->get("/admin/grow/scratch/$id/file")->assertOk()->streamedContent();
        $this->assertCount(51, array_filter(explode("\n", $file)));
        foreach ([['name' => 'W1'], ['name' => 'A', 'free' => 45], ['name' => 'B', 'free' => 0, 'less' => 0], ['name' => 'C', 'value' => ''], ['name' => 'D', 'use_before' => now()->subDay()->toDateString()]] as $wrong) {
            $this->send('scratch', $wrong + ['name' => 'X', 'quantity' => 50, 'free' => 20, 'less' => 10, 'value' => 25, 'use_before' => now()->addMonth()->toDateString()])->assertStatus(422);
        }
        $this->assertSame(1, DB::table('scratch_batches')->count());
        $this->send('scratch', ['name' => 'Free only', 'quantity' => 10, 'free' => 5, 'less' => 0, 'value' => '', 'least' => '', 'use_before' => now()->addMonth()->toDateString()])->assertOk();
    }

    public function test_a_box_goes_on_off_and_later(): void
    {
        $id = $this->box();
        $this->send("scratch/$id/turn", ['status' => 1])->assertOk();
        $this->assertTrue(ScratchCardService::inBags()['active']);
        $card = DB::table('scratch_codes')->where('batch_id', $id)->first();
        $this->assertArrayHasKey('coupon', ScratchCardService::bind($card->code, User::find(1)));
        $this->send("scratch/$id/day", ['use_before' => now()->addWeek()->toDateString()])->assertStatus(422); // earlier than printed
        $later = now()->addMonths(2)->toDateString();
        $this->send("scratch/$id/day", ['use_before' => $later])->assertOk();
        $this->assertSame($later, DB::table('coupons')->where('code', $card->code)->value('expire_date'));
        $this->send("scratch/$id/turn", ['status' => 0])->assertOk();
        $this->send('scratch/rules', ['cap' => 2, 'days' => 14])->assertOk();
        // The settings are read once per request; a test is one long request.
        $read = fn () => array_map(fn ($key) => config(["{$key}_conf" => ['value' => DB::table('business_settings')->where('key', $key)->value('value')]]), ['scratch_cards_status', 'scratch_cards_account_cap', 'scratch_cards_cap_days']);
        $read();
        $this->assertSame([false, 2, 14], [ScratchCardService::enabled(), ScratchCardService::accountCap(), ScratchCardService::capDays()]);
        $this->send("scratch/$id/turn", ['status' => 1])->assertStatus(422);
        $this->send('scratch', ['name' => 'W9'])->assertStatus(422);
        $this->send('scratch/rules', ['on' => 1, 'cap' => 0, 'days' => 14])->assertStatus(422);
        $this->send('scratch/rules', ['on' => 1, 'cap' => 2, 'days' => 14])->assertOk();
        $read();
        DB::table('scratch_batches')->where('id', $id)->update(['use_before' => now()->subDay()->toDateString()]);
        $this->send("scratch/$id/turn", ['status' => 1])->assertStatus(422);
    }

    public function test_cards_are_handed_out_once(): void
    {
        $id = $this->box(['zone' => 2]);
        $hand = fn (array $with) => $this->send("scratch/$id/hands", $with + ['from_no' => 1, 'to_no' => 20, 'holder_type' => 'rider', 'holder_name' => ' Omar ', 'handed_at' => now()->toDateString()]);
        $hand([])->assertOk();
        $row = DB::table('scratch_ranges')->first();
        $this->assertSame(['Omar', 2], [$row->holder_name, (int) $row->zone_id]);
        $hand(['from_no' => 20, 'to_no' => 30])->assertStatus(422)->assertJsonPath('field', 'from_no');
        $hand(['from_no' => 40, 'to_no' => 51])->assertStatus(422);
        $hand(['from_no' => 40, 'to_no' => 30])->assertStatus(422);
        $hand(['from_no' => 21, 'to_no' => 50, 'holder_name' => ''])->assertStatus(422);
        $this->deleteJson("/admin/grow/scratch/$id/hands/$row->id")->assertOk();
        $this->assertSame(0, DB::table('scratch_ranges')->count());
    }
}
