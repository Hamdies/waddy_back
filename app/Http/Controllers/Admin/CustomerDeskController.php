<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Zone;
use App\Services\AdminPanel\CustomerDesk;
use App\Services\AdminPanel\People;
use App\Services\AdminPanel\Scope;
use App\Services\AdminPanel\WalletDesk;
use App\Services\AdminPanel\XpDesk;
use App\Services\SheetDownload;
use App\Services\StoreOrderBoard;
use App\Services\StoreProfile;
use App\Support\AppClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Customers in the admin (AD-6): the list and one customer's page. */
class CustomerDeskController extends Controller
{
    public const TABS = ['overview', 'orders', 'wallet', 'xp', 'details'];

    /** The most that goes into a wallet at once: an extra zero is noticed. */
    public const MOST = 20000;

    public function index(Request $request)
    {
        [$with, $sort] = self::asked($request);

        return view('admin-views.people.customers', ['with' => $with, 'sort' => $sort, 'rows' => CustomerDesk::page($with, $sort), 'counts' => CustomerDesk::counts(),
            'zones' => Scope::adminZone() ? collect() : Zone::where('status', 1)->orderBy('name')->get(['id', 'name', 'display_name'])]);
    }

    public function file(Request $request)
    {
        [$with, $sort] = self::asked($request);
        $heads = array_map(fn ($word) => __("admin.$word"), ['col_number', 'find_customer', 'col_phone', 'col_email', 'cust_orders', 'cust_spent', 'cust_last', 'cust_has', 'col_state', 'col_joined']);
        $rows = (function () use ($with, $sort) {
            foreach (CustomerDesk::sorted(CustomerDesk::filtered($with), $sort)->lazy(500)->chunk(500) as $users) {
                $told = CustomerDesk::told($users->collect());
                foreach ($users as $user) {
                    $row = CustomerDesk::row($user, $told[$user->id] ?? null);
                    yield [$row['id'], $row['name'], (string) $row['phone'], (string) $row['email'], $row['orders'], $row['spent'], $row['last'] ? MoneyController::moment($row['last']) : '', $row['wallet'], __($row['on'] ? 'admin.cust_on' : 'admin.cust_off'), $row['joined']?->toDateString()];
                }
            }
        })();

        return SheetDownload::make('customers-' . AppClock::now()->toDateString() . ($request->query('as') === 'csv' ? '.csv' : '.xlsx'), $heads, $rows);
    }

    /** @return array{0: array, 1: string} */
    private static function asked(Request $request): array
    {
        $one = fn (string $key, array $from) => in_array($request->query($key), $from, true) ? $request->query($key) : $from[0];

        return [[
            'show' => $one('show', CustomerDesk::SHOWS), 'kind' => $one('kind', ['', 'food', 'grocery', 'pets']) ?: null,
            'zone' => ctype_digit((string) (is_string($request->query('zone')) ? $request->query('zone') : '')) ? (int) $request->query('zone') : null,
            'typed' => is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '',
        ], $one('sort', CustomerDesk::SORTS)];
    }

    // ----------------------------------------------------- one customer's page

    public function show($customer, ?string $tab = null)
    {
        $tab ??= 'overview';
        abort_unless(in_array($tab, self::TABS, true), 404);
        $user = CustomerDesk::find((int) $customer);
        $moves = fn (string $of) => WalletDesk::rows(WalletDesk::moves($of, ['user' => $user->id, 'type' => null, 'typed' => '']))->paginate(20, ['*'], $of)->withQueryString();

        return view('admin-views.people.customer', ['user' => $user, 'tab' => $tab, 'points' => $points = self::pointsOn()] + match ($tab) {
            'overview' => ['numbers' => CustomerDesk::overview($user)],
            'orders' => ['orders' => CustomerDesk::ordersOf($user)->with(['store' => fn ($q) => $q->withoutGlobalScopes()->with('translations')])->orderByDesc('id')->paginate(30)->withQueryString()],
            'wallet' => ['on' => CustomerDesk::walletsOn(), 'money' => $money = $moves('money'), 'by' => WalletDesk::by($money->items()), 'pointed' => $points || $user->loyalty_point > 0 ? $moves('points') : null],
            'xp' => XpDesk::of($user),
            'details' => [],
        });
    }

