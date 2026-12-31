<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\SurgePrice;
use App\Models\Zone;
use App\Models\ZoneRequest;
use App\Services\AdminPanel\FeeRises;
use App\Services\AdminPanel\SettingsBook;
use App\Services\AdminPanel\ZoneDesk;
use App\Services\DispatchService;
use App\Services\SheetDownload;
use App\Services\ZoneLaunchNotifier;
use App\Support\AppClock;
use App\Support\StoreWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Zones: where Waddy delivers, what it costs, and when it costs more (AD-8). A person of one zone never opens these pages (Helpers::module_permission_check). */
class ZoneDeskController extends Controller
{
    private const TEXTS = ['name' => ['name_en', 'name_ar'], 'display_name' => ['shown_en', 'shown_ar']];

    public function index()
    {
        $zones = ZoneDesk::all();

        return view('admin-views.zones.list', [
            'zones' => $zones, 'counts' => ZoneDesk::counts(), 'areas' => self::areas($zones), 'open' => self::open(),
            'rises' => $zones->mapWithKeys(fn ($zone) => [$zone->id => FeeRises::of($zone->id)->filter(fn ($rise) => FeeRises::state($rise) === 'now')->values()]),
        ]);
    }

    public function file(Request $request)
    {
        $counts = ZoneDesk::counts();
        $heads = [__('admin.zn_number'), __('admin.word_name'), __('admin.col_state'), __('admin.zn_stores'), __('admin.zn_riders'), __('admin.zn_orders'), __('admin.zn_pay'), __('admin.zn_fees')];
        $rows = ZoneDesk::all()->map(fn ($zone) => [
            $zone->id, ZoneDesk::name($zone), __($zone->status ? 'admin.zn_is_open' : 'admin.zn_is_closed'), (int) ($counts['stores'][$zone->id] ?? 0), (int) ($counts['riders'][$zone->id] ?? 0), (int) ($counts['orders'][$zone->id] ?? 0),
            implode(', ', array_map(fn ($way) => __("admin.zn_$way"), array_filter(ZoneDesk::PAYMENTS, fn ($way) => $zone->$way))),
            $zone->modules->reject(fn ($kind) => in_array($kind->module_type, ZoneDesk::NO_FEES, true))->map(fn ($kind) => $kind->module_name . ': ' . ZoneDesk::fee($kind->pivot))->implode(' | '),
        ]);

        return SheetDownload::make('zones-' . AppClock::now()->toDateString() . ($request->query('as') === 'csv' ? '.csv' : '.xlsx'), $heads, $rows);
    }

    public function create()
    {

        return $this->form(new Zone(['status' => 0, 'cash_on_delivery' => 1]));
    }

    public function show($zone)
    {
        return $this->form(self::one($zone));
    }

    private function form(Zone $zone)
    {
        return view('admin-views.zones.zone', [
            'zone' => $zone, 'kinds' => ZoneDesk::kinds($zone), 'has' => $zone->exists ? $zone->modules->keyBy('id') : collect(), 'stores' => $zone->exists ? ZoneDesk::storesOf($zone) : [],
            'texts' => array_merge(...array_map(fn ($field) => array_combine(self::TEXTS[$field], $zone->exists ? array_values(StoreWords::written($zone, $field)) : ['', '']), array_keys(self::TEXTS))),
            'corners' => ZoneDesk::corners($zone), 'areas' => self::areas(Zone::withoutGlobalScope(\App\Scopes\ZoneScope::class)->where('status', 1)->when($zone->id, fn ($q) => $q->where('id', '!=', $zone->id))->get()),
            'open' => self::open(), 'freelance' => !DispatchService::employeeModel(), 'mode' => in_array($zone->dispatch_mode, ZoneDesk::MODES, true) ? $zone->dispatch_mode : 'waves',
            'rises' => $zone->exists ? FeeRises::of($zone->id) : collect(), 'history' => $zone->exists ? SettingsBook::notes("zone_$zone->id") : collect(), 'outside' => $zone->exists ? ZoneDesk::outside($zone) : 0,
        ]);
    }

