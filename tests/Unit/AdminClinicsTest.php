<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\VetClinic;
use App\Services\AdminPanel\ClinicDesk;
use App\Services\AdminPanel\Frame;
use App\Services\AdminPanel\HomeDesk;
use App\Services\AdminPanel\MissedSearches;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use MatanYadaev\EloquentSpatial\AxisOrder;

/** Vet clinics, and what customers search for in vain, in the admin (AD-7 part 3). */
class AdminClinicsTest extends VendorApiTestCase
{
    private const TABLES_TOO = [
        'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status', 'conversations' => 'sender_id sender_type receiver_id receiver_type unread_message_count last_message_id resolved_at',
        'messages' => 'conversation_id message sender_id', 'contacts' => 'name seen', 'module_zone' => 'module_id zone_id', 'zones' => 'name display_name status coordinates', 'modules' => 'variant', 'users' => 'f_name l_name phone image', 'currencies' => 'currency_code currency_symbol',
        'translations' => 'translationable_type translationable_id locale key value', 'tags' => 'tag', 'item_tag' => 'item_id tag_id', 'store_documents' => 'store_id type status', 'orders' => 'order_status store_id zone_id module_id user_id is_guest order_type payment_method scheduled schedule_at',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // The package that looks up zones asks MySQL for its version; the test database is another one.
        class_exists(AxisOrder::class, false) || class_alias(ClinicLongitudeFirst::class, AxisOrder::class);
        foreach (self::TABLES_TOO as $table => $columns) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $columns) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        foreach (['2026_12_31_000002', '2026_10_02_000005', '2026_10_17_000001'] as $migration) {
            (require glob(database_path("migrations/{$migration}_*.php"))[0])->up();
        }
        DB::table('modules')->delete();
        DB::table('modules')->insert([['id' => 1, 'module_name' => 'Mart', 'module_type' => 'grocery', 'status' => 1], ['id' => 2, 'module_name' => 'Food', 'module_type' => 'food', 'status' => 1]]);
        DB::table('zones')->delete();
        DB::table('zones')->insert([['id' => 1, 'name' => 'Maadi', 'display_name' => 'Maadi', 'status' => 1, 'coordinates' => '31,32'], ['id' => 2, 'name' => 'Far', 'display_name' => 'Far', 'status' => 1, 'coordinates' => '32,33']]);
        // 1 owner, 2 stores only, 3 coupons only, 4 products in zone 2
        foreach ([1 => [null, null], 2 => [['store'], null], 3 => [['coupon'], null], 4 => [['item'], 2]] as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        DB::table('stores')->where('id', 1)->update(['module_id' => 1, 'zone_id' => 1, 'status' => 1, 'name' => 'Corner Shop']);
        DB::table('stores')->where('id', 2)->update(['module_id' => 1, 'zone_id' => 2, 'status' => 1, 'name' => 'Far Shop']);
        Http::fake(['*' => Http::response('')]);
        Storage::fake('public');
        $lite = DB::connection()->getPdo();
        $lite->sqliteCreateFunction('ST_AsText', fn ($shape) => $shape);
        $lite->sqliteCreateFunction('ST_GeomFromText', fn (...$shape) => $shape[0]);
        $lite->sqliteCreateFunction('ST_CONTAINS', function ($area, $point) {
            [$from, $to] = explode(',', $area);

            return (int) (preg_match('/POINT\s*\(([\d.\-]+)/', $point, $at) && $at[1] >= $from && $at[1] < $to);
        });
        $lite->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        Model::clearBootedModels();
        Cache::flush();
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
        return $this->postJson("/admin/stores/clinics$to", $with);
    }

    private function clinic(array $with = []): VetClinic
    {
        return VetClinic::create($with + ['name' => 'Paws', 'latitude' => 29.96, 'longitude' => 31.25, 'phone' => '01001234567', 'status' => 'approved', 'is_active' => true]);
    }

