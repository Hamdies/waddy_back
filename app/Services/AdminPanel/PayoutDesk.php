<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Admin\VendorController;
use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Models\DeliveryManWallet;
use App\Models\DisbursementDetails;
use App\Models\OrderTransaction;
use App\Models\ProvideDMEarning;
use App\Models\Refund;
use App\Models\Store;
use App\Models\StoreWallet;
use App\Models\WithdrawalMethod;
use App\Models\WithdrawRequest;
use App\Services\Payouts;
use App\Services\StoreOrderBoard;
use App\Support\MoneyRange;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Payouts in the admin (AD-4). One list holds what a store asked for
 * ("request"), the lines of automatic payouts ("line") and, for riders, what
 * they earned and did not get yet ("balance"). The booking is in Payouts.
 * People of one zone see that zone. Texts are in lang/{locale}/admin.php.
 */
class PayoutDesk
{
    public const PER_PAGE = 30;
    public const KINDS = ['request', 'line', 'balance'];

    /** How many payouts before this one say what is usual, and from how many times that it is large. */
    private const BEFORE = 5;
    private const LARGE = 1.5;

    /** From how many complaints in a week the store is worth a look first. */
    private const COMPLAINTS = 3;

    /** What a person may see and decide here: kind => the permissions of which one is enough. */
    private const RIGHTS = [
        'store' => ['request' => ['withdraw_list'], 'line' => ['account', 'disbursement']],
        'rider' => ['balance' => ['provide_dm_earning'], 'given' => ['provide_dm_earning'], 'line' => ['account', 'disbursement']],
    ];

    public static function may(string $who, ?string $kind = null): bool
    {
        $needs = $kind ? self::RIGHTS[$who][$kind] ?? [] : array_merge(...array_values(self::RIGHTS[$who]));

        return auth('admin')->user()?->role_id == 1 || collect($needs)->contains(fn ($right) => Helpers::module_permission_check($right));
    }

    // -------------------------------------------------------------------- lists

    /** What waits: kind, id, person (vendor, store or rider), amount, at. */
    public static function waiting(string $who): Builder
    {
        return self::together($who, $who === 'rider' ? [
            'line' => fn () => self::lines('rider')->where('status', 'pending'),
            'balance' => fn () => DeliveryManWallet::query()->toBase()->selectRaw("'balance' AS kind, delivery_man_id AS id, delivery_man_id AS person, total_earning - total_withdrawn - pending_withdraw - collected_cash AS amount, 0 AS state, updated_at AS at")
                ->whereRaw('total_earning - total_withdrawn - pending_withdraw - collected_cash >= 0.01')->whereIn('delivery_man_id', self::riders()),
        ] : [
            'request' => fn () => WithdrawRequest::query()->whereNotNull('vendor_id')->where('approved', 0)->toBase()->selectRaw("'request' AS kind, id, vendor_id AS person, amount, 0 AS state, created_at AS at"),
            'line' => fn () => self::lines('store')->where('status', 'pending'),
        ]);
    }

    /** What was decided: state 1 is paid, 2 is refused. A paid automatic line also writes a request or an earning; it is counted once. */
    public static function decided(string $who): Builder
    {
        return self::together($who, $who === 'rider' ? [
            'given' => fn () => ProvideDMEarning::query()->toBase()->selectRaw("'given' AS kind, id, delivery_man_id AS person, amount, 1 AS state, created_at AS at"),
            'line' => fn () => self::lines('rider')->whereIn('status', self::may('rider', 'given') ? ['canceled'] : ['completed', 'canceled']),
        ] : [
            'request' => fn () => WithdrawRequest::query()->whereNotNull('vendor_id')->whereIn('approved', [1, 2])->where('type', 'manual')->toBase()->selectRaw("'request' AS kind, id, vendor_id AS person, amount, approved AS state, updated_at AS at"),
            'line' => fn () => self::lines('store')->whereIn('status', ['completed', 'canceled']),
        ]);
    }

    /** @param  array<string, callable(): Builder>  $kinds */
    private static function together(string $who, array $kinds): Builder
    {
        $mine = array_values(array_filter($kinds, fn ($kind) => self::may($who, $kind), ARRAY_FILTER_USE_KEY));
        $list = $mine ? $mine[0]() : reset($kinds)()->whereRaw('1 = 0');

        return isset($mine[1]) ? $list->unionAll($mine[1]()) : $list;
    }