    /** Saves the whole page of a zone, or makes a new one. A new one starts closed. */
    public function save(Request $request, $zone = null): JsonResponse
    {
        $zone = $zone ? self::one($zone) : new Zone(['status' => 0]);
        $texts = [];
        foreach (self::TEXTS as $field => $names) {
            foreach (['en', 'ar'] as $i => $language) {
                $texts[$field][$language] = $said = trim((string) $request->string($names[$i]));
                if (mb_strlen($said) > 150) {
                    return self::wrong(__('admin.zn_wrong_name'), $names[$i]);
                }
            }
        }
        $name = $texts['name']['en'] !== '' ? $texts['name']['en'] : $texts['name']['ar'];
        if ($name === '') {
            return self::wrong(__('admin.zn_wrong_name'), 'name_en');
        }
        if (DB::table('zones')->where('name', $name)->when($zone->id, fn ($q, $id) => $q->where('id', '!=', $id))->exists()) {
            return self::wrong(__('admin.zn_same_name'), 'name_en');
        }
        if ($texts['display_name']['en'] === '' && $texts['display_name']['ar'] === '') {
            $texts['display_name'] = $texts['name'];
        }
        $corners = ZoneDesk::read($request->input('area'));
        if (!$corners) {
            return self::wrong(__('admin.zn_wrong_area'), 'area');
        }
        $pay = array_combine(ZoneDesk::PAYMENTS, array_map(fn ($way) => $request->boolean($way) ? 1 : 0, ZoneDesk::PAYMENTS));
        if (!array_sum($pay)) {
            return self::wrong(__('admin.zn_wrong_pay'), 'cash_on_delivery');
        }
        [$kinds, $wrong] = self::fees($request, $zone);
        if ($wrong) {
            return $wrong;
        }
        if (!$kinds) {
            return self::wrong(__('admin.zn_wrong_kinds'), 'kinds');
        }
        $before = $zone->exists ? ZoneDesk::told($zone) : [];
        DB::transaction(function () use ($zone, $texts, $name, $corners, $pay, $kinds, $request) {
            $zone->fill(['name' => $name] + $pay);
            if ($corners !== ZoneDesk::corners($zone)) {
                $zone->coordinates = ZoneDesk::polygon($corners);
            }
            if (in_array($request->input('mode'), ZoneDesk::MODES, true)) {
                $zone->dispatch_mode = $request->input('mode');
            }
            $zone->save(); // its texts and channels need its number
            foreach ($texts as $field => $said) {
                StoreWords::write($zone, $field, $said);
            }
            $zone->fill(['store_wise_topic' => "zone_{$zone->id}_store", 'customer_wise_topic' => "zone_{$zone->id}_customer", 'deliveryman_wise_topic' => "zone_{$zone->id}_delivery_man"])->save();
            $zone->modules()->sync($kinds);
        });
        $zone = self::one($zone->id);
        self::note($zone, $before, ZoneDesk::told($zone));
        $out = ZoneDesk::outside($zone);

        return response()->json(['message' => __($before ? 'admin.zn_saved' : 'admin.zn_made') . ($out ? ' ' . trans_choice('admin.zn_outside', $out, ['count' => $out]) : ''), 'to' => route('admin.zones.show', $zone->id)]);
    }

