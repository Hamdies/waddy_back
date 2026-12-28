<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Models\Store;
use App\Models\WithdrawalMethod;
use App\Services\AdminPanel\CashDesk;
use App\Services\AdminPanel\OrderBoard;
use App\Services\AdminPanel\PayoutDesk;
use App\Services\Payouts;
use App\Services\SheetDownload;
use App\Services\StoreOrderBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Payouts, cash to collect and the ways to receive money (AD-4). The booking itself is in Services\Payouts. */
class MoneyController extends Controller
{
    /** Why a payout is refused; the store reads it. */
    private const REASONS = ['bank', 'open', 'twice'];

    /** How money changes hands. */
    public const WAYS = ['cash', 'bank', 'wallet', 'instapay'];

    // ----------------------------------------------------------------- payouts

    public function payouts(Request $request)
    {
        $who = $this->who($request);
        $show = $request->query('show') === 'decided' ? 'decided' : 'waiting';
        $typed = self::typed($request);
        $rows = PayoutDesk::page(PayoutDesk::$show($who), $who, $typed, oldFirst: $show === 'waiting');
        $asked = is_string($request->query('open')) && preg_match('/^(request|line|balance|given)-(\d{1,18})$/', $request->query('open'), $part) ? $part : null;
        abort_if($asked && !PayoutDesk::may($who, $asked[1]), 403);
        $row = $asked ? PayoutDesk::find($who, $asked[1], (int) $asked[2]) : null;

        return view('admin-views.money.payouts', [
            'who' => $who, 'show' => $show, 'typed' => $typed, 'rows' => $rows, 'hints' => PayoutDesk::hints($rows->getCollection()),
            'opened' => (bool) $row, 'one' => ($row ??= $rows->first()) ? PayoutDesk::detail($row) : null,
            'totals' => collect(['store', 'rider'])->filter(fn ($who) => PayoutDesk::may($who))->mapWithKeys(fn ($who) => [$who => PayoutDesk::total($who)]),
            'automatic' => PayoutDesk::automatic($who), 'reasons' => self::REASONS, 'ways' => self::WAYS,
        ]);
    }

    /** Approves or refuses one payout. */
    public function decide(Request $request): JsonResponse
    {
        $said = $request->validate(['who' => 'required|in:store,rider', 'payout' => ['required', 'regex:/^(request|line)-\d{1,18}$/'], 'pay' => 'required|boolean', 'reason' => 'nullable|string|max:180']);
        [$kind, $id] = explode('-', $said['payout']);
        abort_unless(PayoutDesk::may($said['who'], $kind), 403);
        if (!$row = PayoutDesk::find($said['who'], $kind, (int) $id)) {
            return self::answer(false, __('admin.pay_none'));
        }
        $pay = (bool) $said['pay'];
        $reason = trim($said['reason'] ?? '');
        if (!$pay && $kind === 'request' && $reason === '') {
            return self::answer(false, __('admin.payno_why'));
        }
        // The store may read either language.
        $note = in_array($reason, self::REASONS, true) ? __("admin.payno_$reason", [], 'ar') . ' · ' . __("admin.payno_$reason", [], 'en') : $reason;

        return match (PayoutDesk::decide($row, $pay, $pay ? null : ($note ?: null))) {
            Payouts::DONE => self::answer(true, __($pay ? 'admin.pay_done' : 'admin.pay_refused', ['name' => $row['name'], 'amount' => StoreOrderBoard::exact($row['amount'])])),
            Payouts::DECIDED => self::answer(false, __('admin.pay_already')),
            Payouts::SHORT => self::answer(false, __('admin.pay_short')),
            default => self::answer(false, __('admin.pay_none')),
        };
    }

    /** The bank sent all automatic payouts. Only when they are still the ones the person saw. */
    public function sent(Request $request): JsonResponse
    {
        $said = $request->validate(['who' => 'required|in:store,rider', 'seen' => 'required|string']);
        abort_unless(PayoutDesk::may($said['who'], 'line'), 403);
        $now = PayoutDesk::automatic($said['who']);
        if (!$now->count || $said['seen'] !== self::seen($now)) {
            return self::answer(false, __('admin.pay_changed'));
        }
        [$result, $whose] = Payouts::mark($now->ids, 'completed');

        return $result === Payouts::DONE ? self::answer(true, __('admin.pay_all_done', ['count' => $now->count]))
            : self::answer(false, $result === Payouts::SHORT ? __('admin.pay_short_whose', ['name' => $whose]) : __('admin.pay_changed'));
    }

    /** What the button of all automatic payouts was about. */
    public static function seen(object $automatic): string
    {
        return md5(json_encode([$automatic->ids, $automatic->sum]));
    }