    private static function lines(string $who): Builder
    {
        $column = $who === 'rider' ? 'delivery_man_id' : 'store_id';

        return DisbursementDetails::query()->toBase()
            ->selectRaw("'line' AS kind, id, $column AS person, disbursement_amount AS amount, CASE status WHEN 'completed' THEN 1 WHEN 'canceled' THEN 2 ELSE 0 END AS state, CASE status WHEN 'pending' THEN created_at ELSE updated_at END AS at")
            ->whereNotNull($column)->when(Scope::adminZone(), fn ($q) => $q->whereIn($column, $who === 'rider' ? self::riders() : self::stores()));
    }

    private static function stores()
    {
        return Store::withoutGlobalScope('translate')->select('stores.id')->toBase();
    }

    /** Waddy's own riders; a store pays its own. */
    private static function riders()
    {
        return DeliveryMan::withoutGlobalScope('storage')->whereNull('store_id')->select('delivery_men.id')->toBase();
    }

    /** @param  MoneyRange|null  $range  only what happened on these days */
    public static function page(Builder $list, string $who, string $typed = '', ?MoneyRange $range = null, bool $oldFirst = false): LengthAwarePaginator
    {
        $page = self::filtered($list, $who, $typed, $range)->orderByRaw("CASE kind WHEN 'balance' THEN 1 ELSE 0 END")->orderByRaw("CASE kind WHEN 'balance' THEN amount ELSE 0 END DESC")
            ->orderBy('at', $oldFirst ? 'asc' : 'desc')->orderBy('id', $oldFirst ? 'asc' : 'desc')->paginate(self::PER_PAGE)->withQueryString();

        return $page->setCollection(self::present($page->getCollection(), $who));
    }