    private static function pointsOn(): bool
    {
        return (int) DB::table('business_settings')->where('key', 'loyalty_point_status')->value('value') === 1;
    }

    public function turn(Request $request, $customer): JsonResponse
    {
        $on = (bool) $request->validate(['on' => 'required|boolean'])['on'];
        $user = CustomerDesk::find((int) $customer);
        if ((bool) $user->status !== $on) {
            CustomerDesk::turn($user, $on);
        }

        return self::done(__($on ? 'admin.cust_on_done' : 'admin.cust_off_done'), $user->id);
    }

    public function details(Request $request, $customer): JsonResponse
    {
        $user = CustomerDesk::find((int) $customer);
        // They sign in with exactly the number that is kept.
        $request->merge(['phone' => People::phone($request->input('phone'))]);
        $validator = Validator::make($request->all(), [
            'f_name' => 'required|string|max:100', 'l_name' => 'nullable|string|max:100',
            'phone' => [...StoreProfile::PHONE, Rule::unique('users', 'phone')->ignore($user->id)], 'email' => ['nullable', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user->id)],
        ], ['f_name.*' => __('admin.cust_wrong_name'), 'phone.unique' => __('admin.cust_wrong_phone_taken'), 'phone.*' => __('panel.shop_wrong_phone'), 'email.unique' => __('admin.cust_wrong_email_taken'), 'email.*' => __('admin.cust_wrong_email')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        CustomerDesk::save($user, $validator->validated());

        return self::done(__('panel.set_saved'), $user->id, 'details');
    }

    /** Money into the wallet. One opened page books once, also when it is sent twice. */
    public function give(Request $request, $customer): JsonResponse
    {
        $user = CustomerDesk::find((int) $customer);
        $validator = Validator::make($request->all(), ['amount' => 'required|numeric|min:0.01|max:' . self::MOST, 'why' => 'required|string|max:190', 'once' => 'required|string|min:8|max:64'],
            ['amount.max' => __('admin.give_most', ['amount' => StoreOrderBoard::money(self::MOST)]), 'amount.*' => __('admin.give_wrong'), 'why.*' => __('admin.give_why')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        if (!CustomerDesk::walletsOn()) {
            return self::wrong(__('admin.give_off'));
        }
        $key = 'money-once:give-' . auth('admin')->id() . "-$said[once]";
        if (!Cache::add($key, 1, now()->addDay())) {
            return self::wrong(__('admin.money_twice'));
        }
        try {
            $booked = CustomerDesk::give($user, round((float) $said['amount'], 2), trim($said['why']));
        } catch (\Throwable $wrong) {
            Cache::forget($key);
            throw $wrong;
        }
        if (!$booked) {
            Cache::forget($key);

            return self::wrong(__('admin.give_failed'));
        }

        return self::done(__('admin.give_done', ['amount' => StoreOrderBoard::exact($booked->credit)]), $user->id, 'wallet');
    }

    /** XP as a present or to make something good. It can lift the customer to the next level. */
    public function giveXp(Request $request, $customer): JsonResponse
    {
        $user = CustomerDesk::find((int) $customer);
        $validator = Validator::make($request->all(), ['points' => 'required|integer|min:1|max:' . XpDesk::MOST, 'why' => 'required|string|max:190', 'once' => 'required|string|min:8|max:64'],
            ['points.*' => __('admin.xp_give_wrong', ['most' => number_format(XpDesk::MOST)]), 'why.*' => __('admin.give_why')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        $key = 'money-once:xp-' . auth('admin')->id() . "-$said[once]";
        if (!Cache::add($key, 1, now()->addDay())) {
            return self::wrong(__('admin.money_twice'));
        }
        if (!XpDesk::give($user, (int) $said['points'], trim($said['why']))) {
            Cache::forget($key);

            return self::wrong(__('admin.xp_is_off'));
        }

        return self::done(__('admin.xp_give_done', ['count' => number_format((int) $said['points'])]), $user->id, 'xp');
    }

    private static function done(string $message, int $user, ?string $tab = null): JsonResponse
    {
        return response()->json(['message' => $message, 'to' => $tab ? route('admin.people.customer', [$user, $tab]) : null]);
    }

    private static function wrong(string $message, ?string $field = null): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
