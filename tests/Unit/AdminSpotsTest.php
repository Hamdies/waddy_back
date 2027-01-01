<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Services\AdminPanel\Frame;
use App\Services\AdminPanel\Settings;
use App\Services\AdminPanel\SpotsDesk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\PlacesToVisit\Entities\Place;
use Modules\PlacesToVisit\Services\LeaderboardService;
use Modules\PlacesToVisit\Services\RaceClock;
use Modules\PlacesToVisit\Services\VotingService;

/** Waddy Spots in the admin (AD-7 part 3), and how its votes are counted. */
class AdminSpotsTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'vet_clinics' => 'name name_ar phone address status is_active', 'customer_searches' => 'who words zones module_id store_id', 'store_skipped_tips' => 'store_id tip', 'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at',
        'messages' => 'conversation_id message sender_id', 'contacts' => 'name seen', 'module_zone' => 'module_id zone_id', 'refunds' => 'order_id refund_status customer_reason refund_amount', 'offline_payments' => 'order_id status', 'store_documents' => 'store_id type status', 'currencies' => 'currency_code currency_symbol',
        'users' => 'f_name l_name phone email cm_firebase_token zone_id image status total_xp level', 'orders' => 'order_status store_id zone_id module_id user_id is_guest order_amount delivery_man_id refund_requested scheduled schedule_at order_type payment_method payment_status', 'campaigns' => 'status', 'campaign_store' => 'campaign_id store_id campaign_status', 'zones' => 'display_name', 'modules' => 'variant',
        'levels' => 'level_number name xp_required status', 'level_prizes' => 'level_id title prize_type status', 'xp_transactions' => 'user_id reference_type reference_id xp_source xp_amount balance_after description is_reversed acknowledged_at admin_id', 'xp_season_scores' => 'user_id period_type period xp_earned',
        'places' => 'category_id zone_id latitude longitude address phone website instagram opening_hours image cover_image is_active is_featured redeem_token prize_value_cap', 'place_translations' => 'place_id locale title description', 'place_categories' => 'name name_ar image is_active priority surface',
        'place_zones' => 'name name_ar display_name display_name_ar is_active', 'place_images' => 'place_id image sort_order is_primary', 'place_votes' => 'place_id user_id period rating review image is_flagged', 'place_reviews' => 'place_id user_id rating review image is_flagged', 'place_vote_reports' => 'vote_id reporter_id reason',
        'place_submissions' => 'user_id title description category_id latitude longitude address phone website instagram image status admin_note approved_place_id', 'place_winners' => 'period zone_id place_id votes_count avg_rating', 'place_prizes' => 'place_winner_id place_id user_id period code status value_cap currency expires_at redeemed_at redeemed_ip reminder_sent_at',
        'place_draw_entrants' => 'place_winner_id period place_id user_id rank votes total_entrants', 'place_events' => 'event user_id place_id meta', 'place_favorites' => 'place_id user_id',
    ];

    private const NUMBERS = ['total_xp', 'level', 'level_number', 'xp_required', 'xp_amount', 'balance_after', 'xp_earned', 'order_amount', 'is_guest', 'is_active', 'is_featured', 'is_flagged', 'is_primary', 'priority', 'sort_order', 'place_id', 'votes_count', 'total_entrants', 'votes', 'rank', 'vote_id', 'approved_place_id', 'place_winner_id'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => match (true) {
                    in_array($column, self::NUMBERS, true) => $t->integer($column)->nullable()->default(str_starts_with($column, 'is_') || !str_ends_with($column, '_id') ? 0 : null),
                    in_array($column, ['rating', 'value_cap', 'prize_value_cap', 'avg_rating'], true) => $t->float($column)->nullable(),
                    default => $t->string($column)->nullable(),
                });
            }
        }
        Schema::table('xp_season_scores', fn ($t) => $t->unique(['user_id', 'period_type', 'period']));
        DB::table('modules')->delete();
        DB::table('modules')->insert([['id' => 1, 'module_name' => 'Mart', 'module_type' => 'grocery', 'status' => 1], ['id' => 2, 'module_name' => 'Food', 'module_type' => 'food', 'status' => 1]]);
        // 1 owner, 2 Spots only, 3 coupons only
        foreach ([1 => null, 2 => ['spots'], 3 => ['coupon']] as $id => $modules) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => 'x', 'role_id' => $id, 'is_logged_in' => 1]);
        }
        foreach (range(1, 6) as $id) {
            DB::table('users')->insert(['id' => $id, 'f_name' => "User$id", 'phone' => "+20100000000$id", 'status' => 1]);
        }
        DB::table('place_categories')->insert([['id' => 1, 'name' => 'Cafe', 'name_ar' => null, 'is_active' => 1, 'surface' => 'spots'], ['id' => 2, 'name' => 'Vets', 'name_ar' => null, 'is_active' => 1, 'surface' => 'pets']]);
        DB::table('place_zones')->insert([['id' => 1, 'name' => 'Degla', 'display_name' => 'Degla', 'is_active' => 1], ['id' => 2, 'name' => 'Sarayat', 'display_name' => 'Sarayat', 'is_active' => 1]]);
        foreach ([1 => ['Alpha', 1, 1], 2 => ['Beta', 1, 2], 3 => ['Gamma', 1, 1], 4 => ['Dr Paws', 2, 1]] as $id => [$name, $kind, $area]) {
            DB::table('places')->insert(['id' => $id, 'category_id' => $kind, 'zone_id' => $area, 'latitude' => '29.96', 'longitude' => '31.25', 'is_active' => 1, 'redeem_token' => "token$id"]);
            DB::table('place_translations')->insert(['place_id' => $id, 'locale' => 'en', 'title' => $name]);
        }
        Http::fake(['*' => Http::response('')]);
        Storage::fake('public');
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        Model::clearBootedModels();
        Cache::flush();
        config(['placestovisit.open' => true]); // closed until its launch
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
        return $this->postJson("/admin/grow/spots/$to", $with);
    }

    /** One vote each for a place from these users. */
    private function vote(int $place, array $users, ?string $period = null, bool $out = false): void
    {
        foreach ($users as $user) {
            DB::table('place_votes')->insert(['place_id' => $place, 'user_id' => $user, 'period' => $period ?? RaceClock::period(), 'is_flagged' => $out, 'created_at' => now()]);
        }
    }

    private function review(int $place, int $stars, array $with = []): int
    {
        return DB::table('place_reviews')->insertGetId($with + ['place_id' => $place, 'user_id' => 1, 'rating' => $stars, 'review' => 'Nice', 'created_at' => now()]);
    }

    private function place(array $with = [])
    {
        return $with + ['name_en' => 'Nile', 'kind' => 1, 'area' => 1, 'latitude' => 29.95, 'longitude' => 31.26];
    }

    // -------------------------------------------------------- how votes are counted

    public function test_a_vote_that_was_taken_out_counts_nowhere(): void
    {
        $this->vote(1, [1, 2]);
        $this->vote(1, [3, 4], null, true);
        $this->vote(2, [5, 6]);
        $this->review(2, 5);
        $this->review(1, 2);
        $this->review(1, 5, ['is_flagged' => 1]); // a hidden review is no rating
        $board = SpotsDesk::board(RaceClock::period());
        // two votes each: the better rating leads
        $this->assertSame([[2, 2, true], [1, 2, true]], $board->map(fn ($row) => [$row->place->id, $row->votes, $row->tied])->all());
        $app = app(LeaderboardService::class)->getTopPlaces();
        $this->assertSame([2, 1], collect($app)->map(fn ($row) => data_get($row, 'id') ?? data_get($row, 'place.id'))->all());
        $this->assertSame(2, (int) Place::withCurrentPeriodStats()->find(1)->votes_count);
    }

    public function test_a_vote_taken_out_stays_out_when_the_customer_moves_or_removes_it(): void
    {
        $votes = app(VotingService::class);
        $this->vote(1, [1], null, true);
        $votes->removeVote(1, 1);
        $this->assertSame(1, DB::table('place_votes')->count());
        $votes->vote(2, 1, switch: true);
        $row = DB::table('place_votes')->where('user_id', 1)->first();
        $this->assertSame([1, 1], [DB::table('place_votes')->count(), (int) $row->is_flagged]);
        // Somebody else's ordinary vote still moves and goes.
        $this->vote(1, [2]);
        $votes->removeVote(1, 2);
        $this->assertSame(0, DB::table('place_votes')->where('user_id', 2)->count());
    }

    // ------------------------------------------------------------------- pages

    public function test_the_pages_open_in_both_languages_and_only_with_the_right(): void
    {
        $this->vote(1, [1, 2]);
        $this->vote(2, [3], null, true);
        $this->vote(2, [1, 2, 3], RaceClock::lastClosedPeriod());
        $review = $this->review(1, 4, ['image' => 'x.png']);
        DB::table('place_vote_reports')->insert(['vote_id' => $review, 'reporter_id' => 2, 'reason' => 'Rude']);
        DB::table('place_submissions')->insert([['user_id' => 1, 'title' => 'Quiet corner', 'description' => 'D', 'status' => 'pending', 'category_id' => 1, 'latitude' => 29.9, 'approved_place_id' => null], ['user_id' => 99, 'title' => 'Old', 'description' => null, 'status' => 'approved', 'category_id' => null, 'latitude' => null, 'approved_place_id' => 1]]);
        DB::table('place_winners')->insert([['id' => 1, 'period' => '2026-W40', 'zone_id' => null, 'place_id' => 1, 'votes_count' => 9], ['id' => 2, 'period' => '2026-W40', 'zone_id' => 1, 'place_id' => 1, 'votes_count' => 9], ['id' => 3, 'period' => '9', 'zone_id' => null, 'place_id' => 2, 'votes_count' => 3]]);
        DB::table('place_prizes')->insert([['place_winner_id' => 1, 'place_id' => 1, 'user_id' => 1, 'period' => '2026-W40', 'code' => 'AAAA-1111', 'status' => 'active', 'value_cap' => 60, 'expires_at' => now()->addDay()], ['place_winner_id' => 1, 'place_id' => 1, 'user_id' => 77, 'period' => '2026-W40', 'code' => 'BBBB-2222', 'status' => 'active', 'value_cap' => 60, 'expires_at' => now()->subDay()]]);
        $pages = ['' => 'Alpha', '/places' => 'Alpha', '/places/new' => 'latitude', '/places/new?idea=1' => 'Quiet corner', '/places/1' => 'token1', '/votes' => 'User1', '/votes?show=out' => 'User3', '/votes?show=people' => 'User2', '/votes?week=' . RaceClock::lastClosedPeriod() => 'Beta', '/votes?place=1' => 'User2',
            '/reviews' => 'Rude', '/reviews?show=all' => 'Nice', '/reviews?show=hidden' => 'w-pale', '/ideas' => 'Quiet corner', '/ideas?show=accepted' => 'Old', '/ideas?show=refused' => 'w-pale', '/winners' => 'AAAA-1111', '/winners?show=over' => 'BBBB-2222', '/winners?q=aaaa1111' => 'AAAA-1111', '/lists' => 'Sarayat', '/rules' => 'winnersPerWeek'];
        foreach (['en', 'ar'] as $language) {
            foreach ($pages as $page => $has) {
                $this->as(1)->withSession(['local' => $language])->get("/admin/grow/spots$page")->assertOk()->assertSee($has, false)->assertDontSee('admin.sp_')->assertDontSee('admin.page_')->assertDontSee('panel.offer');
            }
        }
        $this->as(1)->withSession(['local' => 'en'])->get('/admin/grow/spots/places')->assertDontSee('Dr Paws'); // a clinic is not a Spot
        $this->get('/admin/grow/spots/places/4')->assertNotFound();
        $this->as(2)->get('/admin/grow/spots')->assertOk();
        $this->assertNotSame(200, $this->as(3)->get('/admin/grow/spots')->status());
        $this->send('places/1/turn', ['status' => 0]);
        $this->assertSame(1, (int) DB::table('places')->find(1)->is_active);
    }

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        foreach (['panel/spots' => '', 'panel/spotPrizes' => '/winners?show=open', 'panel/spotTools' => '/rules', 'places' => '/places', 'places/create' => '/places/new', 'places/7/edit' => '/places/7', 'places/7' => '/places/7', 'places/categories' => '/lists', 'places/zones/3/edit' => '/lists', 'places/leaderboard' => '',
            'places/leaderboard/votes' => '/votes', 'places/submissions/3' => '/ideas', 'places/banners' => '', 'places/offers/create' => '', 'places/prizes' => '/winners?show=open'] as $old => $new) {
            $this->get("/admin/$old")->assertRedirect("/admin/grow/spots$new");
        }
    }

    public function test_what_waits_shows_as_a_number_and_on_home(): void
    {
        $this->as(2);
        $this->assertSame(0, Frame::counts()['spots']);
        DB::table('place_vote_reports')->insert([['vote_id' => $this->review(1, 1), 'reporter_id' => 2], ['vote_id' => 1, 'reporter_id' => 3]]);
        DB::table('place_submissions')->insert(['user_id' => 1, 'title' => 'New', 'status' => 'pending']);
        $this->assertSame(2, Frame::counts()['spots']);
        $this->as(3);
        $this->assertSame(0, Frame::counts()['spots']);
    }

    // ------------------------------------------------------------------ places

    public function test_a_place_is_added_and_changed(): void
    {
        foreach ([['name_en' => ''], ['kind' => 2], ['area' => 9], ['latitude' => ''], ['latitude' => 95], ['website' => 'javascript:alert(1)'], ['phone' => 'call me'], ['cap' => 0]] as $wrong) {
            $this->send('places', $wrong + $this->place())->assertStatus(422)->assertJsonStructure(['message', 'field']);
        }
        $this->assertSame(4, DB::table('places')->count());
        $this->send('places', $this->place(['name_en' => '', 'name_ar' => 'النيل', 'website' => 'nile.example', 'image' => UploadedFile::fake()->image('a.png', 40, 40)]))->assertOk()->assertJsonPath('to', route('admin.grow.spots.place', 5));
        $place = Place::find(5);
        // Written in one language, readable in both; its cashier page works from the start.
        $this->assertSame(['ar' => 'النيل', 'en' => 'النيل'], $place->translations->pluck('title', 'locale')->sortKeys()->all());
        $this->assertSame(['https://nile.example', 32, true], [$place->website, strlen($place->redeem_token), $place->is_active]);
        Storage::disk('public')->assertExists("places/$place->raw_image");

        $before = $place->raw_image;
        $this->send('places/5', $this->place(['name_en' => 'Nile', 'name_ar' => '', 'area' => '', 'cap' => 80, 'image' => UploadedFile::fake()->image('b.png', 40, 40)]))->assertOk();
        $place = Place::find(5);
        $this->assertSame([['en' => 'Nile'], null, 80.0], [$place->translations->pluck('title', 'locale')->all(), $place->zone_id, (float) $place->prize_value_cap]);
        Storage::disk('public')->assertMissing("places/$before");
        $this->send('places/5/turn', ['status' => 0])->assertOk();
        $this->assertFalse(Place::find(5)->is_active);
        $token = Place::find(5)->redeem_token;
        $this->send('places/5/link')->assertOk();
        $this->assertNotSame($token, Place::find(5)->redeem_token);
    }

    public function test_pictures_come_and_go(): void
    {
        $this->send('places/1/pictures', ['picture' => UploadedFile::fake()->create('a.pdf', 10)])->assertStatus(422);
        $this->send('places/1/pictures', ['picture' => UploadedFile::fake()->image('a.png', 40, 40)])->assertOk();
        $file = DB::table('place_images')->value('image');
        Storage::disk('public')->assertExists("places/$file");
        $this->deleteJson('/admin/grow/spots/places/2/pictures/1')->assertNotFound(); // of another place
        $this->deleteJson('/admin/grow/spots/places/1/pictures/1')->assertOk();
        Storage::disk('public')->assertMissing("places/$file");
        foreach (range(1, 10) as $i) {
            DB::table('place_images')->insert(['place_id' => 1, 'image' => "$i.png"]);
        }
        $this->send('places/1/pictures', ['picture' => UploadedFile::fake()->image('a.png', 40, 40)])->assertStatus(422);
    }

    public function test_nothing_with_votes_or_winners_is_deleted(): void
    {
        $this->vote(1, [1]);
        DB::table('place_winners')->insert(['period' => '2026-W40', 'zone_id' => 2, 'place_id' => 2, 'votes_count' => 3]);
        $this->deleteJson('/admin/grow/spots/places/1')->assertStatus(422);
        $this->deleteJson('/admin/grow/spots/places/2')->assertStatus(422);
        $this->deleteJson('/admin/grow/spots/places/3')->assertOk();
        $this->assertSame([1, 2, 4], DB::table('places')->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->deleteJson('/admin/grow/spots/lists/kinds/1')->assertStatus(422);
        $this->deleteJson('/admin/grow/spots/lists/kinds/2')->assertNotFound(); // the kind of the clinics
        DB::table('places')->update(['zone_id' => 1]);
        $this->deleteJson('/admin/grow/spots/lists/areas/1')->assertStatus(422);
        $this->deleteJson('/admin/grow/spots/lists/areas/2')->assertStatus(422); // empty, but it has a winner
    }

    public function test_kinds_and_areas_have_both_names(): void
    {
        $this->send('lists/kinds', ['name_en' => ''])->assertStatus(422);
        $this->send('lists/kinds', ['name_en' => 'Parks', 'name_ar' => 'حدائق', 'place_in_line' => 5])->assertOk();
        $kind = DB::table('place_categories')->orderByDesc('id')->first();
        $this->assertSame(['Parks', 'حدائق', 5, 'spots', 1], [$kind->name, $kind->name_ar, (int) $kind->priority, $kind->surface, (int) $kind->is_active]);
        $this->send('lists/areas/1', ['name_en' => 'Old Degla', 'name_ar' => 'دجلة'])->assertOk();
        $area = DB::table('place_zones')->find(1);
        $this->assertSame(['Degla', 'Old Degla', 'دجلة'], [$area->name, $area->display_name, $area->display_name_ar]);
        $this->send('lists/areas/1/turn', ['status' => 0])->assertOk();
        $this->assertSame(0, (int) DB::table('place_zones')->find(1)->is_active);
        $this->deleteJson("/admin/grow/spots/lists/kinds/$kind->id")->assertOk();
        $this->send('lists/stores', ['name_en' => 'X'])->assertNotFound();
    }

    // ------------------------------------------------------------- what people say

    public function test_only_votes_of_the_running_week_change(): void
    {
        $this->vote(1, [1]);
        $this->vote(1, [1], RaceClock::lastClosedPeriod());
        $this->send('votes/1/count', ['status' => 0])->assertOk();
        $this->assertSame(1, (int) DB::table('place_votes')->find(1)->is_flagged);
        $this->send('votes/1/count', ['status' => 1])->assertOk();
        $this->assertSame(0, (int) DB::table('place_votes')->find(1)->is_flagged);
        $this->send('votes/2/count', ['status' => 0])->assertStatus(422);
    }

    public function test_a_reported_review_is_hidden_shown_or_deleted(): void
    {
        Storage::disk('public')->put('place_reviews/x.png', 'x');
        [$one, $two] = [$this->review(1, 1), $this->review(1, 2, ['image' => 'x.png', 'is_flagged' => 1])];
        foreach ([$one, $two] as $review) {
            DB::table('place_vote_reports')->insert(['vote_id' => $review, 'reporter_id' => 2, 'reason' => 'Spam']);
        }
        $this->send("reviews/$one/turn", ['status' => 0])->assertOk();
        $this->send("reviews/$two/turn", ['status' => 1])->assertOk();
        $this->assertSame([1, 0, 0], [(int) DB::table('place_reviews')->find($one)->is_flagged, (int) DB::table('place_reviews')->find($two)->is_flagged, DB::table('place_vote_reports')->count()]);
        $this->deleteJson("/admin/grow/spots/reviews/$two")->assertOk();
        Storage::disk('public')->assertMissing('place_reviews/x.png');
    }

    public function test_a_suggestion_becomes_a_place_once(): void
    {
        Storage::disk('public')->put('place_submissions/s.png', 'picture');
        DB::table('place_submissions')->insert(['id' => 7, 'user_id' => 1, 'title' => 'ركن هادئ', 'status' => 'pending', 'image' => 's.png', 'category_id' => 1]);
        $with = $this->place(['name_en' => '', 'name_ar' => 'ركن هادئ', 'idea' => 7]);
        $this->send('places', $with)->assertOk();
        $place = Place::find(5);
        Storage::disk('public')->assertExists("places/$place->raw_image"); // where the app looks for it
        $idea = DB::table('place_submissions')->find(7);
        $this->assertSame(['approved', 5], [$idea->status, (int) $idea->approved_place_id]);
        $this->assertSame([25], DB::table('xp_transactions')->where('xp_source', 'place_submission_approved')->pluck('xp_amount')->map(fn ($xp) => (int) $xp)->all());
        $this->send('places', $with)->assertStatus(422);
        $this->assertSame(5, DB::table('places')->count());
        $this->send('ideas/7/refuse')->assertStatus(422);

        DB::table('place_submissions')->insert(['id' => 8, 'user_id' => 1, 'title' => 'Twice', 'status' => 'pending']);
        $this->send('ideas/8/refuse', ['note' => 'We have it'])->assertOk();
        $this->assertSame(['rejected', 'We have it'], [DB::table('place_submissions')->find(8)->status, DB::table('place_submissions')->find(8)->admin_note]);
        $this->deleteJson('/admin/grow/spots/ideas/7')->assertOk();
        Storage::disk('public')->assertExists("places/$place->raw_image");
    }

    // ----------------------------------------------------------- winners, rules

    public function test_a_week_that_did_not_close_is_closed_once(): void
    {
        $last = RaceClock::lastClosedPeriod();
        $this->send('close')->assertStatus(422); // nobody voted
        $this->vote(1, [1, 2, 3], $last, true);
        $this->vote(2, [4, 5], $last);
        $this->assertTrue(SpotsDesk::unclosed());
        $this->send('close')->assertOk();
        $this->assertSame([2, 2], [(int) DB::table('place_winners')->whereNull('zone_id')->value('place_id'), (int) DB::table('place_winners')->whereNull('zone_id')->value('votes_count')]);
        $this->assertSame([4, 5], DB::table('place_prizes')->orderBy('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertFalse(SpotsDesk::unclosed());
        $this->send('close')->assertStatus(422);
    }

    public function test_before_its_launch_nothing_is_voted_closed_or_shown(): void
    {
        config(['placestovisit.open' => false]);
        $last = RaceClock::lastClosedPeriod();
        $this->vote(2, [4, 5], $last);
        $this->send('close')->assertStatus(422)->assertJsonPath('message', __('admin.sp_closed_now'));
        $this->assertSame([0, 0], [DB::table('place_winners')->count(), DB::table('place_prizes')->count()]);
        $this->assertSame('spots_closed', app(VotingService::class)->vote(1, 1)['code']);
        $this->assertSame(0, DB::table('place_votes')->where('period', RaceClock::period())->count());
        $this->get('/admin/grow/spots')->assertOk()->assertSee(__('admin.sp_closed_now'));
        $this->get('/admin/grow/spots/rules')->assertOk()->assertSee('name="open"', false);

        \Illuminate\Support\Facades\Queue::fake();
        config(['push_notification_service_file_content_conf' => ['value' => json_encode(['project_id' => 'test'])]]);
        $said = array_map(intval(...), array_diff_key(Settings::raceValues(), ['open' => 1]));
        $this->send('rules', ['open' => 1] + $said)->assertOk();
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendPushNotification::class, 2); // who asked to be told, in both languages
        $this->assertTrue(json_decode(DB::table('business_settings')->where('key', Settings::RACE_KEY)->value('value'), true)['open']);
    }

    public function test_a_place_never_gives_its_voucher_code_away(): void
    {
        $this->assertArrayNotHasKey('redeem_token', Place::find(1)->toArray());
    }

    public function test_a_voucher_is_used_once_and_only_in_time(): void
    {
        foreach ([1 => ['AAAA-1111', 1], 2 => ['BBBB-2222', -1]] as $id => [$code, $days]) {
            DB::table('place_prizes')->insert(['id' => $id, 'place_winner_id' => 1, 'place_id' => 1, 'user_id' => 1, 'period' => '2026-W40', 'code' => $code, 'status' => 'active', 'expires_at' => now()->addDays($days)]);
        }
        $this->send('vouchers/1/used')->assertOk();
        $this->send('vouchers/1/used')->assertStatus(422);
        $this->send('vouchers/2/used')->assertStatus(422);
        $this->assertSame(['redeemed', 'expired'], DB::table('place_prizes')->orderBy('id')->pluck('status')->all());
    }

    public function test_rules_have_sensible_limits(): void
    {
        $said = array_map(intval(...), array_diff_key(Settings::raceValues(), ['prizeEnabled' => 1]));
        foreach (['winnersPerWeek' => 0, 'validityDays' => 0, 'minVotes' => 0, 'xpVote' => -1, 'valueCap' => 'x'] as $key => $wrong) {
            $this->send('rules', [$key => $wrong] + $said)->assertStatus(422)->assertJsonPath('field', $key);
        }
        $this->assertNull(DB::table('business_settings')->where('key', Settings::RACE_KEY)->value('value'));
        $this->send('rules', ['winnersPerWeek' => 3] + $said)->assertOk();
        $kept = json_decode(DB::table('business_settings')->where('key', Settings::RACE_KEY)->value('value'), true);
        $this->assertSame([3, false], [$kept['winnersPerWeek'], $kept['prizeEnabled']]);
        $this->assertSame([], array_diff_key(Settings::RACE, $kept)); // every rule is on the page
    }
}
