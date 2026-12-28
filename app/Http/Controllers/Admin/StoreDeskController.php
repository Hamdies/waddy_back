<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreDocument;
use App\Models\StoreNote;
use App\Models\StoreHoliday;
use App\Models\Zone;
use App\Services\AdminPanel\PaperDesk;
use App\Services\AdminPanel\Scope;
use App\Services\AdminPanel\StoreDesk;
use App\Services\SheetDownload;
use App\Services\StoreBusyService;
use App\Services\StoreDocumentService;
use App\Services\StoreHolidayService;
use App\Services\StoreHours;
use App\Services\StoreProfile;
use App\Services\StorePushService;
use App\Services\StoreSettings;
use App\Support\AppClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Stores in the admin (AD-5): the list, applications, papers, a new store and one store's page. */
class StoreDeskController extends Controller
{
    public const TABS = ['overview', 'page', 'hours', 'settings', 'deal', 'papers'];

    /** What only Waddy switches. */
    private const OWN = ['featured', 'item_section', 'reviews_section', 'pos_system', 'self_delivery_system'];

    // ---------------------------------------------------------------- the list

    public function index(Request $request)
    {
        [$with, $sort] = self::asked($request);

        return view('admin-views.stores.list', ['with' => $with, 'sort' => $sort, 'rows' => StoreDesk::page($with, $sort), 'counts' => StoreDesk::counts(), 'kinds' => StoreDesk::kinds(), 'zones' => self::zones()]);
    }

    public function file(Request $request)
    {
        [$with, $sort] = self::asked($request);
        $heads = array_map(fn ($word) => __("admin.$word"), ['col_number', 'find_store', 'col_kind', 'col_zone', 'col_owner', 'col_phone', 'col_email', 'col_month', 'col_rating', 'col_commission', 'col_state', 'col_joined']);
        $rows = (function () use ($with, $sort) {
            foreach (StoreDesk::sorted(StoreDesk::filtered($with), $sort)->with('vendor')->lazy(500) as $store) {
                $row = StoreDesk::row($store);
                yield [$store->id, $row['name'], $row['kind'], $row['zone'], trim("{$store->vendor?->f_name} {$store->vendor?->l_name}"), $row['phone'], $store->vendor?->email, $row['month'], $row['rating'][0] ?? '', $row['commission'] ?? '', __("admin.store_is_$row[state]"), $store->created_at?->toDateString()];
            }
        })();

        return SheetDownload::make('stores-' . AppClock::now()->toDateString() . ($request->query('as') === 'csv' ? '.csv' : '.xlsx'), $heads, $rows);
    }

    /** @return array{0: array, 1: string} */
    private static function asked(Request $request): array
    {
        $one = fn (string $key, array $from) => in_array($request->query($key), $from, true) ? $request->query($key) : $from[0];

        return [[
            'show' => $one('show', StoreDesk::SHOWS), 'kind' => $one('kind', ['', ...Scope::MODULES]) ?: null,
            'zone' => ctype_digit((string) (is_string($request->query('zone')) ? $request->query('zone') : '')) ? (int) $request->query('zone') : null, 'typed' => self::typed($request),
        ], $one('sort', StoreDesk::SORTS)];
    }

    private static function zones()
    {
        return Zone::where('status', 1)->orderBy('name')->get(['id', 'name', 'display_name']);
    }

    private static function typed(Request $request): string
    {
        return is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';
    }

    // ------------------------------------------------------------ applications

    public function applications(Request $request)
    {
        $show = $request->query('show') === 'refused' ? 'refused' : 'waiting';
        $typed = self::typed($request);
        $rows = StoreDesk::applications($show, $typed)->paginate(StoreDesk::PER_PAGE)->withQueryString();
        $open = is_string($request->query('open')) && ctype_digit($request->query('open')) ? StoreDesk::applications($show)->find($request->query('open')) : null;
        $one = $open ?? $rows->first();

        return view('admin-views.stores.applications', [
            'show' => $show, 'typed' => $typed, 'rows' => $rows, 'opened' => (bool) $open, 'one' => $one, 'look' => $one ? StoreDesk::look($one) : [], 'texts' => $one ? StoreProfile::texts($one) : [],
            'usual' => (float) Helpers::get_business_settings('admin_commission', false),
        ]);
    }