    public static function filtered(Builder $list, string $who, string $typed = '', ?MoneyRange $range = null): Builder
    {
        return DB::query()->fromSub($list, 'list')->when($range, fn ($q) => $q->whereBetween('at', $range->stored()))->when($typed !== '', function ($q) use ($typed, $who) {
            $like = '%' . addcslashes($typed, '%_\\') . '%';
            if ($who === 'rider') {
                return $q->whereIn('person', DB::table('delivery_men')->select('id')->where(fn ($q) => $q->whereRaw("CONCAT(f_name, ' ', COALESCE(l_name, '')) LIKE ?", [$like])->orWhere('phone', 'like', $like)));
            }
            $named = fn (string $id) => DB::table('stores')->select($id)->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('phone', 'like', $like)
                ->orWhereIn('id', DB::table('translations')->select('translationable_id')->where('translationable_type', Store::class)->where('key', 'name')->where('value', 'like', $like)));
            $q->where(fn ($q) => $q->where(fn ($q) => $q->where('kind', 'request')->whereIn('person', $named('vendor_id')))->orWhere(fn ($q) => $q->where('kind', 'line')->whereIn('person', $named('id'))));
        });
    }

    /**
     * How many wait for a decision, and how much they are; a rider's balance is nobody's question yet.
     *
     * @return array{count: int, sum: float}
     */
    public static function total(?string $who = null): array
    {
        $rows = collect($who ? [$who] : ['store', 'rider'])->map(fn ($who) => DB::query()->fromSub(self::waiting($who), 'list')->where('kind', '!=', 'balance')->selectRaw('COUNT(*) AS many, SUM(amount) AS money')->first());

        return ['count' => (int) $rows->sum('many'), 'sum' => round((float) $rows->sum('money'), 2)];
    }

    /** @return Collection<int, array> rows with who it is about, ready to show */
    private static function present(Collection $rows, string $who): Collection
    {
        if ($who === 'rider') {
            $people = DeliveryMan::whereIn('id', $rows->pluck('person'))->get()->keyBy('id');
        } else {
            $people = Store::whereIn('id', $rows->where('kind', 'line')->pluck('person'))->get()->keyBy('id');
            $owners = Store::whereIn('vendor_id', $rows->where('kind', 'request')->pluck('person'))->orderBy('id')->get()->groupBy('vendor_id')->map->first();
        }

        return $rows->map(function ($row) use ($people, $who, &$owners) {
            $person = $row->kind === 'request' ? $owners[$row->person] ?? null : $people[$row->person] ?? null;

            return ['key' => "$row->kind-$row->id", 'kind' => $row->kind, 'id' => (int) $row->id, 'who' => $who, 'person' => $person, 'vendor' => $who === 'store' ? (int) ($row->kind === 'request' ? $row->person : $person?->vendor_id) : null,
                'name' => ($who === 'rider' ? ($person ? OrderBoard::name($person) : '') : (string) $person?->name) ?: __('admin.pay_gone'), 'amount' => round((float) $row->amount, 2), 'state' => (int) $row->state, 'at' => $row->at];
        });
    }

    // --------------------------------------------------------------- one payout

    /** The row of the list, also when it was decided. */
    public static function find(string $who, string $kind, int $id): ?array
    {
        foreach ([self::waiting($who), self::decided($who)] as $list) {
            if ($row = DB::query()->fromSub($list, 'list')->where('kind', $kind)->where('id', $id)->first()) {
                return self::present(collect([$row]), $who)->first();
            }
        }

        return null;
    }

    /** Everything the person who decides needs to see. */
    public static function detail(array $row): array
    {
        $record = match ($row['kind']) {
            'request' => WithdrawRequest::withoutGlobalScopes()->find($row['id']),
            'line' => DisbursementDetails::with('withdraw_method')->find($row['id']),
            'given' => ProvideDMEarning::withoutGlobalScopes()->find($row['id']),
            default => null,
        };
        $wallet = $row['who'] === 'rider' ? DeliveryManWallet::where('delivery_man_id', $row['person']?->id)->first() : StoreWallet::where('vendor_id', $row['vendor'])->first();
        $waits = $row['state'] === 0;

        return $row + [
            'phone' => $row['person']?->phone,
            'to' => self::account($row, $record),
            'note' => $row['kind'] === 'request' && !$waits ? $record->transaction_note : null,
            'way' => $row['kind'] === 'given' ? trim("$record->method " . (ctype_digit((string) $record->ref) ? '' : $record->ref)) : null,
            'list' => $row['kind'] === 'line' ? $record->disbursement_id : null,
            'by' => $record?->admin_id && !$waits ? OrderBoard::name(Admin::withoutGlobalScopes()->find($record->admin_id) ?? new Admin(['f_name' => ''])) : null,
            'hints' => self::hints(collect([$row]))[$row['key']] ?? [],
            'may' => $row['kind'] === 'balance' || ($wallet && !Payouts::over($wallet)),
            'most' => $row['kind'] === 'balance' ? round($wallet->total_earning - $wallet->total_withdrawn - $wallet->pending_withdraw, 2) : null,
            'sum' => $waits && $wallet ? ($row['who'] === 'rider' ? self::riderSum($wallet, $row) : self::storeSum($wallet, $row)) : [],
        ];
    }

    /** Where the money goes: [name of the way, [label => value]]. */
    private static function account(array $row, $record): array
    {
        if ($row['kind'] === 'line') {
            return [$record->withdraw_method?->method_name, self::fields($record->withdraw_method?->method_fields)];
        }
        if ($row['kind'] === 'balance') {
            $way = $row['person']?->disbursement_method;

            return [$way?->method_name, self::fields($way?->method_fields)];
        }
        if ($row['kind'] === 'request') {
            $fields = self::fields($record->withdrawal_method_fields);
            $vendor = $fields ? null : $record->vendor;

            return [WithdrawalMethod::whereKey($record->withdrawal_method_id)->value('method_name'), $fields ?: array_filter([
                __('admin.pay_bank') => $vendor?->bank_name, __('admin.pay_branch') => $vendor?->branch, __('admin.pay_holder') => $vendor?->holder_name, __('admin.pay_account') => $vendor?->account_no,
            ])];
        }

        return [null, []];
    }

    /** @return array<string, string> */
    public static function fields($json): array
    {
        $fields = is_string($json) ? json_decode($json, true) : $json;

        return collect((array) $fields)->filter(fn ($value) => is_scalar($value) && trim((string) $value) !== '')
            ->mapWithKeys(fn ($value, $name) => [ucfirst(str_replace('_', ' ', $name)) => (string) $value])->all();
    }

    // ------------------------------------------------- how the balance came together

    /** @return list<array{0: string, 1: float, 2?: bool}> what it is, how much, and whether it is a sum. The parts always add up to the sums. */
    private static function storeSum(StoreWallet $wallet, array $row): array
    {
        $last = WithdrawRequest::withoutGlobalScopes()->where('vendor_id', $row['vendor'])->where('approved', 1)->where('type', '!=', 'adjustment')->latest('created_at')->value('created_at');
        $sold = OrderTransaction::withoutGlobalScopes()->notRefunded()->where('vendor_id', $row['vendor'])->when($last, fn ($q) => $q->where('created_at', '>', $last))
            ->toBase()->selectRaw('COALESCE(SUM(order_amount), 0) AS sold, COALESCE(SUM(admin_commission), 0) AS commission, COALESCE(SUM(store_amount), 0) AS net')->first();
        $before = $wallet->total_earning - $wallet->total_withdrawn - $sold->net;
        $others = $wallet->pending_withdraw - $row['amount'];
        $free = $wallet->total_earning - $wallet->total_withdrawn - $wallet->collected_cash - $others;

        return self::parts([
            [$last ? __('admin.sum_sold_since', ['day' => StoreOrderBoard::day($last)]) : __('admin.sum_sold'), $sold->sold],
            [__('panel.commission'), -$sold->commission],
            [__('admin.sum_other'), $sold->net + $sold->commission - $sold->sold],
            [__('admin.sum_before'), $before],
            [__('admin.sum_cash'), -$wallet->collected_cash],
            [__('admin.sum_waits'), -$others],
            [__('admin.sum_free'), $free, true],
            [__($row['kind'] === 'line' ? 'admin.sum_this' : 'admin.pay_asks'), -$row['amount']],
            [__('admin.sum_stays'), $free - $row['amount'], true],
        ]);
    }

    private static function riderSum(DeliveryManWallet $wallet, array $row): array
    {
        $mine = $row['kind'] === 'line' ? $row['amount'] : 0;
        $others = $wallet->pending_withdraw - $mine;
        $free = $wallet->total_earning - $wallet->total_withdrawn - $others - $wallet->collected_cash;

        return self::parts([
            [__('admin.sum_earned'), $wallet->total_earning],
            [__('admin.sum_got'), -$wallet->total_withdrawn],
            [__('admin.sum_waits'), -$others],
            [__('admin.sum_cash_rider'), -$wallet->collected_cash],
            [__('admin.sum_free'), $free, true],
            ...($mine ? [[__('admin.sum_this'), -$mine], [__('admin.sum_stays'), $free - $mine, true]] : []),
        ]);
    }

    /** Without the parts that are nothing. */
    private static function parts(array $parts): array
    {
        return array_values(array_filter(array_map(fn ($part) => [$part[0], round((float) $part[1], 2) + 0.0, $part[2] ?? false], $parts), fn ($part) => $part[2] || abs($part[1]) >= 0.01));
    }

    // --------------------------------------------------------------- suggestions

    /**
     * The balance does not cover it any more; and S4: larger than usual, other bank details than last time, complaints this week, the first payout.
     *
     * @param  Collection<int, array>  $rows  of one list
     * @return array<string, list<array{tone: string, tag: ?string, title: string, about: string}>> by the key of the row, the most serious first
     */
    public static function hints(Collection $rows): array
    {
        $rows = $rows->where('state', 0)->where('kind', '!=', 'balance');
        if ($rows->isEmpty()) {
            return [];
        }
        $rider = $rows->first()['who'] === 'rider';
        $of = fn (array $row) => $rider ? $row['person']?->id : $row['vendor'];
        $paid = $rider
            ? ProvideDMEarning::withoutGlobalScopes()->whereIn('delivery_man_id', $rows->map($of))->latest('created_at')->latest('id')->toBase()->get(['delivery_man_id AS of', 'amount'])->groupBy('of')
            : WithdrawRequest::withoutGlobalScopes()->whereIn('vendor_id', $rows->map($of))->where('approved', 1)->where('type', '!=', 'adjustment')->latest('created_at')->latest('id')->toBase()->get(['vendor_id AS of', 'amount', 'withdrawal_method_fields AS fields'])->groupBy('of');
        $wallets = ($rider ? DeliveryManWallet::whereIn('delivery_man_id', $rows->map($of)) : StoreWallet::whereIn('vendor_id', $rows->map($of)))->get()->keyBy($rider ? 'delivery_man_id' : 'vendor_id');
        $angry = $rider ? collect() : Refund::query()->join('orders', 'orders.id', '=', 'refunds.order_id')->whereIn('orders.store_id', $rows->map(fn ($row) => $row['person']?->id)->filter())
            ->where('refunds.created_at', '>=', now()->subWeek())->toBase()->groupBy('orders.store_id')->selectRaw('orders.store_id AS store, COUNT(*) AS many')->pluck('many', 'store');

        return $rows->mapWithKeys(function (array $row) use ($paid, $angry, $of, $rider, $wallets) {
            $before = $paid[$of($row)] ?? collect();
            $usual = $before->take(self::BEFORE)->avg('amount');
            $about = $usual ? __('admin.pay_usual', ['amount' => StoreOrderBoard::money(round($usual))]) : '';
            $large = $before->count() > 1 && $row['amount'] > $usual * self::LARGE;
            $many = (int) ($angry[$row['person']?->id] ?? 0);
            $say = fn (string $tone, ?string $tag, string $title, string $about) => ['tone' => $tone, 'tag' => $tag ? __("admin.$tag") : null, 'title' => $title, 'about' => $about];

            return [$row['key'] => array_values(array_filter([
                ($wallet = $wallets[$of($row)] ?? null) && Payouts::over($wallet) ? $say('bad', 'pay_short_tag', __('admin.pay_short'), __('admin.pay_short_about')) : null,
                !$rider && $row['kind'] === 'request' && self::moved($row['id'], $before->first()?->fields) ? $say('warm', 'pay_moved_tag', __('admin.pay_moved'), __('admin.pay_moved_about')) : null,
                $large ? $say('warm', 'pay_large_tag', __('admin.pay_large'), $about) : null,
                $many >= self::COMPLAINTS ? $say('warm', 'pay_angry_tag', __('admin.pay_angry', ['count' => $many]), __('admin.pay_angry_about')) : null,
                $before->isEmpty() ? $say('', null, __($rider ? 'admin.pay_first_rider' : 'admin.pay_first'), __('admin.pay_first_about')) : null,
                $before->isNotEmpty() && !$large ? $say('', null, __('admin.pay_same'), $about) : null,
            ]))];
        })->all();
    }

    /** Does this request go to another account than the last one that was paid? */
    private static function moved(int $request, $last): bool
    {
        $numbers = fn ($fields) => collect(self::fields($fields))->map(fn ($value) => mb_strtolower(preg_replace('/\s+/', '', $value)))->sort()->values()->all();
        $last = $numbers($last);
        $now = $numbers(WithdrawRequest::withoutGlobalScopes()->whereKey($request)->value('withdrawal_method_fields'));

        return $last && $now && $last !== $now;
    }

    // ------------------------------------------------------------------ deciding

    /** @return string one of the words of Payouts */
    public static function decide(array $row, bool $pay, ?string $note): string
    {
        if ($row['kind'] === 'line') {
            return $row['state'] === 0 ? Payouts::mark([$row['id']], $pay ? 'completed' : 'canceled')[0] : Payouts::DECIDED;
        }
        $result = Payouts::decide($row['id'], $pay ? 1 : 2, $note);
        if ($result === Payouts::DONE) {
            rescue(fn () => app(VendorController::class)->tellPayout(WithdrawRequest::withoutGlobalScopes()->find($row['id']))); // The money is booked, whatever happens to the message.
        }

        return $result;
    }

    /** The automatic payouts that wait: all of them are sent to the bank as one file. */
    public static function automatic(string $who): object
    {
        $lines = self::may($who, 'line') ? self::lines($who)->where('status', 'pending')->get() : collect();

        return (object) ['ids' => $lines->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all(), 'count' => $lines->count(), 'sum' => round((float) $lines->sum('amount'), 2)];
    }

    /** Rows for a sheet, with where each one goes. */
    public static function sheet(Builder $list, string $who): \Generator
    {
        foreach ($list->orderBy('at')->orderBy('id')->get()->chunk(200) as $rows) {
            foreach (self::present($rows, $who) as $row) {
                $record = match ($row['kind']) {
                    'request' => WithdrawRequest::withoutGlobalScopes()->with('vendor')->find($row['id']), 'line' => DisbursementDetails::with('withdraw_method')->find($row['id']), default => null,
                };
                [$way, $fields] = self::account($row, $record);
                yield [$row, $way, collect($fields)->map(fn ($value, $name) => "$name: $value")->implode(', ')];
            }
        }
    }
}
