<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\SurgePrice;
use App\Models\Zone;
use App\Services\AdminPanel\FeeRises;
use App\Services\AdminPanel\ZoneDesk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use MatanYadaev\EloquentSpatial\AxisOrder;
use MatanYadaev\EloquentSpatial\Objects\Polygon;

/** Zones: borders, fees and the times at which delivery costs more (AD-8 part 3). */
class AdminZonesTest extends VendorApiTestCase
{
    private const SQUARE = [[30.0, 31.0], [30.0, 32.0], [31.0, 32.0], [31.0, 31.0]];

    protected function setUp(): void
    {
        parent::setUp();
        class_exists(AxisOrder::class, false) || class_alias(ZonesLongitudeFirst::class, AxisOrder::class);
        foreach ([
            'admins' => 'f_name l_name email phone password image role_id zone_id remember_token login_remember_token is_logged_in', 'admin_roles' => 'name modules status',
            'zones' => 'name display_name coordinates status cash_on_delivery digital_payment offline_payment store_wise_topic customer_wise_topic deliveryman_wise_topic dispatch_mode increased_delivery_fee increased_delivery_fee_status increase_delivery_charge_message',
            'module_zone' => 'module_id zone_id delivery_charge_type fixed_shipping_charge per_km_shipping_charge minimum_shipping_charge maximum_shipping_charge maximum_cod_order_amount',
            'delivery_men' => 'zone_id store_id status application_status', 'orders' => 'zone_id order_status', 'stores' => 'latitude longitude zone_id status module_id', 'modules' => 'module_type module_name status',
            'currencies' => 'currency_code currency_symbol',
        ] as $table => $names) {
            Schema::hasTable($table) || Schema::create($table, fn ($t) => [$t->id(), $t->timestamps()]);
            foreach (explode(' ', $names) as $column) {
                Schema::hasColumn($table, $column) || Schema::table($table, fn ($t) => $t->string($column)->nullable());
            }
        }
        foreach (['surge_prices' => '2025_07_13_185456_create_surge_prices_table', 'surge_price_dates' => '2025_07_13_192359_create_surge_price_dates_table', 'setting_changes' => '2027_01_08_000001_create_setting_changes_table'] as $table => $file) {
            Schema::hasTable($table) || (require database_path("migrations/$file.php"))->up();
        }
        foreach (glob(database_path('migrations/*zone_requests*.php')) as $file) {
            Schema::hasTable('zone_requests') || (require $file)->up();
        }
        DB::table('modules')->insertOrIgnore([['id' => 7, 'module_name' => 'Food', 'module_type' => 'food', 'status' => 1], ['id' => 8, 'module_name' => 'Spots', 'module_type' => 'places', 'status' => 1]]);
        foreach ([1 => [null, null], 2 => [['zone'], null], 3 => [['order'], null], 4 => [['zone'], 1]] as $id => [$modules, $zone]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role$id", 'modules' => $modules ? json_encode($modules) : null, 'status' => 1]);
            DB::table('admins')->insert(['id' => $id, 'f_name' => "Admin$id", 'email' => "a$id@x.test", 'password' => 'x', 'role_id' => $id, 'zone_id' => $zone, 'is_logged_in' => 1]);
        }
        Http::fake(['*' => Http::response('')]);
        $shape = fn ($wkt, ...$more) => str_starts_with($wkt, 'POLYGON') ? Polygon::fromWkt($wkt)->toWkb() : $wkt;
        $lite = DB::connection()->getPdo();
        $lite->sqliteCreateFunction('ST_GeomFromText', $shape);
        $lite->sqliteCreateFunction('ST_AsText', fn ($kept) => $kept);
        Cache::flush();
        Model::clearBootedModels();
        $this->as(2);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        Model::clearBootedModels();
        parent::tearDown();
    }

    private function as(int $id): void
    {
        auth('admin')->forgetUser();
        $this->actingAs(Admin::withoutGlobalScopes()->find($id), 'admin')->withHeaders(['Sec-Fetch-Site' => 'same-origin']);
        Model::clearBootedModels();
    }

    private function zone(array $with = [], string $to = '')
    {
        return $this->postJson("/admin/zones$to", $with + [
            'name_en' => 'Maadi', 'name_ar' => 'المعادي', 'shown_en' => '', 'shown_ar' => '', 'area' => json_encode(self::SQUARE), 'cash_on_delivery' => '1',
            'kinds' => [7 => ['on' => '1', 'type' => 'distance', 'km' => '5', 'least' => '20', 'most' => '60', 'cash' => ''], 8 => ['on' => '1']],
        ]);
    }