    /** @return array{0: array, 1: ?JsonResponse} */
    private static function fees(Request $request, Zone $zone): array
    {
        $said = (array) $request->input('kinds');
        $kept = [];
        foreach (ZoneDesk::kinds($zone->exists ? $zone : null) as $kind) {
            $one = is_array($said[$kind->id] ?? null) ? $said[$kind->id] : [];
            if (empty($one['on'])) {
                continue;
            }
            if (in_array($kind->module_type, ZoneDesk::NO_FEES, true)) {
                $kept[$kind->id] = $zone->exists && ($now = $zone->modules->firstWhere('id', $kind->id)) ? ['delivery_charge_type' => $now->pivot->delivery_charge_type] : ['delivery_charge_type' => 'fixed', 'fixed_shipping_charge' => 0];
                continue;
            }
            $fixed = ($one['type'] ?? '') === 'fixed';
            $fees = [];
            foreach (['fixed' => 'fixed_shipping_charge', 'km' => 'per_km_shipping_charge', 'least' => 'minimum_shipping_charge', 'most' => 'maximum_shipping_charge', 'cash' => 'maximum_cod_order_amount'] as $part => $column) {
                $value = is_scalar($one[$part] ?? null) ? trim((string) $one[$part]) : '';
                $needed = in_array($part, $fixed ? ['fixed'] : ['km', 'least'], true);
                if (($value === '' && $needed) || ($value !== '' && (!is_numeric($value) || $value < 0 || $value > 999999))) {
                    return [[], self::wrong(__('admin.zn_wrong_fee', ['kind' => $kind->module_name]), "kinds[$kind->id][$part]")];
                }
                $fees[$column] = $value === '' ? null : round((float) $value, 2);
            }
            if (!$fixed && $fees['maximum_shipping_charge'] && $fees['maximum_shipping_charge'] < $fees['minimum_shipping_charge']) {
                return [[], self::wrong(__('admin.zn_wrong_most', ['kind' => $kind->module_name]), "kinds[$kind->id][most]")];
            }
            $kept[$kind->id] = $fees + ['delivery_charge_type' => $fixed ? 'fixed' : 'distance'];
        }

        return [$kept, null];
    }

    public function turn(Request $request, $zone): JsonResponse
    {
        $zone = self::one($zone);
        $on = $request->boolean('status');
        if ($on && (!$zone->modules->count() || !array_filter(ZoneDesk::PAYMENTS, fn ($way) => $zone->$way))) {
            return self::wrong(__('admin.zn_not_ready'), 'status');
        }
        $told = 0;
        if ((bool) $zone->status !== $on) {
            $zone->update(['status' => $on ? 1 : 0]);
            SettingsBook::note(auth('admin')->id(), "zone_$zone->id", null, __($on ? 'admin.zn_opened' : 'admin.zn_closed'));
            $told = $on ? ZoneLaunchNotifier::notifyForZone($zone->id) : 0; // people who asked for Waddy there
        }

        return response()->json(['message' => __($on ? 'admin.zn_opened' : 'admin.zn_closed') . ($told ? ' ' . trans_choice('admin.zn_told', $told, ['count' => $told]) : '')]);
    }

    /** Only a zone that nobody works in goes away; another one is closed. */
    public function drop($zone): JsonResponse
    {
        $zone = self::one($zone);
        $used = DB::table('stores')->where('zone_id', $zone->id)->exists() || DB::table('delivery_men')->where('zone_id', $zone->id)->exists() || DB::table('admins')->where('zone_id', $zone->id)->exists()
            || DB::table('orders')->where('zone_id', $zone->id)->whereIn('order_status', ZoneDesk::OPEN_ORDERS)->exists();
        if ($used) {
            return self::wrong(__('admin.zn_used'), 'status');
        }
        DB::transaction(function () use ($zone) {
            SurgePrice::where('zone_id', $zone->id)->get()->each(fn ($rise) => FeeRises::drop($rise));
            $zone->modules()->detach();
            $zone->translations()->delete();
            $zone->delete();
        });
        SettingsBook::note(auth('admin')->id(), 'zones', ZoneDesk::name($zone), null);

        return response()->json(['message' => __('admin.zn_gone'), 'to' => route('admin.zones.index')]);
    }

    // -------------------------------------------------------------- fee rises

