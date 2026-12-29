<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeliveryMan;
use App\Models\DMVehicle;
use App\Services\AdminPanel\OrderBoard;
use App\Services\AdminPanel\People;
use App\Services\AdminPanel\RiderDesk;
use App\Services\AdminPanel\RiderReviewDesk;
use App\Services\AdminPanel\Scope;
use App\Services\SheetDownload;
use App\Services\StoreProfile;
use App\Support\AppClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Riders in the admin (AD-6): the list, who wants to join, a new one, and one rider's page. */
class RiderDeskController extends Controller
{
    public const TABS = ['overview', 'orders', 'money', 'reviews', 'details'];

    public function index(Request $request)
    {
        [$with, $sort] = self::asked($request);

        return view('admin-views.people.riders', ['with' => $with, 'sort' => $sort, 'rows' => RiderDesk::page($with, $sort), 'counts' => RiderDesk::counts(), 'zones' => self::zones(), 'vehicles' => self::vehicles()]);
    }

    public function file(Request $request)
    {
        [$with, $sort] = self::asked($request);
        $heads = array_map(fn ($word) => __("admin.$word"), ['col_number', 'find_rider', 'col_phone', 'col_zone', 'rd_vehicle', 'col_state', 'rd_now', 'rd_month', 'col_rating', 'rd_cash', 'col_joined']);
        $rows = (function () use ($with, $sort) {
            foreach (RiderDesk::sorted(RiderDesk::filtered($with), $sort)->lazy(300)->chunk(300) as $riders) {
                foreach (RiderDesk::rows(new \Illuminate\Database\Eloquent\Collection($riders->values()->all())) as $row) {
                    yield [$row['id'], $row['name'], (string) $row['phone'], (string) $row['zone'], (string) $row['vehicle'], __("admin.rd_is_$row[state]"), $row['now'], $row['month'], $row['rating'][0] ?? '', $row['cash'], $row['joined']?->toDateString()];
                }
            }
        })();

        return SheetDownload::make('riders-' . AppClock::now()->toDateString() . ($request->query('as') === 'csv' ? '.csv' : '.xlsx'), $heads, $rows);
    }

    /** @return array{0: array, 1: string} */
    private static function asked(Request $request): array
    {
        $one = fn (string $key, array $from) => in_array($request->query($key), $from, true) ? $request->query($key) : $from[0];
        $number = fn (string $key) => is_string($request->query($key)) && preg_match('/^\d{1,9}$/', $request->query($key)) ? (int) $request->query($key) : null;

        return [['show' => $one('show', RiderDesk::SHOWS), 'zone' => $number('zone'), 'vehicle' => $number('vehicle'), 'typed' => self::typed($request)], $one('sort', RiderDesk::SORTS)];
    }

    private static function typed(Request $request): string
    {
        return is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';
    }

    private static function zones(): Collection
    {
        return DB::table('zones')->where('status', 1)->when(Scope::adminZone(), fn ($q, $zone) => $q->where('id', $zone))->orderBy('name')->get(['id', 'name', 'display_name']);
    }

    private static function vehicles(): Collection
    {
        return DMVehicle::orderBy('starting_coverage_area')->get()->filter(fn ($vehicle) => $vehicle->status || DeliveryMan::where('vehicle_id', $vehicle->id)->exists())->values();
    }

    // ----------------------------------------------------------------- joining

    public function applications(Request $request)
    {
        $show = $request->query('show') === 'refused' ? 'refused' : 'waiting';
        $typed = self::typed($request);
        $rows = RiderDesk::applications($show, $typed)->paginate(RiderDesk::PER_PAGE)->withQueryString();
        $open = is_string($request->query('open')) && ctype_digit($request->query('open')) ? RiderDesk::applications($show)->find($request->query('open')) : null;
        $one = $open ?? $rows->first();

        return view('admin-views.people.riders-new', ['show' => $show, 'typed' => $typed, 'rows' => $rows, 'opened' => (bool) $open, 'one' => $one, 'look' => $one ? RiderDesk::look($one) : []]);
    }

    public function decide(Request $request, $rider): JsonResponse
    {
        $rider = RiderDesk::find((int) $rider);
        $yes = (bool) $request->validate(['yes' => 'required|boolean'])['yes'];
        if (!RiderDesk::decide($rider, $yes)) {
            return self::wrong(__('admin.app_already'));
        }

        return response()->json(['message' => __($yes ? 'admin.rapp_yes_done' : 'admin.app_no_done', ['name' => OrderBoard::name($rider)]), 'to' => route('admin.people.riders.applications')]);
    }

    // --------------------------------------------------------------- add, change

    public function create()
    {
        return view('admin-views.people.rider-add', ['zones' => self::zones(), 'vehicles' => self::vehicles()->where('status', 1)]);
    }

    public function store(Request $request): JsonResponse
    {
        $rider = new DeliveryMan();
        if ($said = $this->said($request, $rider)) {
            return $said;
        }

        return response()->json(['message' => __('admin.rd_added', ['name' => OrderBoard::name($rider)]), 'to' => route('admin.people.rider', $rider->id)]);
    }