    /** Pays a rider what they earned. */
    public function give(Request $request): JsonResponse
    {
        $said = $this->amount($request, 'rider');
        $rider = DeliveryMan::whereNull('store_id')->findOrFail($said['id']); // within the admin's zone

        return $this->once($said['once'], fn () => Payouts::giveRider($rider->id, $said['amount'], $said['method'], $said['ref']),
            __('admin.pay_done', ['name' => OrderBoard::name($rider), 'amount' => StoreOrderBoard::exact($said['amount'])]), __('admin.pay_over'));
    }

    public function payoutsFile(Request $request)
    {
        $who = $this->who($request);
        $show = $request->query('show') === 'decided' ? 'decided' : 'waiting';
        $list = PayoutDesk::filtered(PayoutDesk::$show($who), $who, self::typed($request));

        return SheetDownload::make(self::file("payouts-$who", $request), [__("admin.find_$who"), __('panel.history_when'), __('panel.payout_amount'), __('panel.history_state'), __('panel.payout_to'), __('admin.pay_where')], (function () use ($list, $who) {
            foreach (PayoutDesk::sheet($list, $who) as [$row, $way, $fields]) {
                yield [$row['name'], self::moment($row['at']), $row['amount'], __('admin.pay_state_' . $row['state']), (string) $way, $fields];
            }
        })());
    }

    private function who(Request $request): string
    {
        $asked = in_array($request->query('who'), ['store', 'rider'], true) ? $request->query('who') : null;
        abort_if($asked && !PayoutDesk::may($asked), 403);

        return $asked ?? (PayoutDesk::may('store') ? 'store' : 'rider');
    }

    // -------------------------------------------------------------------- cash

    public function cash(Request $request)
    {
        $who = $request->query('who') === 'store' ? 'store' : 'rider';
        $taken = $request->query('show') === 'taken';
        $typed = self::typed($request);
        $rows = $taken ? CashDesk::taken($who)->paginate(CashDesk::PER_PAGE)->withQueryString() : CashDesk::holders($who, $typed);

        return view('admin-views.money.cash', [
            'who' => $who, 'taken' => $taken, 'typed' => $typed, 'rows' => $rows, 'limit' => CashDesk::limit($who),
            'totals' => ['rider' => CashDesk::total('rider'), 'store' => CashDesk::total('store')], 'ways' => self::WAYS,
        ] + ($taken ? self::people($who, $rows->getCollection()) : []));
    }

    public function collect(Request $request): JsonResponse
    {
        $who = $request->input('who') === 'store' ? 'store' : 'rider';
        $said = $this->amount($request, $who);

        return $this->once($said['once'], fn () => CashDesk::collect($who, $said['id'], $said['amount'], $said['method'], $said['ref']),
            __('admin.cash_done', ['amount' => StoreOrderBoard::exact($said['amount'])]), __('admin.cash_over'));
    }

    public function cashFile(Request $request)
    {
        $who = $request->query('who') === 'store' ? 'store' : 'rider';
        if ($request->query('show') === 'taken') {
            return SheetDownload::make(self::file("cash-taken-$who", $request), [__("admin.find_$who"), __('panel.history_when'), __('panel.payout_amount'), __('admin.cash_before'), __('admin.money_way'), __('admin.money_ref'), __('admin.money_by')], (function () use ($who) {
                foreach (CashDesk::taken($who)->lazy(500)->chunk(500) as $rows) {
                    ['names' => $names, 'by' => $by] = self::people($who, $rows);
                    foreach ($rows as $row) {
                        yield [(string) ($names[$row->from_id] ?? "#$row->from_id"), self::moment($row->created_at), (float) $row->amount, (float) $row->current_balance, self::way($row->method), (string) $row->ref, (string) ($by[$row->admin_id] ?? '')];
                    }
                }
            })());
        }

        return SheetDownload::make(self::file("cash-$who", $request), [__("admin.find_$who"), __('admin.rep_phone'), __('admin.cash_holds'), __('admin.cash_last')], (function () use ($who, $request) {
            $page = 1;
            do {
                $request->merge(['page' => $page++]);
                \Illuminate\Pagination\Paginator::currentPageResolver(fn () => $request->input('page'));
                $rows = CashDesk::holders($who, self::typed($request));
                foreach ($rows as $row) {
                    yield [$row['name'], (string) $row['phone'], $row['cash'], $row['last'] ? self::moment($row['last']) : ''];
                }
            } while ($rows->hasMorePages());
        })());
    }

    /** Names for rows of money that came in. */
    private static function people(string $who, $rows): array
    {
        return [
            'names' => $who === 'rider' ? DeliveryMan::withoutGlobalScopes()->whereIn('id', $rows->pluck('from_id'))->get()->mapWithKeys(fn ($rider) => [$rider->id => OrderBoard::name($rider)])
                : Store::withoutGlobalScope(\App\Scopes\ZoneScope::class)->whereIn('vendor_id', $rows->pluck('from_id'))->orderByDesc('id')->get()->mapWithKeys(fn ($store) => [$store->vendor_id => $store->name]),
            'by' => Admin::withoutGlobalScopes()->whereIn('id', $rows->pluck('admin_id')->filter())->get()->mapWithKeys(fn ($admin) => [$admin->id => OrderBoard::name($admin)]),
        ];
    }