    /** Adds a rise, changes one, or starts one right now for some hours. */
    public function rise(Request $request, $zone, $rise = null): JsonResponse
    {
        $zone = self::one($zone);
        $rise = $rise ? self::riseOf($zone, $rise) : (new SurgePrice())->forceFill(['zone_id' => $zone->id, 'status' => 1]);
        abort_if($rise->exists && $rise->duration_type === 'custom', 422);
        $kinds = array_values(array_intersect($zone->modules->reject(fn ($kind) => in_array($kind->module_type, ZoneDesk::NO_FEES, true))->pluck('id')->all(), array_map('intval', array_filter((array) $request->input('kinds'), 'is_scalar'))));
        if (!$kinds) {
            return self::wrong(__('admin.zn_rise_kinds'), 'kinds');
        }
        $percent = $request->input('type') === 'percent';
        $price = $request->input('price');
        if (!is_numeric($price) || $price <= 0 || $price > ($percent ? 100 : 1000)) {
            return self::wrong(__($percent ? 'admin.zn_rise_percent' : 'admin.zn_rise_amount'), 'price');
        }
        $clock = fn ($key) => is_string($request->input($key)) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $request->input($key)) ? $request->input($key) : null;
        $date = fn ($key) => is_string($request->input($key)) && preg_match('/^\d{4}-\d\d-\d\d$/', $request->input($key)) && strtotime($request->input($key)) ? $request->input($key) : null;
        $texts = fn (string $key) => ['en' => mb_substr(trim((string) $request->string("{$key}_en")), 0, 190), 'ar' => mb_substr(trim((string) $request->string("{$key}_ar")), 0, 190)];
        [$names, $notes] = [$texts('title'), $texts('note')];
        if ($request->input('when') === 'now') {
            $hours = (int) $request->input('hours');
            if (!in_array($hours, FeeRises::HOURS, true)) {
                return self::wrong(__('admin.zn_rise_hours'), 'hours');
            }
            $now = AppClock::now();
            $times = ['duration_type' => 'daily', 'is_permanent' => 0, 'weekly_days' => null, 'start_date' => $now->toDateString(), 'end_date' => $now->toDateString(), 'start_time' => $now->format('H:i:00'), 'end_time' => $now->copy()->addHours($hours)->format('H:i:00')];
            $names = ['en' => __('admin.zn_rise_busy', [], 'en'), 'ar' => __('admin.zn_rise_busy', [], 'ar')];
        } else {
            if ($names['en'] === '' && $names['ar'] === '') {
                return self::wrong(__('admin.zn_rise_name'), 'title_en');
            }
            [$start, $end] = [$clock('start'), $clock('end')];
            if (!$start || !$end || $start === $end) {
                return self::wrong(__('admin.zn_rise_clock'), 'start');
            }
            $days = array_values(array_intersect(FeeRises::DAYS, (array) $request->input('days')));
            if (!$days) {
                return self::wrong(__('admin.zn_rise_days'), 'days');
            }
            $always = $request->input('when') !== 'dates';
            [$from, $until] = $always ? [null, null] : [$date('from'), $date('until')];
            if (!$always && (!$from || !$until || $until < $from || FeeRises::tooLong($from, $until) || $until < AppClock::now()->toDateString())) {
                return self::wrong(__('admin.zn_rise_dates'), 'from');
            }
            $times = ['duration_type' => 'weekly', 'is_permanent' => $always ? 1 : 0, 'weekly_days' => $days, 'start_date' => $from, 'end_date' => $until, 'start_time' => "$start:00", 'end_time' => $end === '23:59' ? '23:59:59' : "$end:00"];
        }
        $before = $rise->exists ? self::riseWords($rise) : null;
        $rise->forceFill($times + ['module_ids' => array_map('strval', $kinds), 'price' => round((float) $price, 2), 'price_type' => $percent ? 'percent' : 'amount', 'customer_note_status' => $notes['en'] . $notes['ar'] !== '' ? 1 : 0]);
        if ($clash = FeeRises::save($rise, $names, $notes)) {
            return self::wrong(__('admin.zn_rise_clash', ['name' => FeeRises::name($clash)]), 'when');
        }
        SettingsBook::note(auth('admin')->id(), "zone_$zone->id", $before, self::riseWords($rise));