    private function made(): Zone
    {
        $this->zone()->assertOk();

        return Zone::withoutGlobalScopes()->latest('id')->first();
    }

    private function rise(Zone $zone, array $with = [], string $to = '')
    {
        return $this->postJson("/admin/zones/$zone->id/rises$to", $with + ['type' => 'percent', 'price' => '20', 'kinds' => ['7'], 'when' => 'weekly', 'days' => ['Friday'], 'start' => '18:00', 'end' => '23:00', 'title_en' => 'Friday']);
    }

    /** What an order pays on top, asked at this time on the wall. */
    private function paid(Zone $zone, string $at, int $module = 7): float
    {
        return (float) (FeeRises::at($zone->id, $module, Carbon::parse($at, 'Africa/Cairo'))?->price ?? 0);
    }

    public function test_a_new_zone_starts_closed_with_its_border_fees_and_channels(): void
    {
        $zone = $this->made();
        $this->assertSame([0, 'Maadi', "zone_{$zone->id}_store", "zone_{$zone->id}_customer", "zone_{$zone->id}_delivery_man"], [(int) $zone->status, $zone->getRawOriginal('name'), $zone->store_wise_topic, $zone->customer_wise_topic, $zone->deliveryman_wise_topic]);
        $this->assertSame(self::SQUARE, ZoneDesk::corners($zone));
        $fees = DB::table('module_zone')->where('zone_id', $zone->id)->where('module_id', 7)->first();
        $this->assertSame(['distance', 5.0, 20.0, 60.0, null], [$fees->delivery_charge_type, (float) $fees->per_km_shipping_charge, (float) $fees->minimum_shipping_charge, (float) $fees->maximum_shipping_charge, $fees->maximum_cod_order_amount]);
        $this->assertSame(2, DB::table('module_zone')->where('zone_id', $zone->id)->count());
        app()->setLocale('ar');
        $this->assertSame('المعادي', ZoneDesk::name(Zone::withoutGlobalScope(\App\Scopes\ZoneScope::class)->find($zone->id)));
        $this->getJson("/admin/zone/get-coordinates/$zone->id")->assertOk()->assertJsonPath('center', ['lat' => 30.5, 'lng' => 31.5])->assertJsonCount(5, 'coordinates');
    }

    public function test_what_is_wrong_is_said_and_nothing_is_kept(): void
    {
        $many = Zone::withoutGlobalScopes()->count();
        $food = fn ($with) => ['kinds' => [7 => $with + ['on' => '1', 'type' => 'distance', 'km' => '5', 'least' => '20', 'most' => '', 'cash' => '']]];
        foreach ([
            'name_en' => ['name_en' => '', 'name_ar' => ''], 'area' => ['area' => '[[30,31],[30,32]]'], 'cash_on_delivery' => ['cash_on_delivery' => '0'], 'kinds' => ['kinds' => []],
            'kinds[7][km]' => $food(['km' => 'x']), 'kinds[7][least]' => $food(['least' => '']), 'kinds[7][most]' => $food(['most' => '10']), 'kinds[7][cash]' => $food(['cash' => '-1']), 'kinds[7][fixed]' => $food(['type' => 'fixed', 'fixed' => '']),
        ] as $field => $with) {
            $this->zone($with)->assertStatus(422)->assertJsonPath('field', $field);
        }
        $this->zone(['area' => json_encode([[30, 31], [31, 32], [30, 32], [31, 31]])])->assertStatus(422); // lines that cross
        $this->zone(['area' => json_encode([[30, 31], [30, 32], [30, 33]])])->assertStatus(422); // no area
        $this->assertSame($many, Zone::withoutGlobalScopes()->count());
        $this->made();
        $this->zone()->assertStatus(422)->assertJsonPath('field', 'name_en'); // twice
    }