    public static function way(?string $way): string
    {
        return in_array($way, self::WAYS, true) ? __("admin.way_$way") : (string) $way;
    }

    /** The form of money that changes hands: with a rider, or a store (its vendor). */
    private function amount(Request $request, string $who): array
    {
        $said = $request->validate(['id' => 'required|integer|min:1', 'amount' => 'required|numeric|between:0.01,99999999', 'method' => ['required', Rule::in(self::WAYS)], 'ref' => 'nullable|string|max:190', 'once' => 'required|string|min:8|max:64']);

        return ['id' => (int) $said['id'], 'amount' => round((float) $said['amount'], 2), 'method' => $said['method'], 'ref' => $said['ref'] ?? null, 'once' => auth('admin')->id() . '-' . $said['once']];
    }

    /** One opened form books once, also when it is sent twice. */
    private function once(string $form, callable $book, string $done, string $over): JsonResponse
    {
        $key = "money-once:$form";
        if (!Cache::add($key, 1, now()->addDay())) {
            return self::answer(false, __('admin.money_twice'));
        }
        try {
            $booked = $book();
        } catch (\Throwable $wrong) {
            Cache::forget($key);
            throw $wrong;
        }
        if (!$booked) {
            Cache::forget($key);
        }

        return self::answer((bool) $booked, $booked ? $done : $over);
    }

    // ----------------------------------------------------------------- methods

    public function methods()
    {
        return view('admin-views.money.methods', ['methods' => WithdrawalMethod::orderByDesc('is_default')->orderByDesc('is_active')->orderBy('id')->get(), 'types' => self::TYPES]);
    }

    /** What a field of a way takes. */
    private const TYPES = ['string', 'number', 'phone', 'email', 'date'];

    /** Adds a way to receive money, or changes one. */
    public function method(Request $request): JsonResponse
    {
        $said = $request->validate(['id' => 'nullable|integer', 'name' => 'required|string|max:100', 'fields' => 'required|array|min:1|max:12', 'fields.*.name' => 'required|string|max:60', 'fields.*.type' => 'nullable|string', 'fields.*.hint' => 'nullable|string|max:100', 'fields.*.needed' => 'nullable']);
        if (WithdrawalMethod::where('method_name', $said['name'])->when($said['id'] ?? null, fn ($q, $id) => $q->where('id', '!=', $id))->exists()) {
            return self::answer(false, __('admin.method_same'));
        }
        $fields = collect($said['fields'])->map(fn ($field) => [
            'input_type' => in_array($field['type'] ?? '', self::TYPES, true) ? $field['type'] : 'string',
            'input_name' => preg_replace('/\s+/u', '_', mb_strtolower(trim($field['name']))),
            'placeholder' => trim($field['hint'] ?? '') ?: trim($field['name']),
            'is_required' => empty($field['needed']) ? 0 : 1,
        ])->unique('input_name')->values()->all();
        $method = isset($said['id']) ? WithdrawalMethod::findOrFail($said['id']) : new WithdrawalMethod(['is_active' => 1, 'is_default' => WithdrawalMethod::exists() ? 0 : 1]);
        $method->fill(['method_name' => $said['name'], 'method_fields' => $fields])->save();

        return self::answer(true, __('admin.method_saved'));
    }

    /** On, off, the usual one, or away. */
    public function methodSet(Request $request): JsonResponse
    {
        $said = $request->validate(['id' => 'required|integer', 'to' => 'required|in:on,off,usual,away']);

        return DB::transaction(function () use ($said) {
            $method = WithdrawalMethod::lockForUpdate()->findOrFail($said['id']);
            if ($method->is_default && in_array($said['to'], ['off', 'away'], true)) {
                return self::answer(false, __('admin.method_usual_stays'));
            }
            if ($said['to'] === 'away') {
                $method->delete();
            } elseif ($said['to'] === 'usual') {
                WithdrawalMethod::whereKeyNot($method->id)->update(['is_default' => 0]);
                $method->update(['is_default' => 1, 'is_active' => 1]);
            } else {
                $method->update(['is_active' => $said['to'] === 'on' ? 1 : 0]);
            }

            return self::answer(true, __("admin.method_$said[to]"));
        });
    }

    // ------------------------------------------------------------------- parts

    private static function typed(Request $request): string
    {
        return is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';
    }

    public static function moment($time): string
    {
        return \Illuminate\Support\Carbon::parse($time)->setTimezone(\App\Support\AppClock::timezone())->format('Y-m-d H:i');
    }

    public static function file(string $name, Request $request): string
    {
        return Str::slug($name) . '-' . \App\Support\AppClock::now()->format('Y-m-d') . ($request->query('as') === 'csv' ? '.csv' : '.xlsx');
    }

    private static function answer(bool $ok, string $message): JsonResponse
    {
        return response()->json(['message' => $message], $ok ? 200 : 422);
    }
}