        return response()->json(['message' => __('admin.zn_rise_saved')]);
    }

    public function riseTurn(Request $request, $zone, $rise): JsonResponse
    {
        $zone = self::one($zone);
        $rise = self::riseOf($zone, $rise);
        $on = $request->boolean('status');
        if ($clash = FeeRises::turn($rise, $on)) {
            return self::wrong(__('admin.zn_rise_clash', ['name' => FeeRises::name($clash)]), 'status');
        }
        SettingsBook::note(auth('admin')->id(), "zone_$zone->id", null, FeeRises::name($rise) . ': ' . __($on ? 'admin.method_on' : 'admin.method_off'));

        return response()->json(['message' => __($on ? 'admin.method_on' : 'admin.method_off')]);
    }

    public function riseDrop($zone, $rise): JsonResponse
    {
        $zone = self::one($zone);
        $rise = self::riseOf($zone, $rise);
        $told = self::riseWords($rise);
        FeeRises::drop($rise);
        SettingsBook::note(auth('admin')->id(), "zone_$zone->id", $told, null);

        return response()->json(['message' => __('admin.method_away')]);
    }

    // ------------------------------------------------- where people ask for Waddy

    public function requests()
    {
        $many = fn (string $by) => ZoneRequest::query()->groupBy($by)->orderByDesc('total')->selectRaw("$by, count(*) as total, sum(case when has_push = 1 then 1 else 0 end) as reachable, sum(case when is_guest = 1 then 1 else 0 end) as guests, max(created_at) as latest");

        return view('admin-views.zones.requests', [
            'zones' => $many('nearest_zone_id')->with('zone')->paginate(25), 'sources' => $many('source')->get(),
            'stores' => $many('store_id')->whereNotNull('store_id')->with('store')->limit(20)->get(), 'recent' => ZoneRequest::with('zone')->latest('id')->limit(50)->get(),
        ]);
    }

    /** The border for the maps of other pages: the sign-up of stores and the tills. */
    public function border($id): JsonResponse
    {
        $corners = ZoneDesk::corners(Zone::withoutGlobalScopes()->findOrFail((int) $id));
        abort_unless($corners, 404);
        $points = array_map(fn ($corner) => ['lat' => $corner[0], 'lng' => $corner[1]], [...$corners, $corners[0]]);
        $middle = fn ($part) => (min($all = array_column($corners, $part)) + max($all)) / 2;

        return response()->json(['coordinates' => $points, 'center' => ['lat' => $middle(0), 'lng' => $middle(1)]]);
    }

    // ------------------------------------------------------------------- parts

    private static function one($id): Zone
    {
        return Zone::with('modules')->findOrFail((int) $id);
    }

    private static function riseOf(Zone $zone, $id): SurgePrice
    {
        return SurgePrice::where('zone_id', $zone->id)->findOrFail((int) $id);
    }

    private static function riseWords(SurgePrice $rise): string
    {
        return FeeRises::name($rise) . ': ' . FeeRises::price($rise) . ' · ' . FeeRises::when($rise);
    }

    /** @return array<string, bool> ways to pay that are on for the whole business */
    private static function open(): array
    {
        return ['cash_on_delivery' => (int) data_get(Helpers::get_business_settings('cash_on_delivery'), 'status') === 1, 'digital_payment' => (int) data_get(Helpers::get_business_settings('digital_payment'), 'status') === 1, 'offline_payment' => (int) Helpers::get_business_settings('offline_payment_status') === 1];
    }

    private static function areas($zones): array
    {
        return $zones->map(fn ($zone) => ['id' => $zone->id, 'name' => ZoneDesk::name($zone), 'on' => (bool) $zone->status, 'at' => ZoneDesk::corners($zone)])->filter(fn ($area) => $area['at'])->values()->all();
    }

    /** Only the parts that changed are written down. */
    private static function note(Zone $zone, array $before, array $now): void
    {
        $gone = array_diff_assoc($before, $now);
        $new = array_diff_assoc($now, $before);
        [$gone, $new] = array_map(fn ($part) => preg_replace('/ #[0-9a-f]{4}$/', '', $part), [$gone, $new]); // the mark of a border is only for telling two apart
        if ($gone || $new) {
            SettingsBook::note(auth('admin')->id(), "zone_$zone->id", $gone ? implode(' · ', $gone) : null, $new ? implode(' · ', $new) : __('admin.zn_less'));
        }
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