    public function test_a_change_is_kept_with_who_and_what_and_the_page_shows_it(): void
    {
        $zone = $this->made();
        $moved = self::SQUARE;
        $moved[0] = [29.9, 31.0];
        $this->zone(['area' => json_encode($moved), 'digital_payment' => '1', 'kinds' => [7 => ['on' => '1', 'type' => 'fixed', 'fixed' => '25', 'cash' => '900']]], "/$zone->id")->assertOk();
        $this->assertSame([$moved, ['fixed']], [ZoneDesk::corners(Zone::withoutGlobalScopes()->find($zone->id)), DB::table('module_zone')->where('zone_id', $zone->id)->pluck('delivery_charge_type')->all()]);
        $said = DB::table('setting_changes')->where('key', "zone_$zone->id")->latest('id')->first();
        $this->assertSame(2, (int) $said->admin_id);
        $this->assertStringContainsString('25', $said->new);
        $this->assertStringNotContainsString('#', $said->new);
        $this->get("/admin/zones/$zone->id")->assertOk()->assertSee('Maadi')->assertSee($said->new);
        $this->get('/admin/zones')->assertOk()->assertSee('Maadi');
        $this->get('/admin/zones/new')->assertOk();
        $this->get('/admin/zones/requests')->assertOk();
        $this->get('/admin/zones/file')->assertOk();
    }

    public function test_a_store_outside_the_border_is_counted(): void
    {
        $zone = $this->made();
        DB::table('stores')->where('id', 1)->update(['zone_id' => $zone->id, 'status' => 1, 'latitude' => '30.5', 'longitude' => '31.5']);
        $this->assertSame(0, ZoneDesk::outside($zone));
        DB::table('stores')->where('id', 1)->update(['longitude' => '33']);
        $this->assertSame(1, ZoneDesk::outside($zone));
        $this->deleteJson("/admin/zones/$zone->id")->assertStatus(422); // it has a store
        DB::table('stores')->where('id', 1)->update(['zone_id' => 1]);
        $this->deleteJson("/admin/zones/$zone->id")->assertOk();
        $this->assertSame([0, 0], [DB::table('zones')->where('id', $zone->id)->count(), DB::table('module_zone')->where('zone_id', $zone->id)->count()]);
    }

    public function test_a_zone_opens_when_it_is_ready(): void
    {
        $zone = $this->made();
        DB::table('module_zone')->where('zone_id', $zone->id)->delete();
        $this->postJson("/admin/zones/$zone->id/turn", ['status' => 1])->assertStatus(422);
        DB::table('module_zone')->insert(['zone_id' => $zone->id, 'module_id' => 7, 'delivery_charge_type' => 'fixed']);
        $this->postJson("/admin/zones/$zone->id/turn", ['status' => 1])->assertOk();
        $this->assertSame(1, (int) DB::table('zones')->where('id', $zone->id)->value('status'));
        $this->postJson("/admin/zones/$zone->id/turn", ['status' => 0])->assertOk();
        $this->assertSame(0, (int) DB::table('zones')->where('id', $zone->id)->value('status'));
    }

    public function test_a_weekly_rise_counts_on_its_day_and_past_midnight(): void
    {
        $zone = $this->made();
        $this->rise($zone, ['start' => '20:00', 'end' => '02:00'])->assertOk();
        // 1 January 2027 is a Friday.
        $this->assertSame([0.0, 20.0, 20.0, 0.0, 0.0], [$this->paid($zone, '2027-01-01 19:59'), $this->paid($zone, '2027-01-01 20:00'), $this->paid($zone, '2027-01-02 01:30'), $this->paid($zone, '2027-01-02 02:01'), $this->paid($zone, '2027-01-02 21:00')]);
        $this->assertSame(0.0, $this->paid($zone, '2027-01-01 21:00', 8)); // another kind
        $this->postJson("/admin/zones/$zone->id/rises/" . SurgePrice::first()->id . '/turn', ['status' => 0])->assertOk();
        $this->assertSame(0.0, $this->paid($zone, '2027-01-01 21:00'));
    }