    public function details(Request $request, $rider): JsonResponse
    {
        return $this->said($request, $rider = RiderDesk::find((int) $rider)) ?? response()->json(['message' => __('panel.set_saved'), 'to' => route('admin.people.rider', [$rider->id, 'details'])]);
    }

    /** Checks and saves; the answer when something is wrong. */
    private function said(Request $request, DeliveryMan $rider): ?JsonResponse
    {
        // Riders sign in with exactly the number that is kept.
        $request->merge(['phone' => People::phone($request->input('phone'))]);
        $zones = self::zones()->pluck('id')->push($rider->zone_id)->filter()->unique();
        $validator = Validator::make($request->all(), [
            'f_name' => 'required|string|max:100', 'l_name' => 'nullable|string|max:100',
            'phone' => [...StoreProfile::PHONE, Rule::unique('delivery_men', 'phone')->ignore($rider->id)], 'email' => ['nullable', 'email', 'max:100', Rule::unique('delivery_men', 'email')->ignore($rider->id)],
            'zone_id' => ['required', Rule::in($zones)], 'vehicle_id' => ['required', Rule::exists('d_m_vehicles', 'id')], 'identity_type' => ['required', Rule::in(RiderDesk::PAPERS)], 'identity_number' => 'required|string|max:30',
            'pay' => 'nullable|in:salary,order', 'password' => [$rider->exists ? 'nullable' : 'required', 'string', 'max:72', 'not_regex:/\s/', Password::min(8)->mixedCase()->numbers()->symbols()],
            'image' => StoreProfile::PICTURE, 'papers' => 'nullable|array|max:5', 'papers.*' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',
        ], [
            'f_name.*' => __('admin.cust_wrong_name'), 'phone.unique' => __('admin.rd_wrong_phone_taken'), 'phone.*' => __('panel.shop_wrong_phone'), 'email.unique' => __('admin.rd_wrong_email_taken'), 'email.*' => __('admin.cust_wrong_email'),
            'zone_id.*' => __('admin.rd_wrong_zone'), 'vehicle_id.*' => __('admin.rd_wrong_vehicle'), 'identity_type.*' => __('admin.rd_wrong_paper'), 'identity_number.*' => __('admin.rd_wrong_number'),
            'password.*' => __('panel.password_rules'), 'password' => __('panel.password_rules'), 'image.*' => __('panel.picture_wrong'), 'papers.max' => __('admin.rd_wrong_papers'), 'papers.*' => __('admin.rd_wrong_papers'), 'papers.*.*' => __('admin.rd_wrong_papers'),
        ]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        RiderDesk::save($rider, collect($validator->validated())->except(['image', 'papers'])->all(), ['image' => $request->file('image'), 'papers' => array_values(array_filter((array) $request->file('papers', [])))]);

        return null;
    }

    // -------------------------------------------------------- one rider's page

    public function show(Request $request, $rider, ?string $tab = null)
    {
        $tab ??= 'overview';
        abort_unless(in_array($tab, self::TABS, true), 404);
        $rider = RiderDesk::find((int) $rider);
        if ($rider->application_status !== 'approved') {
            return to_route('admin.people.riders.applications', ['open' => $rider->id] + ($rider->application_status === 'denied' ? ['show' => 'refused'] : []));
        }
        $kind = in_array($request->query('kind'), RiderDesk::MOVES, true) ? $request->query('kind') : null;

        return view('admin-views.people.rider', ['rider' => $rider, 'tab' => $tab, 'state' => RiderDesk::state($rider)] + match ($tab) {
            'overview' => ['numbers' => RiderDesk::overview($rider)],
            'orders' => ['orders' => RiderDesk::ordersOf($rider)->with(['store' => fn ($q) => $q->withoutGlobalScopes()->with('translations')])->orderByDesc('id')->paginate(30)->withQueryString()],
            'money' => ['held' => RiderDesk::held($rider), 'kind' => $kind, 'moves' => RiderDesk::moves($rider, $kind)->paginate(30)->withQueryString()],
            'reviews' => ['reviews' => RiderReviewDesk::page($with = ['rider' => $rider->id] + RiderReviewDesk::ALL)] + RiderReviewDesk::numbers($with),
            'details' => ['zones' => self::zones(), 'vehicles' => self::vehicles(), 'removable' => RiderDesk::removable($rider)],
        });
    }

    public function turn(Request $request, $rider): JsonResponse
    {
        $on = (bool) $request->validate(['on' => 'required|boolean'])['on'];
        $rider = RiderDesk::find((int) $rider);
        abort_unless($rider->application_status === 'approved', 404);
        if ($rider->status !== $on) {
            RiderDesk::turn($rider, $on);
        }

        return response()->json(['message' => __($on ? 'admin.rd_on_done' : 'admin.rd_off_done')]);
    }

    public function drop($rider): JsonResponse
    {
        $rider = RiderDesk::find((int) $rider);
        if (!RiderDesk::removable($rider)) {
            return self::wrong(__('admin.rd_drop_no'));
        }
        RiderDesk::drop($rider);

        return response()->json(['message' => __('admin.rd_dropped'), 'to' => route('admin.people.riders')]);
    }

    private static function wrong(string $message, ?string $field = null): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
