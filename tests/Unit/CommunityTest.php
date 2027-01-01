<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\CommunityPost;
use App\Jobs\SendPushNotification;
use App\Models\User;
use App\Services\AdminPanel\CommunityDesk;
use App\Services\Community;
use App\Services\CommunityPushes;
use App\Support\AppClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Maadi Community: what the app gets, how people answer, and the admin page. */
class CommunityTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'vet_clinics' => 'name status is_active', 'customer_searches' => 'who words zones module_id store_id', 'store_skipped_tips' => 'store_id tip', 'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status',
        'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at', 'messages' => 'conversation_id message sender_id', 'contacts' => 'name seen', 'module_zone' => 'module_id zone_id', 'refunds' => 'order_id refund_status', 'offline_payments' => 'order_id status',
        'store_documents' => 'store_id type status', 'currencies' => 'currency_code currency_symbol', 'users' => 'f_name l_name phone email cm_firebase_token current_language_key zone_id image status', 'orders' => 'order_status store_id zone_id module_id user_id is_guest order_amount delivery_man_id refund_requested scheduled schedule_at order_type payment_method payment_status',
        'campaigns' => 'status', 'campaign_store' => 'campaign_id store_id campaign_status', 'zones' => 'display_name', 'modules' => 'variant', 'place_submissions' => 'status', 'place_reviews' => 'is_flagged', 'place_vote_reports' => 'vote_id', 'xp_transactions' => 'user_id',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => str_ends_with($column, '_id') ? $t->integer($column)->nullable() : $t->string($column)->nullable());
            }
        }
        (require base_path('database/migrations/2027_01_09_000001_create_community_tables.php'))->up();
        DB::table('zones')->delete();
        DB::table('zones')->insert([['id' => 1, 'name' => 'Maadi Zone', 'status' => 1], ['id' => 2, 'name' => 'Zayed Zone', 'status' => 1]]);
        // 1 owner, 2 community only, 3 coupons only, 4 owner of area 2
        foreach ([1 => null, 2 => ['community'], 3 => ['coupon'], 4 => ['community']] as $id => $modules) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => 'x', 'role_id' => $id, 'zone_id' => $id === 4 ? 2 : null, 'is_logged_in' => 1]);
        }
        foreach (range(1, 30) as $id) {
            DB::table('users')->insert(['id' => $id, 'f_name' => "User$id", 'phone' => "+2010000000$id", 'status' => 1]);
        }
        Http::fake(['*' => Http::response('')]);
        Storage::fake('public');
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        Model::clearBootedModels();
        Cache::flush();
        Community::saveSettings(1, true, 'Maadi Community', 'Maadi Community');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Model::clearBootedModels();
    }

    // ------------------------------------------------------------------ helpers

    private function made(array $with = [], array $options = []): CommunityPost
    {
        $post = CommunityPost::create($with + ['kind' => 'poll', 'zone_id' => 1, 'title_en' => 'Which one?', 'title_ar' => 'أيهما؟', 'show_from' => now()->subHour(), 'show_until' => now()->addDay()]);
        foreach ($options as $i => $name) {
            $post->options()->create(['name_en' => $name, 'position' => $i]);
        }

        return $post;
    }

    private function poll(array $with = []): CommunityPost
    {
        return $this->made($with + ['ask' => 'choice'], ['KFC', 'Zooba', 'Buffalo Burger']);
    }

    /** As this customer, or as a guest. */
    private function api(string $method, string $to = '', array $with = [], ?int $user = null, string $zones = '[1]')
    {
        app('auth')->forgetGuards();
        if ($user) {
            $this->actingAs(User::withoutGlobalScopes()->find($user), 'api');
        }

        return $this->json($method, '/api/v1/community' . $to, $with, ['zoneId' => $zones, 'X-localization' => 'en'] + ($user ? ['Authorization' => "Bearer a.$user.c"] : ['Authorization' => '']));
    }

    private function as(int $id): self
    {
        app('auth')->forgetGuards();
        auth('admin')->setUser(Admin::withoutGlobalScopes()->find($id));

        return $this->actingAs(auth('admin')->user(), 'admin');
    }

    private function desk(string $to, array $with = [], string $method = 'POST')
    {
        return $this->json($method, '/admin/grow/community' . $to, $with);
    }

    private function form(array $with = []): array
    {
        return $with + ['kind' => 'poll', 'title_en' => 'What next?', 'ask' => 'choice', 'option_id' => ['', ''], 'option_en' => ['A', 'B'], 'option_ar' => ['', ''], 'button' => 'none', 'zone' => 1];
    }

    // --------------------------------------------------------------- the customer

    public function test_one_vote_each_and_changed_only_when_asked(): void
    {
        $post = $this->poll(['results' => 'after_vote']);
        [$a, $b] = $post->options->pluck('id')->all();
        $this->api('POST', "/posts/$post->id/vote", ['option_id' => $a])->assertStatus(401);
        $this->api('POST', "/posts/$post->id/vote", ['option_id' => $a], 1)->assertOk()->assertJsonPath('post.ask.my_option_id', $a)->assertJsonPath('post.ask.results.options.0.percent', 100);
        $this->api('POST', "/posts/$post->id/vote", ['option_id' => $a], 1)->assertOk();
        $this->api('POST', "/posts/$post->id/vote", ['option_id' => $b], 1)->assertStatus(409)->assertJsonPath('errors.0.code', 'already_voted')->assertJsonPath('post.ask.my_option_id', $a);
        $this->api('POST', "/posts/$post->id/vote", ['option_id' => $b, 'change' => true], 1)->assertOk()->assertJsonPath('post.ask.my_option_id', $b);
        $this->assertSame([[1, $b]], DB::table('community_votes')->get()->map(fn ($row) => [(int) $row->user_id, (int) $row->community_option_id])->all());
    }

    public function test_what_cannot_be_answered_is_refused(): void
    {
        $other = $this->poll();
        $closed = $this->poll(['closes_at' => now()->subMinute()]);
        $over = $this->poll(['show_until' => now()->subMinute()]);
        $post = $this->poll();
        $this->api('POST', "/posts/$post->id/vote", ['option_id' => $other->options[0]->id], 1)->assertStatus(422)->assertJsonPath('errors.0.code', 'wrong_option');
        foreach ([$closed, $over] as $each) {
            $this->api('POST', "/posts/$each->id/vote", ['option_id' => $each->options[0]->id], 1)->assertStatus(422)->assertJsonPath('errors.0.code', 'closed');
        }
        $this->api('POST', "/posts/$post->id/rating", ['score' => 5], 1)->assertStatus(422);
        $this->api('POST', "/posts/$post->id/ideas", ['text' => 'KFC'], 1)->assertStatus(422);
        foreach ([$this->poll(['is_on' => false]), $this->poll(['show_from' => now()->addHour()]), $this->poll(['zone_id' => 2])] as $hidden) {
            $this->api('GET', "/posts/$hidden->id")->assertStatus(404);
            $this->api('POST', "/posts/$hidden->id/vote", ['option_id' => $hidden->options[0]->id], 1)->assertStatus(404);
        }
        $this->assertSame(0, DB::table('community_votes')->count());
    }

    public function test_numbers_stay_away_until_they_may_be_seen(): void
    {
        $post = $this->poll(['results' => 'after_vote']);
        $late = $this->poll(['closes_at' => now()->addHour()]);
        foreach ([$post, $late] as $each) {
            foreach (range(2, 21) as $user) {
                DB::table('community_votes')->insert(['community_post_id' => $each->id, 'community_option_id' => $each->options[$user % 3]->id, 'user_id' => $user]);
            }
        }
        $this->api('GET', "/posts/$post->id")->assertOk()->assertJsonPath('ask.results', null);
        $this->api('GET', "/posts/$post->id", [], 1)->assertJsonPath('ask.results', null);
        $seen = $this->api('GET', "/posts/$post->id", [], 2)->assertJsonPath('ask.results.total', 20)->json('ask.results.options');
        $this->assertSame(100, array_sum(array_column($seen, 'percent')));
        $this->api('GET', "/posts/$late->id", [], 2)->assertJsonPath('ask.results', null)->assertJsonPath('ask.answered', true);
        $late->update(['closes_at' => now()->subMinute()]);
        $this->api('GET', "/posts/$late->id")->assertJsonPath('ask.results.total', 20);
    }

    public function test_the_kept_answer_for_guests_never_holds_somebodys_vote(): void
    {
        $post = $this->poll();
        $id = $post->options[0]->id;
        $this->api('POST', "/posts/$post->id/vote", ['option_id' => $id], 1)->assertOk();
        $this->api('GET', '', [], 1)->assertJsonPath('posts.0.ask.my_option_id', $id);
        $this->api('GET')->assertJsonPath('posts.0.ask.my_option_id', null)->assertJsonPath('posts.0.ask.results', null);
        $this->api('GET', '', [], 1)->assertJsonPath('posts.0.ask.my_option_id', $id);
        $this->api('GET', '', [], 2)->assertJsonPath('posts.0.ask.my_option_id', null);
    }

    public function test_an_area_sees_its_own_posts_and_nothing_while_off(): void
    {
        $mine = $this->made(['ask' => 'none']);
        $all = $this->made(['ask' => 'none', 'zone_id' => null, 'pinned' => true]);
        $this->made(['ask' => 'none', 'zone_id' => 2]);
        $old = $this->made(['ask' => 'none', 'show_until' => now()->subDay()]);
        $this->assertSame([$all->id, $mine->id], array_column($this->api('GET')->assertJsonPath('enabled', true)->assertJsonPath('name', 'Maadi Community')->json('posts'), 'id'));
        $this->assertSame([$old->id], array_column($this->api('GET', '/past')->json('posts'), 'id'));
        $this->api('GET', '', [], null, '[2]')->assertExactJson(['enabled' => false, 'name' => null, 'posts' => []]);
        Community::saveSettings(1, false, 'Maadi Community', 'Maadi Community');
        Cache::flush();
        $this->api('GET')->assertJsonPath('enabled', false)->assertJsonPath('posts', []);
        $this->api('GET', "/posts/$mine->id")->assertStatus(404);
    }

    public function test_ratings_and_suggestions_are_only_for_waddy(): void
    {
        $rating = $this->made(['ask' => 'rating']);
        $this->api('POST', "/posts/$rating->id/rating", ['score' => 6], 1)->assertStatus(422);
        $this->api('POST', "/posts/$rating->id/rating", ['score' => 2, 'comment' => 'Late and cold'], 1)->assertOk()->assertJsonPath('post.ask.my_score', 2)->assertJsonPath('post.ask.results', null);
        $this->api('POST', "/posts/$rating->id/rating", ['score' => 4], 1)->assertOk();
        $this->assertSame([4], DB::table('community_votes')->pluck('score')->map(fn ($score) => (int) $score)->all());
        $this->assertStringNotContainsString('Late', $this->api('GET', "/posts/$rating->id", [], 2)->getContent());

        $ideas = $this->made(['ask' => 'ideas']);
        $this->api('POST', "/posts/$ideas->id/ideas", ['text' => ' !! '], 1)->assertStatus(422)->assertJsonPath('errors.0.code', 'empty');
        foreach (['KFC  Maadi', 'kfc maadi!', 'Zooba', 'أبو طارق'] as $text) {
            $this->api('POST', "/posts/$ideas->id/ideas", ['text' => $text], 1)->assertOk();
        }
        $this->api('POST', "/posts/$ideas->id/ideas", ['text' => 'One more'], 1)->assertStatus(422)->assertJsonPath('errors.0.code', 'too_many')->assertJsonPath('post.ask.ideas_left', 0);
        $this->assertSame(3, DB::table('community_ideas')->count());
        $this->assertStringNotContainsString('Zooba', $this->api('GET', "/posts/$ideas->id", [], 2)->getContent());
    }

    public function test_interest_is_counted_once_and_can_be_taken_back(): void
    {
        $post = $this->made(['kind' => 'event', 'starts_at' => now()->addHours(2)]);
        $this->api('POST', "/posts/$post->id/interest", [], 1)->assertJsonPath('post.interested', true);
        $this->api('POST', "/posts/$post->id/interest", [], 1)->assertOk();
        $this->assertSame(1, DB::table('community_interests')->count());
        $this->api('DELETE', "/posts/$post->id/interest", [], 1)->assertJsonPath('post.interested', false);
        $this->assertSame(0, DB::table('community_interests')->count());
    }

    public function test_percents_come_to_a_hundred(): void
    {
        foreach ([[1, 1, 1], [2, 1], [0, 0], [7, 11, 13, 1, 1, 1]] as $counts) {
            $this->assertSame(array_sum($counts) ? 100 : 0, array_sum(Community::percents($counts)));
        }
    }

    public function test_a_private_choice_never_shows_numbers(): void
    {
        $post = $this->poll(['results' => 'only_us', 'closes_at' => now()->addHour()]);
        $this->api('POST', "/posts/$post->id/vote", ['option_id' => $post->options[0]->id], 1)->assertOk()->assertJsonPath('post.ask.shows', 'only_us')->assertJsonPath('post.ask.results', null);
        $post->update(['closes_at' => now()->subMinute()]);
        $this->api('GET', "/posts/$post->id", [], 1)->assertJsonPath('ask.open', false)->assertJsonPath('ask.results', null)->assertJsonPath('ask.answered', true);
    }

    // ------------------------------------------------------------- notifications

    /** What went out since the last look: topic or token => [what, post, title, text]. */
    private function sent(): array
    {
        $read = \Closure::bind(fn ($job) => $job->payload['message'], null, SendPushNotification::class);
        $sent = Queue::pushed(SendPushNotification::class)->map($read)->mapWithKeys(fn ($one) => [$one['topic'] ?? $one['token'] => [$one['data']['status'] ?? '', (int) ($one['data']['data_id'] ?? 0), $one['notification']['title'], $one['notification']['body']]])->all();
        Queue::fake();

        return $sent;
    }

    private function pushesReady(): void
    {
        Queue::fake();
        config(['push_notification_service_file_content_conf' => ['value' => json_encode(['project_id' => 'test'])]]);
        $this->travelTo(now(AppClock::timezone())->addDay()->setTime(12, 0));
    }

    public function test_a_poll_is_told_when_it_starts_and_when_its_result_is_in_once_each(): void
    {
        $this->pushesReady();
        $post = $this->poll(['closes_at' => now()->addDays(3)->setTime(now()->hour, 0), 'show_until' => now()->addDays(6)]);
        $quiet = $this->poll(['notify' => false]);
        $planned = $this->poll(['show_from' => now()->addHours(2)]);
        $private = $this->poll(['results' => 'only_us', 'told_new_at' => now(), 'closes_at' => now()->subHour()]);
        foreach ([$post, $quiet, $private] as $i => $each) {
            DB::table('community_votes')->insert(['community_post_id' => $each->id, 'community_option_id' => $each->options[0]->id, 'user_id' => 1]);
        }
        $this->assertSame(1, CommunityPushes::run());
        $sent = $this->sent();
        $this->assertSame(['community_1_en', 'community_1_ar'], array_keys($sent));
        $this->assertSame(['new', $post->id, 'Which one?'], array_slice($sent['community_1_en'], 0, 3));
        $this->assertSame('أيهما؟', $sent['community_1_ar'][2]);
        $this->assertMatchesRegularExpression('/^Vote until \w+day \d+ \w+, 12 PM\.$/', $sent['community_1_en'][3]);
        $this->assertSame([0, []], [CommunityPushes::run(), $this->sent()]);

        $planned->delete();
        $this->travel(3)->days();
        $this->assertSame(1, CommunityPushes::run());
        $this->assertSame(['result', $post->id, 'The result is in', 'Which one?'], $this->sent()['community_1_en']);
        $this->assertSame([0, []], [CommunityPushes::run(), $this->sent()]);
    }

    public function test_nothing_is_told_at_night_where_it_is_off_or_late(): void
    {
        $this->pushesReady();
        $this->poll(['show_from' => now()->subDays(3)]);
        $this->poll(['zone_id' => 2]);
        $this->poll(['is_on' => false]);
        $this->poll(['told_new_at' => now(), 'closes_at' => now()->subHour()]); // nobody voted
        $this->assertSame([0, []], [CommunityPushes::run(), $this->sent()]);
        $this->poll(['zone_id' => null]);
        $this->travelTo(now(AppClock::timezone())->setTime(23, 0));
        $this->assertSame(0, CommunityPushes::run());
        $this->travelTo(now(AppClock::timezone())->addDay()->setTime(9, 0));
        $this->assertSame(1, CommunityPushes::run());
        $this->assertSame(['community_1_en', 'community_1_ar'], array_keys($this->sent()));
    }

    public function test_who_is_interested_hears_the_day_before(): void
    {
        $this->pushesReady();
        $post = $this->made(['kind' => 'event', 'title_en' => 'Coffee morning', 'starts_at' => now()->addHours(22)->startOfHour(), 'venue_en' => 'Road 9', 'told_new_at' => now()]);
        DB::table('users')->where('id', 1)->update(['cm_firebase_token' => 'one', 'current_language_key' => 'en']);
        DB::table('users')->where('id', 2)->update(['cm_firebase_token' => 'two', 'current_language_key' => 'ar']);
        DB::table('users')->where('id', 3)->update(['cm_firebase_token' => 'three']);
        DB::table('users')->where('id', 4)->update(['cm_firebase_token' => '@']);
        foreach ([1, 2, 4] as $user) {
            DB::table('community_interests')->insert(['community_post_id' => $post->id, 'user_id' => $user]);
        }
        $this->api('GET', "/posts/$post->id")->assertJsonPath('event.reminds', true);
        $this->assertSame(1, CommunityPushes::run());
        $this->api('GET', "/posts/$post->id")->assertJsonPath('event.reminds', false);
        $sent = $this->sent();
        $this->assertSame(['one', 'two'], array_keys($sent));
        $this->assertSame(['start', $post->id, 'Coffee morning'], array_slice($sent['one'], 0, 3));
        $this->assertStringEndsWith('10 AM, Road 9', $sent['one'][3]);
        $this->assertStringStartsWith('تبدأ', $sent['two'][3]);
        $this->assertSame(0, CommunityPushes::run());
    }

    // ------------------------------------------------------------------ the admin

    public function test_the_pages_open_in_both_languages_and_only_with_the_right(): void
    {
        $poll = $this->poll();
        $rating = $this->made(['ask' => 'rating']);
        $ideas = $this->made(['ask' => 'ideas']);
        $event = $this->made(['kind' => 'event', 'starts_at' => now()->addDay(), 'latitude' => 29.96, 'longitude' => 31.25]);
        DB::table('community_votes')->insert([['community_post_id' => $poll->id, 'community_option_id' => $poll->options[0]->id, 'score' => null, 'comment' => null, 'user_id' => 1], ['community_post_id' => $rating->id, 'community_option_id' => null, 'score' => 2, 'comment' => 'Too late', 'user_id' => 1]]);
        DB::table('community_ideas')->insert([['community_post_id' => $ideas->id, 'text' => 'KFC', 'words' => 'kfc', 'user_id' => 1], ['community_post_id' => $ideas->id, 'text' => 'Zooba', 'words' => 'zooba', 'user_id' => 2]]);
        foreach (['en', 'ar'] as $locale) {
            session(['local' => $locale]);
            app()->setLocale($locale);
            foreach (['', '?show=planned', '?show=over', '?show=off', '/new', "/new?from=$ideas->id", ...array_map(fn ($post) => "/posts/$post->id", [$poll, $rating, $ideas, $event])] as $page) {
                $html = $this->as(2)->get("/admin/grow/community$page")->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\b(admin|panel)\.[a-z_]+\b(?!\.)(?=[<"\s])/', strip_tags($html), "$locale $page");
            }
        }
        $this->as(2)->get("/admin/grow/community/posts/$rating->id")->assertSee('Too late');
        $this->as(2)->get("/admin/grow/community/new?from=$ideas->id")->assertSee('value="Zooba"', false);
        $this->assertNotSame(200, $this->as(3)->get('/admin/grow/community')->getStatusCode());
        $this->as(3)->desk('/posts', $this->form());
        $this->assertSame(4, CommunityPost::count());
    }

    public function test_a_post_is_kept_as_written_and_times_are_cairo(): void
    {
        $day = now(AppClock::timezone())->addDays(3)->format('Y-m-d');
        $this->as(1)->desk('/posts', $this->form(['kind' => 'event', 'starts_at' => "{$day}T19:00", 'venue_en' => 'Road 9', 'point' => '29.9601, 31.2495', 'image' => UploadedFile::fake()->image('a.png', 400, 200), 'option_id' => ['', '', ''], 'option_en' => ['A', '', 'C'], 'option_ar' => ['', '', '']]))->assertOk()->assertJsonStructure(['message', 'to']);
        $post = CommunityPost::with('options')->sole();
        $this->assertSame("{$day}T19:00", CommunityDesk::typed($post->starts_at));
        $this->assertSame("{$day}T23:59", CommunityDesk::typed($post->show_until)); // over after the day of the event
        $this->assertSame(['A', 'C'], $post->options->pluck('name_en')->all());
        $this->assertSame([29.9601, 31.2495, 1], [$post->latitude, $post->longitude, (int) $post->admin_id]);
        $this->assertNotNull($post->image);
        $this->assertStringStartsWith("{$day}T19:00:00+0", $this->api('GET', "/posts/$post->id")->json('event.starts_at'));
    }

    public function test_results_and_the_notification_are_kept_as_chosen(): void
    {
        $this->as(1)->desk('/posts', $this->form())->assertOk();
        $this->desk('/posts', $this->form(['results' => 'only_us', 'notify' => 1]))->assertOk();
        $this->desk('/posts', $this->form(['results' => 'everyone']))->assertStatus(422);
        $this->assertSame([['after_close', false], ['only_us', true]], CommunityPost::orderBy('id')->get()->map(fn ($post) => [$post->results, $post->notify])->all());
        $this->get('/admin/grow/community/new')->assertOk()->assertSee('data-moment="closes_at"', false)->assertSee('name="notify" value="1" checked', false);
    }

    public function test_a_wrong_form_says_which_field(): void
    {
        $this->as(1);
        $past = now()->subDay()->format('Y-m-d\TH:i');
        foreach ([
            'title_en' => ['title_en' => ''], 'ask' => ['ask' => 'none'], 'option_en[]' => ['option_en' => ['A', '']], 'starts_at' => ['kind' => 'event'], 'show_until' => ['show_until' => $past], 'closes_at' => ['closes_at' => $past],
            'link' => ['button' => 'link', 'link' => 'javascript:alert(1)'], 'store' => ['button' => 'store', 'store' => 999], 'button_en' => ['button' => 'link', 'link' => 'https://waddy.test'], 'zone' => ['zone' => 77], 'point' => ['kind' => 'event', 'starts_at' => now()->addDay()->format('Y-m-d\TH:i'), 'point' => '99.0, 31.0'],
        ] as $field => $with) {
            $this->desk('/posts', $this->form($with))->assertStatus(422)->assertJsonPath('field', $field);
        }
        $this->assertSame(0, CommunityPost::count());
    }

    public function test_after_the_first_vote_the_options_stay(): void
    {
        $post = $this->poll();
        $ids = $post->options->pluck('id')->all();
        $until = CommunityDesk::typed($post->show_until);
        DB::table('community_votes')->insert(['community_post_id' => $post->id, 'community_option_id' => $ids[0], 'user_id' => 1]);
        $form = fn (array $with = []) => $this->form($with + ['show_until' => $until, 'option_id' => $ids, 'option_en' => ['KFC Maadi', 'Zooba', 'Buffalo'], 'option_ar' => ['', '', '']]);
        $this->as(1)->desk("/posts/$post->id", $form())->assertOk();
        $this->assertSame('KFC Maadi', $post->options()->find($ids[0])->name_en);
        $this->desk("/posts/$post->id", $form(['option_id' => [$ids[0], $ids[1]], 'option_en' => ['KFC', 'Zooba']]))->assertStatus(422);
        $this->desk("/posts/$post->id", $form(['option_id' => [...$ids, ''], 'option_en' => ['a', 'b', 'c', 'd']]))->assertStatus(422);
        $this->desk("/posts/$post->id", $form(['ask' => 'rating']))->assertStatus(422);
        $this->desk("/posts/$post->id", [], 'DELETE')->assertStatus(422);
        $this->desk("/posts/$post->id/turn", ['status' => 0])->assertOk();
        $this->assertSame([3, 1, false], [$post->options()->count(), DB::table('community_votes')->count(), $post->fresh()->is_on]);
        $this->desk("/posts/$post->id", $form(['outcome' => 'done', 'outcome_en' => 'KFC is on Waddy']))->assertOk();
        $this->assertNotNull($post->fresh()->outcome_at);
        $free = $this->poll();
        $this->desk("/posts/$free->id", [], 'DELETE')->assertOk();
        $this->assertNull(CommunityPost::find($free->id));
    }

    public function test_suggestions_are_put_together_and_a_person_counts_once(): void
    {
        $post = $this->made(['ask' => 'ideas']);
        foreach ([[1, 'KFC', 'kfc'], [1, 'كنتاكي', 'كنتاكي'], [2, 'kfc', 'kfc'], [3, 'Zooba', 'zooba']] as [$user, $text, $words]) {
            DB::table('community_ideas')->insert(['community_post_id' => $post->id, 'user_id' => $user, 'text' => $text, 'words' => $words]);
        }
        $this->as(1)->desk("/posts/$post->id/group", ['wishes' => ['kfc', 'كنتاكي'], 'name' => 'KFC'])->assertOk();
        $this->assertSame([['KFC', 2], ['zooba', 1]], CommunityDesk::wishes($post)->map(fn ($wish) => [$wish->wish, (int) $wish->people])->all());
        $this->desk("/posts/$post->id/group", ['name' => 'X'])->assertStatus(422);
        $this->get("/admin/grow/community/posts/$post->id/file")->assertOk();
    }

    public function test_somebody_of_one_area_keeps_to_it(): void
    {
        $other = $this->poll();
        $this->as(4)->get('/admin/grow/community')->assertOk()->assertDontSee('Which one?');
        $this->get("/admin/grow/community/posts/$other->id")->assertStatus(404);
        $this->desk("/posts/$other->id/turn", ['status' => 0])->assertStatus(404);
        $this->desk('/posts', $this->form(['zone' => 1]))->assertStatus(422)->assertJsonPath('field', 'zone');
        $this->desk('/posts', $this->form(['zone' => '']))->assertStatus(422);
        $this->desk('/settings', ['zone' => 1, 'name_en' => 'X'])->assertStatus(422);
        $this->desk('/posts', $this->form(['zone' => 2]))->assertOk();
        $this->desk('/settings', ['zone' => 2, 'on' => 1, 'name_en' => 'Zayed Community'])->assertOk();
        $this->assertSame(['Zayed Community', true, true], [Community::settings()[2]['ar'], Community::settings()[2]['on'], Community::settings()[1]['on']]);
    }
}