    public function decide(Request $request, $store): JsonResponse
    {
        $store = self::one($store);
        $said = $request->validate(['yes' => 'required|boolean', 'commission' => 'nullable|numeric|between:0,100']);
        $yes = (bool) $said['yes'];
        if (!StoreDesk::decide($store, $yes, isset($said['commission']) ? (float) $said['commission'] : null)) {
            return self::wrong(__('admin.app_already'));
        }

        return response()->json(['message' => __($yes ? 'admin.app_yes_done' : 'admin.app_no_done', ['name' => $store->name]), 'to' => route('admin.stores.applications')]);
    }

    // ------------------------------------------------------------------ papers

    public function papers(Request $request)
    {
        $show = $request->query('show') === 'decided' ? 'decided' : 'waiting';
        $typed = self::typed($request);
        $rows = PaperDesk::page($show, $typed);
        $open = is_string($request->query('open')) && ctype_digit($request->query('open')) ? PaperDesk::find((int) $request->query('open')) : null;

        return view('admin-views.stores.papers', ['show' => $show, 'typed' => $typed, 'rows' => $rows, 'opened' => (bool) $open, 'one' => ($open ??= $rows->first()) ? PaperDesk::detail($open) : null, 'reasons' => PaperDesk::REASONS]);
    }

    public function paper(Request $request, $paper): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'yes' => 'required|boolean', 'number' => 'nullable|string|max:100', 'issued_by' => 'nullable|string|max:150', 'holder_name' => 'nullable|string|max:150', 'expires_at' => 'nullable|date_format:Y-m-d|after:today',
            'reason' => 'nullable|string|max:40', 'other' => 'nullable|string|max:400',
        ], ['expires_at.*' => __('admin.paper_day_over')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first());
        }
        $said = $validator->validated();
        $yes = (bool) $said['yes'];
        // The store may read either language.
        $note = in_array($said['reason'] ?? null, PaperDesk::REASONS, true) ? __("admin.paperno_$said[reason]", [], 'ar') . ' · ' . __("admin.paperno_$said[reason]", [], 'en') : trim($said['other'] ?? '');
        if (!$yes && $note === '') {
            return self::wrong(__('admin.paperno_why'));
        }
        $wrong = PaperDesk::decide((int) $paper, $yes, Arr::only($said, ['number', 'issued_by', 'holder_name', 'expires_at']), $note);

        return $wrong ? self::wrong(__("admin.$wrong")) : response()->json(['message' => __($yes ? 'admin.paper_yes_done' : 'admin.paper_no_done'), 'to' => route('admin.stores.papers')]);
    }

    /** They include ID cards: only from here, and kept by no browser. */
    public function paperFile($paper)
    {
        $paper = PaperDesk::find((int) $paper) ?? abort(404);
        $path = StoreDocumentService::DIR . '/' . $paper->file;
        $disk = Storage::disk($paper->file_disk ?: StoreDocumentService::DISK);
        abort_unless($paper->file && $disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ------------------------------------------------------------- a new store

    public function create()
    {
        return view('admin-views.stores.new', ['kinds' => StoreDesk::kinds(), 'usual' => (float) Helpers::get_business_settings('admin_commission', false)] + self::map());
    }

    /** The zone under the pin. */
    public function zone(Request $request): JsonResponse
    {
        $at = $request->validate(['latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180']);
        $zone = StoreDesk::zoneAt((float) $at['latitude'], (float) $at['longitude']);

        return response()->json(['zone' => $zone ? ($zone->display_name ?: $zone->name) : null]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'kind' => ['required', Rule::in(StoreDesk::kinds()->pluck('id'))],
            'name_en' => 'required_without:name_ar|nullable|string|max:191', 'name_ar' => 'nullable|string|max:191',
            'latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180',
            'address_en' => 'required_without:address_ar|nullable|string|max:1000', 'address_ar' => 'nullable|string|max:1000',
            'f_name' => 'required|string|max:100', 'l_name' => 'nullable|string|max:100',
            'phone' => [...StoreProfile::PHONE, 'unique:vendors,phone', 'unique:stores,phone'], 'email' => 'required|email|max:100|unique:vendors,email',
            'password' => ['required', 'string', 'max:72', 'not_regex:/\s/', Password::min(8)->mixedCase()->numbers()->symbols()],
            'commission' => 'nullable|numeric|between:0,100', 'tin' => 'nullable|string|max:100', 'tin_expire_date' => 'nullable|date_format:Y-m-d',
            'logo' => str_replace('nullable', 'required', StoreProfile::PICTURE), 'cover_photo' => StoreProfile::PICTURE,
        ], [
            'kind.*' => __('admin.new_wrong_kind'), 'latitude.*' => __('admin.new_wrong_place'), 'longitude.*' => __('admin.new_wrong_place'), 'address_en.*' => __('admin.new_wrong_address'), 'f_name.*' => __('admin.new_wrong_owner'),
            'email.unique' => __('admin.new_wrong_email_taken'), 'email.*' => __('admin.new_wrong_email'), 'password.*' => __('panel.password_rules'), 'password' => __('panel.password_rules'), 'commission.*' => __('admin.deal_wrong'),
            'logo.required' => __('admin.new_wrong_logo'),
        ] + StoreProfile::messages());
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        if (!$zone = StoreDesk::zoneAt((float) $said['latitude'], (float) $said['longitude'])) {
            return self::wrong(__('admin.new_wrong_zone'), 'latitude');
        }
        $store = StoreDesk::add($said + ['name_en' => null, 'name_ar' => null], $zone, ['logo' => $request->file('logo'), 'cover_photo' => $request->file('cover_photo')]);

        return response()->json(['message' => __('admin.new_done', ['name' => $store->name]), 'to' => route('admin.stores.show', [$store->id, 'hours'])]);
    }

    // -------------------------------------------------------- one store's page

    public function show($store, ?string $tab = null)
    {
        $tab ??= 'overview';
        abort_unless(in_array($tab, self::TABS, true), 404);
        $store = self::one($store)->load(['module', 'zone', 'vendor', 'storeConfig']);
        $said = $store->vendor?->getRawOriginal('status'); // null: nobody answered yet
        if ((int) $said !== 1) {
            return to_route('admin.stores.applications', ['open' => $store->id] + ($said === null ? [] : ['show' => 'refused']));
        }

        return view('admin-views.stores.show', ['store' => $store, 'tab' => $tab, 'state' => StoreDesk::state($store), 'tabs' => self::tabs($store), 'links' => self::links($store)] + match ($tab) {
            'overview' => ['numbers' => StoreDesk::overview($store), 'kept' => StoreDesk::kept($store), 'team' => StoreDesk::team($store), 'notes' => StoreDesk::notes($store)],
            'page' => ['texts' => StoreProfile::texts($store)] + self::map(),
            'hours' => ['week' => StoreHours::week($store->id), 'today' => AppClock::now()->dayOfWeek, 'holidays' => StoreHolidayService::coming($store->id)],
            'settings' => ['config' => $store->storeConfig, 'switches' => StoreSettings::switches($store), 'parts' => StoreSettings::shown($store), 'own' => self::OWN],
            'deal' => ['usual' => (float) Helpers::get_business_settings('admin_commission', false), 'discount' => $store->discount],
            'papers' => ['papers' => StoreDocumentService::overview($store), 'sent' => StoreDocument::where('store_id', $store->id)->orderByDesc('id')->get()->groupBy('type')],
        });
    }

    private static function tabs(Store $store): array
    {
        return array_values(array_filter(self::TABS, fn ($tab) => $tab !== 'hours' || StoreHours::has($store)));
    }

    private static function links(Store $store): array
    {
        return [
            'setup' => route('admin.stores.setup', $store->id), 'switch' => fn ($switch) => route('admin.stores.switch', [$store->id, $switch]), 'hours' => route('admin.stores.hours', $store->id),
            'holiday' => route('admin.stores.holiday', $store->id), 'holiday_gone' => fn ($id) => route('admin.stores.holiday.gone', [$store->id, $id]),
        ];
    }

    /** Within the person's zone. */
    private static function one($id): Store
    {
        return Store::withoutGlobalScope('translate')->with('translations')->findOrFail($id);
    }

    public function turn(Request $request, $store): JsonResponse
    {
        $on = (bool) $request->validate(['on' => 'required|boolean'])['on'];
        $store = self::one($store);
        if ((bool) $store->status !== $on) {
            StoreDesk::turn($store, $on);
        }

        return self::done(__($on ? 'admin.store_on_done' : 'admin.store_off_done', ['name' => $store->name]));
    }

    /** Takes orders again, or none until somebody opens it. */
    public function open(Request $request, $store): JsonResponse
    {
        $on = (bool) $request->validate(['on' => 'required|boolean'])['on'];
        $store = self::one($store);
        StoreBusyService::off($store); // a pause would open it again by itself
        if ((bool) $store->active !== $on) {
            if ($on) {
                rescue(fn () => StoreHolidayService::endNow($store->id), null, false);
            }
            $store->forceFill(['active' => (int) $on])->save();
            StorePushService::storeStatusChanged($store);
        }

        return self::done(__($on ? 'admin.store_open_done' : 'admin.store_closed_done', ['name' => $store->name]));
    }

    public function page(Request $request, $store): JsonResponse
    {
        $wrong = StoreProfile::savePage(self::one($store), $request);

        return $wrong ? self::wrong($wrong) : self::done(__('admin.page_done'));
    }

    public function link(Request $request, $store): JsonResponse
    {
        $wrong = StoreProfile::saveLink(self::one($store), $request);

        return $wrong ? self::wrong($wrong) : self::done(__('panel.set_saved'));
    }

    public function place(Request $request, $store): JsonResponse
    {
        $store = self::one($store);
        $validator = Validator::make($request->all(), ['latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180']);
        if ($validator->fails()) {
            return self::wrong(__('admin.new_wrong_place'));
        }
        $at = $validator->validated();
        if (!$zone = StoreDesk::zoneAt((float) $at['latitude'], (float) $at['longitude'], $store->zone_id)) {
            return self::wrong(__('admin.new_wrong_zone'));
        }
        $store->forceFill(['latitude' => (string) $at['latitude'], 'longitude' => (string) $at['longitude'], 'zone_id' => $zone->id])->save();

        return self::done(__('admin.place_done', ['zone' => $zone->display_name ?: $zone->name]));
    }

    /** Who owns it, and what they sign in with. */
    public function owner(Request $request, $store): JsonResponse
    {
        $vendor = self::one($store)->vendor ?? abort(404);
        $validator = Validator::make($request->all(), [
            'f_name' => 'required|string|max:100', 'l_name' => 'nullable|string|max:100', 'phone' => [...StoreProfile::PHONE, "unique:vendors,phone,$vendor->id"], 'email' => "required|email|max:100|unique:vendors,email,$vendor->id",
            'password' => ['nullable', 'string', 'max:72', 'not_regex:/\s/', Password::min(8)->mixedCase()->numbers()->symbols()],
        ], ['f_name.*' => __('admin.new_wrong_owner'), 'email.unique' => __('admin.new_wrong_email_taken'), 'email.*' => __('admin.new_wrong_email'), 'password.*' => __('panel.password_rules'), 'password' => __('panel.password_rules')] + StoreProfile::messages());
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first());
        }
        $said = $validator->validated();
        $vendor->forceFill(Arr::only($said, ['f_name', 'l_name', 'phone', 'email']));
        if ($said['password'] ?? null) {
            // Whoever knew the old one is signed out.
            $vendor->forceFill(['password' => bcrypt($said['password']), 'auth_token' => null]);
        }
        $vendor->save();

        return self::done(__('admin.owner_done'));
    }

    public function hours(Request $request, $store): JsonResponse
    {
        $store = self::one($store);
        abort_unless(StoreHours::has($store), 404);
        $wrong = StoreHours::change($store->id, $request->all());

        return $wrong ? self::wrong(__('panel.' . $wrong[0], $wrong[1] ?? [])) : self::done(__('panel.hours_saved'));
    }

    public function holiday(Request $request, $store): JsonResponse
    {
        $store = self::one($store);
        if (Validator::make($request->all(), ['from' => 'required|date_format:Y-m-d', 'until' => 'required|date_format:Y-m-d'])->fails()) {
            return self::wrong(__('panel.holiday_wrong_days'));
        }
        $holiday = StoreHolidayService::add($store, $request->input('from'), $request->input('until'));

        return is_string($holiday) ? self::wrong(__("panel.$holiday", ['days' => StoreHolidayService::MAX_DAYS])) : self::done(__('panel.holiday_saved'));
    }

    public function holidayGone($store, $holiday): JsonResponse
    {
        StoreHolidayService::remove(StoreHoliday::where('store_id', self::one($store)->id)->findOrFail($holiday));

        return self::done(__('panel.holiday_removed'));
    }

    public function setup(Request $request, $store): JsonResponse
    {
        $store = self::one($store);
        $part = $request->input('part');
        abort_unless(in_array($part, StoreSettings::shown($store), true), 404);
        $validator = Validator::make($request->all(), StoreSettings::rules($part));
        $wrong = $validator->fails() ? "set_wrong_$part" : StoreSettings::save($store, $part, $validator->validated());

        return $wrong ? self::wrong(__("panel.$wrong")) : self::done(__('panel.set_saved'));
    }

    public function flick(Request $request, $store, string $switch): JsonResponse
    {
        $store = self::one($store);
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        if (in_array($switch, self::OWN, true)) {
            $store->forceFill([$switch => (int) $on] + ($switch === 'self_delivery_system' && !$on ? ['free_delivery' => 0] : []))->save();
            $name = __("admin.own_$switch");
        } else {
            abort_unless(in_array($switch, Arr::flatten(StoreSettings::switches($store)), true), 404);
            if ($wrong = StoreSettings::turn($store, $switch, $on)) {
                return self::wrong(__("panel.$wrong"));
            }
            $name = __("panel.sw_$switch");
        }

        return self::done(__($on ? 'panel.switched_on' : 'panel.switched_off', ['name' => $name]));
    }

    /** The store's own percent; empty is the usual one. */
    public function commission(Request $request, $store): JsonResponse
    {
        $store = self::one($store);
        $validator = Validator::make($request->all(), ['commission' => 'nullable|numeric|between:0,100']);
        if ($validator->fails()) {
            return self::wrong(__('admin.deal_wrong'));
        }
        $store->forceFill(['comission' => $request->input('commission')])->save();

        return self::done(__('admin.deal_done'));
    }

    /** Percent off everything in the store, paid by the store. */
    public function discount(Request $request, $store): JsonResponse
    {
        $store = self::one($store);
        $validator = Validator::make($request->all(), [
            'discount' => 'required|numeric|gt:0|max:100', 'min_purchase' => 'nullable|numeric|min:0|max:999999', 'max_discount' => 'nullable|numeric|min:0|max:999999',
            'from' => 'required|date_format:Y-m-d', 'until' => 'required|date_format:Y-m-d|after_or_equal:from', 'start_time' => 'nullable|date_format:H:i', 'end_time' => 'nullable|date_format:H:i|after:start_time',
        ]);
        if ($validator->fails()) {
            return self::wrong(__('admin.off_wrong'));
        }
        $said = $validator->validated();
        $store->discount()->updateOrCreate(['store_id' => $store->id], [
            'start_date' => $said['from'], 'end_date' => $said['until'], 'start_time' => $said['start_time'] ?? '00:00', 'end_time' => $said['end_time'] ?? '23:59',
            'min_purchase' => $said['min_purchase'] ?? 0, 'max_discount' => $said['max_discount'] ?? 0, 'discount' => $said['discount'], 'discount_type' => 'percent',
        ]);

        return self::done(__('admin.off_done'));
    }

    public function discountGone($store): JsonResponse
    {
        self::one($store)->discount()->delete();

        return self::done(__('admin.off_gone'));
    }

    public function destroy($store): JsonResponse
    {
        $store = self::one($store);
        if ($why = StoreDesk::kept($store)) {
            return self::wrong(__("admin.$why"));
        }
        $name = $store->name;
        StoreDesk::remove($store);

        return response()->json(['message' => __('admin.store_gone_done', ['name' => $name]), 'to' => route('admin.stores.index')]);
    }

    // ----------------------------------------------------------------- answers

    /** Where the map begins, and the zones on it. */
    private static function map(): array
    {
        $zones = Zone::where('status', 1)->get(['id', 'name', 'display_name', 'coordinates']);

        return ['areas' => $zones->map(fn ($zone) => ['name' => $zone->display_name ?: $zone->name, 'at' => rescue(fn () => array_map(fn ($point) => [$point->latitude, $point->longitude], $zone->coordinates->getGeometries()[0]->getGeometries()->all()), [], false)])->filter(fn ($zone) => $zone['at'])->values()];
    }

    /** 13%, 12.5% */
    public static function percent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') . '%';
    }

    // ------------------------------------------------------------------- notes

    public function note(Request $request, $store): JsonResponse
    {
        $store = self::one($store);
        $words = is_string($request->input('words')) ? trim($request->input('words')) : '';
        if ($words === '' || mb_strlen($words) > StoreNote::LONGEST) {
            return self::wrong($words === '' ? __('admin.note_empty') : __('validation.max.string', ['attribute' => __('admin.note_new'), 'max' => StoreNote::LONGEST]), 'words');
        }
        StoreNote::create(['store_id' => $store->id, 'admin_id' => auth('admin')->id(), 'words' => $words]);

        return self::done(__('admin.note_done'));
    }

    /** Who wrote it, or the main admin. */
    public function noteGone($store, $note): JsonResponse
    {
        $note = StoreNote::where('store_id', self::one($store)->id)->findOrFail($note);
        abort_unless($note->isOf(auth('admin')->user()), 403);
        $note->delete();

        return self::done(__('admin.note_gone'));
    }

    private static function done(string $message): JsonResponse
    {
        return response()->json(['message' => $message]);
    }

    private static function wrong(string $message, ?string $field = null): JsonResponse
    {
        return response()->json(array_filter(['message' => $message, 'field' => $field]), 422);
    }
}