    private function form(array $with = []): array
    {
        return $with + ['name' => 'Nile Vets', 'name_ar' => 'عيادة النيل', 'latitude' => 29.96, 'longitude' => 31.25, 'phone' => '01001234567'];
    }

    private function week(array $with = []): array
    {
        return $with + array_fill_keys(VetClinic::DAYS, ['kind' => 'hours', 'open' => '10:00', 'close' => '22:00']);
    }

    /** So many people searched this. */
    private function searched(string $words, int $people, string $zones = ',1,', array $with = []): void
    {
        foreach (range(1, $people) as $who) {
            DB::table('customer_searches')->insert($with + ['who' => "who$who", 'words' => $words, 'zones' => $zones, 'module_id' => 1, 'store_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    // ------------------------------------------------------------ vet clinics

    public function test_a_clinic_is_added_and_the_app_gets_it(): void
    {
        $answer = $this->send('', $this->form(['website' => 'nile.example', 'species' => ['cat', 'dog'], 'services' => ['surgery', 'lab'], 'service_prices' => ['surgery' => 500, 'dental' => 90],
            'vets' => [['name' => 'Mona', 'role' => 'Surgery', 'years' => 8], ['name' => '']], 'week' => $this->week(['friday' => ['kind' => 'closed'], 'saturday' => ['kind' => 'all']]), 'logo' => UploadedFile::fake()->image('l.png', 200, 200)]))->assertOk();
        $clinic = VetClinic::sole();
        $this->assertSame(route('admin.stores.clinics.show', $clinic->id), $answer->json('to'));
        $this->assertSame(['approved', true, 'https://nile.example', ['cat', 'dog'], ['surgery' => 500], [['name' => 'Mona', 'role' => 'Surgery', 'years' => 8]]], [$clinic->status, $clinic->is_active, $clinic->website, $clinic->species, $clinic->service_prices, $clinic->vets]);
        $this->assertSame(['all', 'closed', ['10:00', '22:00']], [ClinicDesk::week($clinic)['saturday'], ClinicDesk::week($clinic)['friday'], ClinicDesk::week($clinic)['monday']]);
        $this->assertStringStartsWith('vet-clinic/', $clinic->logo);
        $this->assertTrue(VetClinic::active()->whereKey($clinic->id)->exists());
        $this->get("/admin/stores/clinics/$clinic->id")->assertOk()->assertSee('Nile Vets')->assertSee('value="500"', false)->assertDontSee('admin.vc_');
    }

    public function test_one_language_is_enough_and_an_arabic_name_is_used_for_both(): void
    {
        $this->send('', $this->form(['name' => '']))->assertOk();
        $this->assertSame('عيادة النيل', VetClinic::sole()->name);
        $this->send('', $this->form(['name' => '', 'name_ar' => '']))->assertStatus(422)->assertJsonPath('field', 'name');
    }

    public function test_the_form_says_what_is_wrong_and_where(): void
    {
        foreach ([
            [['latitude' => ''], 'latitude'], [['phone' => 'call us'], 'phone'], [['website' => 'javascript:alert(1)'], 'website'], [['service_prices' => ['lab' => 'much']], 'service_prices[lab]'], [['vets' => [['name' => 'A', 'years' => 200]]], 'vets[0][years]'],
            [['week' => $this->week(['monday' => ['kind' => 'hours', 'open' => '10:00', 'close' => '']])], 'week[monday][open]'], [['week' => $this->week(['tuesday' => ['kind' => '']])], 'week[tuesday][kind]'], [['species' => ['dragon']], 'species[0]'],
        ] as [$with, $field]) {
            $answer = $this->send('', $this->form($with))->assertStatus(422)->assertJsonPath('field', $field);
            $this->assertStringNotContainsString('admin.', $answer->json('message'));
        }
        $this->assertSame(0, VetClinic::count());
    }

    public function test_without_hours_the_app_does_not_guess(): void
    {
        $this->send('', $this->form(['week' => array_fill_keys(VetClinic::DAYS, ['kind' => ''])]))->assertOk();
        $this->assertNull(VetClinic::sole()->opening_hours);
        $this->assertNull(VetClinic::sole()->isOpenNow());
    }

    public function test_a_new_logo_takes_the_old_file_away_but_never_one_of_spots(): void
    {
        Storage::disk('public')->put('vet-clinic/old.png', 'x');
        Storage::disk('public')->put('places/shared.png', 'x');
        $clinic = $this->clinic(['logo' => 'vet-clinic/old.png', 'cover' => 'places/shared.png']);
        $this->send("/$clinic->id", $this->form(['logo' => UploadedFile::fake()->image('l.png'), 'cover' => UploadedFile::fake()->image('c.png')]))->assertOk();
        Storage::disk('public')->assertMissing('vet-clinic/old.png');
        Storage::disk('public')->assertExists('places/shared.png');
        $logo = $clinic->fresh()->logo;
        $this->send("/$clinic->id", $this->form())->assertOk();
        $this->assertSame($logo, $clinic->fresh()->logo); // saving without a picture keeps it
        $this->deleteJson("/admin/stores/clinics/$clinic->id")->assertOk();
        Storage::disk('public')->assertMissing($logo);
        $this->assertSame(0, VetClinic::count());
    }

    public function test_an_application_is_answered_once(): void
    {
        $clinic = $this->clinic(['status' => 'pending', 'is_active' => false, 'contact_name' => 'Dr Omar', 'contact_phone' => '01112223334', 'license_number' => 'L-77']);
        $this->get('/admin/stores/clinics/applications')->assertOk()->assertSee('Dr Omar')->assertSee('wa.me/201112223334')->assertSee('L-77')->assertDontSee('admin.vc_');
        $this->get('/admin/stores/clinics')->assertOk()->assertDontSee('<b dir="auto">Paws</b>', false);
        // Correcting it does not put it in the app, and neither does the switch.
        $this->send("/$clinic->id", $this->form())->assertOk();
        $this->send("/$clinic->id/turn", ['status' => 1])->assertNotFound();
        $this->assertSame(['pending', false], [$clinic->fresh()->status, $clinic->fresh()->is_active]);

        $this->send("/$clinic->id/decide", ['yes' => 0, 'note' => 'Not reachable'])->assertOk();
        $this->assertSame(['rejected', 'Not reachable'], [$clinic->fresh()->status, $clinic->fresh()->review_note]);
        $this->send("/$clinic->id/decide", ['yes' => 0])->assertStatus(422);
        $this->get('/admin/stores/clinics/applications?show=refused')->assertOk()->assertSee('Not reachable');
        $this->send("/$clinic->id/decide", ['yes' => 1])->assertOk();
        $this->assertTrue(VetClinic::active()->whereKey($clinic->id)->exists());
        $this->send("/$clinic->id/decide", ['yes' => 0])->assertStatus(422);
        $this->assertTrue($clinic->fresh()->is_active);
    }

    public function test_an_application_says_what_to_look_at(): void
    {
        $this->clinic();
        $tones = fn (array $with) => array_column(ClinicDesk::look($this->clinic($with + ['status' => 'pending'])), 1);
        $this->assertContains(__('admin.vc_look_twin', ['name' => 'Paws']), $tones(['name' => 'Other']));
        $this->assertContains(__('admin.vc_look_zone'), $tones(['name' => 'Alex', 'phone' => '031', 'longitude' => 29.9]));
        $this->assertContains(__('admin.vc_look_phone'), $tones(['name' => 'Quiet', 'phone' => null]));
        $this->assertSame([], $tones(['name' => 'Good', 'phone' => '0222', 'logo' => 'vet-clinic/a.png', 'opening_hours' => ClinicDesk::hours($this->week())]));
    }

    public function test_the_list_finds_and_filters(): void
    {
        $this->clinic(['name' => 'Alpha', 'species' => ['cat'], 'services' => ['lab']]);
        $this->clinic(['name' => 'Beta', 'name_ar' => 'بيتا', 'species' => ['dog'], 'is_active' => false]);
        foreach (['' => ['Alpha', 'Beta'], '?show=off' => ['Beta'], '?pet=cat' => ['Alpha'], '?service=lab' => ['Alpha'], '?q=' . urlencode('بيتا') => ['Beta'], '?q=%25' => [], '?pet[]=x&q[]=y' => ['Alpha', 'Beta']] as $query => $names) {
            $page = $this->get("/admin/stores/clinics$query")->assertOk();
            foreach (['Alpha', 'Beta'] as $name) {
                in_array($name, $names, true) ? $page->assertSee("<b dir=\"auto\">$name</b>", false) : $page->assertDontSee("<b dir=\"auto\">$name</b>", false);
            }
        }
    }

    public function test_the_public_form_still_works_and_keeps_only_real_days(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
        $ask = $this->form(['species' => ['cat'], 'contact_name' => 'Omar', 'contact_phone' => '01112223334', 'agree' => 1, 'service_prices' => ['lab' => 5], 'opening_hours' => ['monday' => ['open' => '09:00', 'close' => '17:00', 'closed' => '', 'x' => 'y'], 'friday' => ['closed' => '1'], 'someday' => ['open' => '09:00']]]);
        $this->post('/vets/apply', $ask)->assertRedirect(route('vet-clinic.thanks'));
        $clinic = VetClinic::sole();
        $this->assertSame(['pending', false, null], [$clinic->status, $clinic->is_active, $clinic->service_prices]);
        $this->assertSame(['open' => '09:00', 'close' => '17:00', 'closed' => ''], $clinic->opening_hours['monday']);
        $this->assertArrayNotHasKey('someday', $clinic->opening_hours);
        $this->assertSame('closed', ClinicDesk::week($clinic)['friday']);
        $this->post('/vets/apply', ['website' => 'javascript://x'] + $ask)->assertSessionHasErrors('website');
        $this->assertSame(1, VetClinic::count());
    }

    public function test_waiting_clinics_are_counted_in_the_menu_and_on_home(): void
    {
        $this->clinic(['status' => 'pending', 'is_active' => false]);
        $this->as(2);
        $this->assertSame(1, Frame::counts()['clinics']);
        $line = (fn () => $this->clinics())->call(new HomeDesk());
        $this->assertSame(trans_choice('admin.need_clinics', 1), $line['title']);
        $this->as(3);
        $this->assertSame(0, Frame::counts()['clinics']);
    }

    // ---------------------------------------------------- searched for in vain

    public function test_only_what_no_store_near_them_sells_is_missing(): void
    {
        DB::table('items')->insert(['id' => 901, 'name' => 'Fresh milk', 'store_id' => 1, 'status' => 1]);
        DB::table('items')->insert(['id' => 902, 'name' => 'Granola', 'store_id' => 1, 'status' => 0]);
        DB::table('items')->insert(['id' => 903, 'name' => 'Tofu', 'store_id' => 2, 'status' => 1]);
        $this->searched('oat milk', 4);
        $this->searched('fresh milk', 9); // sold
        $this->searched('granola', 3); // only hidden
        $this->searched('tofu', 5); // sold, but not in this area
        $this->searched('corner shop', 6); // a store
        $this->searched('kombucha', 2); // too few
        $this->searched('old wish', 5, with: ['updated_at' => now()->subDays(8)]);
        $this->searched('in one store', 5, with: ['store_id' => 1]);
        $rows = MissedSearches::rows();
        $this->assertSame([['tofu', 5], ['oat milk', 4], ['granola', 3]], array_map(fn ($row) => [$row['words'], $row['people']], $rows));
        $this->assertSame(['Maadi', 1], [$rows[0]['zone'], $rows[0]['stores']]);
        $this->get('/admin/grow/searches')->assertOk()->assertSee('oat milk')->assertDontSee('corner shop')->assertDontSee('admin.ms_');
    }

    public function test_hidden_words_stay_away_until_they_are_shown_again(): void
    {
        $this->searched('chiken', 3);
        $this->assertCount(1, MissedSearches::rows());
        $this->postJson('/admin/grow/searches', ['words' => 'chiken', 'hide' => 1])->assertOk();
        $this->assertSame([], MissedSearches::rows());
        $this->get('/admin/grow/searches?show=hidden')->assertOk()->assertSee('chiken');
        $this->postJson('/admin/grow/searches', ['words' => 'chiken', 'hide' => 0])->assertOk();
        $this->assertCount(1, MissedSearches::rows());
    }

    public function test_home_says_the_most_wanted_and_does_not_wait_for_it(): void
    {
        $this->searched('oat milk', 3);
        $line = fn () => (fn () => $this->searches())->call(new HomeDesk());
        $this->assertNull($line());
        $this->app->terminate(); // counted after the page went out
        $this->assertStringContainsString('oat milk', $line()['title']);
        $this->searched('tahini', 6);
        $this->travel(61)->minutes();
        $this->assertStringContainsString('oat milk', $line()['title']); // the old count, at once
        $this->app->terminate();
        $this->assertStringContainsString('tahini', $line()['title']);
        $this->as(4); // works in another area
        $this->assertNull($line());
        $this->assertSame([], MissedSearches::rows());
    }

    // ------------------------------------------------------------- everything

    public function test_who_may_not_do_it_gets_nothing(): void
    {
        $clinic = $this->clinic();
        $this->as(3);
        foreach (['/admin/stores/clinics', '/admin/stores/clinics/applications', "/admin/stores/clinics/$clinic->id", '/admin/grow/searches'] as $page) {
            $this->assertNotSame(200, $this->get($page)->status(), $page);
        }
        $this->send("/$clinic->id/turn", ['status' => 0])->assertForbidden();
        $this->deleteJson("/admin/stores/clinics/$clinic->id")->assertForbidden();
        $this->postJson('/admin/grow/searches', ['words' => 'x', 'hide' => 1])->assertForbidden();
        $this->assertTrue($clinic->fresh()->is_active);
        $this->as(2);
        foreach (['/admin/stores/clinics', '/admin/stores/clinics/new', '/admin/grow/searches'] as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        foreach (['' => '', '/create' => '/new', '/7' => '/7', '/7/edit' => '/7'] as $before => $now) {
            $this->get("/admin/vet-clinics$before")->assertRedirect("/admin/stores/clinics$now");
        }
    }

    public function test_every_page_speaks_arabic(): void
    {
        $clinic = $this->clinic(['name_ar' => 'باوز', 'services' => VetClinic::SERVICES, 'species' => VetClinic::SPECIES, 'opening_hours' => ClinicDesk::hours($this->week())]);
        $this->clinic(['status' => 'pending', 'contact_name' => 'Omar', 'vets' => [['name' => 'Mona', 'role' => null, 'years' => 3]]]);
        $this->searched('حليب الشوفان', 3);
        foreach (['stores/clinics', 'stores/clinics/new', "stores/clinics/$clinic->id", 'stores/clinics/applications', 'stores/clinics/applications?show=refused', 'grow/searches', 'grow/searches?show=hidden'] as $page) {
            $this->withSession(['local' => 'ar'])->get("/admin/$page")->assertOk()->assertDontSee('admin.vc_')->assertDontSee('admin.ms_')->assertDontSee('messages.clinic')->assertDontSee('panel.hours');
        }
    }
}

class ClinicLongitudeFirst
{
    public function supported(): bool
    {
        return false;
    }
}