    public function test_a_rise_between_dates_and_one_for_now_end_by_themselves(): void
    {
        $zone = $this->made();
        $this->travelTo(Carbon::parse('2027-01-04 23:10', 'Africa/Cairo'));
        $this->rise($zone, ['when' => 'dates', 'from' => '2027-01-05', 'until' => '2027-01-08', 'days' => FeeRises::DAYS, 'start' => '10:00', 'end' => '12:00', 'type' => 'amount', 'price' => '7.5'])->assertOk();
        $this->assertSame([0.0, 7.5, 7.5, 0.0], [$this->paid($zone, '2027-01-04 11:00'), $this->paid($zone, '2027-01-05 11:00'), $this->paid($zone, '2027-01-08 11:00'), $this->paid($zone, '2027-01-09 11:00')]);
        $this->rise($zone, ['when' => 'now', 'hours' => '2', 'price' => '30'])->assertOk();
        $rise = SurgePrice::latest('id')->first();
        $this->assertSame(['now', 30.0, 30.0, 0.0], [FeeRises::state($rise), $this->paid($zone, '2027-01-04 23:30'), $this->paid($zone, '2027-01-05 01:00'), $this->paid($zone, '2027-01-05 01:11')]);
        $this->get('/admin/zones')->assertOk()->assertSee('+30%');
        $this->travelTo(Carbon::parse('2027-01-05 01:11', 'Africa/Cairo'));
        $this->assertSame('over', FeeRises::state($rise));
    }

    public function test_two_rises_never_meet_for_the_same_stores(): void
    {
        $zone = $this->made();
        $this->rise($zone, ['start' => '20:00', 'end' => '02:00'])->assertOk();
        $this->rise($zone, ['days' => ['Saturday'], 'start' => '01:00', 'end' => '03:00'])->assertStatus(422);
        $this->rise($zone, ['days' => ['Saturday'], 'start' => '02:00', 'end' => '03:00'])->assertOk();
        $first = SurgePrice::orderBy('id')->first();
        $this->rise($zone, ['start' => '20:00', 'end' => '02:30'], "/$first->id")->assertStatus(422);
        $this->rise($zone, ['start' => '19:00', 'end' => '02:00', 'price' => '40', 'note_ar' => 'زحمة'], "/$first->id")->assertOk();
        $this->assertSame([40.0, 1], [$this->paid($zone, '2027-01-01 19:30'), (int) $first->fresh()->customer_note_status]);
        foreach (['price' => ['price' => '101'], 'kinds' => ['kinds' => ['8']], 'days' => ['days' => []], 'title_en' => ['title_en' => ''], 'start' => ['start' => '23:00'], 'from' => ['when' => 'dates', 'from' => '2027-02-02', 'until' => '2027-02-01'], 'hours' => ['when' => 'now', 'hours' => '9']] as $field => $with) {
            $this->rise($zone, $with)->assertStatus(422)->assertJsonPath('field', $field);
        }
        $this->deleteJson("/admin/zones/$zone->id/rises/$first->id")->assertOk();
        $this->assertSame(0.0, $this->paid($zone, '2027-01-01 19:30'));
    }

    public function test_an_order_pays_what_the_app_was_told(): void
    {
        $zone = $this->made();
        $this->travelTo(Carbon::parse('2027-01-01 18:30', 'Africa/Cairo'));
        $this->rise($zone)->assertOk();
        $order = new class { use \App\Traits\PlaceNewOrder; };
        $ask = fn () => (fn ($zone, $at) => $this->getSurgePriceValue($zone, 7, $at))->call($order, $zone->id, '2027-01-01 18:30:00');
        $this->assertSame([20.0, 'percent', 'Friday'], [(float) $ask()['price'], $ask()['price_type'], $ask()['title']]);
    }

    public function test_who_may_do_what(): void
    {
        $zone = $this->made();
        $this->as(3);
        $this->getJson('/admin/zones')->assertStatus(403);
        $this->zone()->assertStatus(403);
        $this->as(4); // a person of one zone does not decide about zones, not even their own
        foreach (['/admin/zones', "/admin/zones/$zone->id", '/admin/zones/new', '/admin/zones/requests'] as $page) {
            $this->getJson($page)->assertStatus(403);
        }
        $this->rise($zone)->assertStatus(403);
    }

    public function test_old_addresses_lead_to_the_new_pages(): void
    {
        foreach (['panel/zones' => '', 'business-settings/zone' => '', 'business-settings/zone/edit/3' => '/3', 'business-settings/zone/surge-price/3' => '/3', 'business-settings/zone/requests' => '/requests', 'business-settings/zone/go-module-setup' => ''] as $old => $new) {
            $this->get("/admin/$old")->assertRedirect("/admin/zones$new");
        }
    }
}

/** The package asks MySQL for its version; the test database is another one. */
class ZonesLongitudeFirst
{
    public function supported(): bool
    {
        return true;
    }
}
