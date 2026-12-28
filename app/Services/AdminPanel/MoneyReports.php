<?php

namespace App\Services\AdminPanel;

use App\Http\Controllers\Vendor\ReportController as Words;
use App\Models\DisbursementDetails;
use App\Models\Expense;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Store;
use App\Models\SubscriptionTransaction;
use App\Models\Zone;
use App\Services\StoreMoneyLists;
use App\Services\StoreOrderBoard;
use App\Support\AppClock;
use App\Support\MoneyRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\TaxModule\Entities\Tax;

/**
 * Waddy's reports and taxes (AD-4). Every report is told the same way: the big
 * numbers, bars, and a list whose columns are also the columns of the file.
 * What each number counts is what the reports before AD-4 counted.
 */
class MoneyReports
{
    public const REPORTS = ['money', 'orders', 'stores', 'products', 'expenses', 'payouts'];
    public const TAXES = ['waddy', 'stores'];

    /** These orders were sold: a refund that was only asked for, or turned down, leaves the order as it was. */
    private const SOLD = ['delivered', 'refund_requested', 'refund_request_canceled'];

    /** How an order ended, or that it runs. Asked: delivered, and then the customer wanted money back. */
    private const STATES = ['delivered' => ['delivered'], 'asked' => ['refund_requested', 'refund_request_canceled'], 'canceled' => ['canceled'], 'failed' => ['failed'], 'refunded' => ['refunded']];

    /** What Waddy pays tax on: where the base comes from. */
    public const BASES = [
        'commission' => 'admin_commission + admin_expense - delivery_fee_comission - additional_charge',
        'delivery' => 'delivery_fee_comission',
        'service' => 'additional_charge',
        'plans' => null,
    ];

    /** @param  string  $only  what the report's own chips chose */
    public function __construct(public readonly MoneyRange $range, public readonly ?string $kind = null, public readonly ?int $zone = null, public readonly ?Store $store = null, public readonly string $typed = '', public readonly string $only = '', public readonly array $rates = [])
    {
    }

    /** @return array{tiles: array, bars: ?array, chips: array, list: Builder|\Illuminate\Database\Query\Builder, columns: array, note?: string} */
    public function report(string $which): array
    {
        return $this->{'of' . ucfirst($which)}();
    }

    public function tax(string $which): array
    {
        return $which === 'waddy' ? $this->waddyTax() : $this->storesTax();
    }

    // ------------------------------------------------------------------ filters

    /** Digits are an order's number, words a store's name. */
    private function number(): ?string
    {
        $typed = strtr(trim($this->typed, "# \t"), array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), range(0, 9)));

        return preg_match('/^\d{1,18}$/', $typed) ? $typed : null;
    }

    private function modules(): ?array
    {
        return $this->kind ? Scope::ids($this->kind) : null;
    }

    /** The stores that fit, or null when every one does. */
    private function stores(bool $named = true): ?\Illuminate\Database\Query\Builder
    {
        $words = $named && $this->number() === null ? trim($this->typed) : '';
        if (!$this->store && !$this->zone && !$this->kind && !Scope::adminZone() && $words === '') {
            return null;
        }
        $like = '%' . addcslashes($words, '%_\\') . '%';

        return Store::withoutGlobalScopes(['translate', 'storage'])->when($this->store, fn ($q) => $q->whereKey($this->store->id))->when($this->zone, fn ($q) => $q->where('zone_id', $this->zone))
            ->when($this->modules(), fn ($q, $ids) => $q->whereIn('module_id', $ids))
            ->when($words !== '', fn ($q) => $q->where(fn ($q) => $q->where('stores.name', 'like', $like)
                ->orWhereIn('stores.id', DB::table('translations')->select('translationable_id')->where('translationable_type', Store::class)->where('key', 'name')->where('value', 'like', $like))))
            ->select('stores.id')->toBase();
    }

    /** Orders of stores that fit. @param  string|null  $when  the column the dates are about */
    private function orders(?string $when, bool $all = false): Builder
    {
        return Order::StoreOrder()->when($when, fn ($q) => $q->whereBetween("orders.$when", $this->range->stored()))
            ->when($this->stores(), fn ($q, $stores) => $q->whereIn('orders.store_id', $stores))
            ->when($this->number(), fn ($q, $number) => $q->where('orders.id', $number));
    }

    private function sold(): Builder
    {
        return $this->orders('created_at')->Notpos()->whereIn('order_status', self::SOLD);
    }

    // ------------------------------------------------------------------ reports

    private function ofMoney(): array
    {
        $rows = fn () => OrderTransaction::query()->whereBetween('order_transactions.created_at', $this->range->stored())
            ->when($this->zone, fn ($q) => $q->where('zone_id', $this->zone))->when($this->modules(), fn ($q, $ids) => $q->whereIn('module_id', $ids))
            ->when($this->number(), fn ($q, $number) => $q->where('order_id', $number))
            ->when($this->store || (trim($this->typed) !== '' && $this->number() === null), fn ($q) => $q->whereIn('order_id', Order::withoutGlobalScopes()->select('id')->whereIn('store_id', $this->stores())));
        $kept = $rows()->notRefunded()->toBase()->selectRaw('SUM(admin_commission) AS waddy, SUM(store_amount) AS stores, SUM(delivery_fee_comission) AS delivery')->first();
        $riders = $rows()->toBase()->selectRaw('SUM(original_delivery_charge + dm_tips) AS money')->value('money');
        $sold = $this->sold()->toBase()->selectRaw('COUNT(*) AS many, SUM(order_amount) AS money')->first();
        $back = $this->orders('created_at')->where('order_status', 'refunded')->toBase()->selectRaw('COUNT(*) AS many, SUM(order_amount - delivery_charge - dm_tips) AS money')->first();
        $refunded = fn ($row) => str_starts_with((string) $row->status, 'refunded');

        return [
            'tiles' => [
                [__('admin.rep_waddy'), 'money', $kept->waddy, $kept->delivery > 0 ? __('admin.rep_waddy_delivery', ['amount' => StoreOrderBoard::money($kept->delivery)]) : null],
                [__('admin.rep_stores_got'), 'money', $kept->stores],
                [__('admin.rep_riders_got'), 'money', $riders, __('admin.rep_riders_about')],
                [__('admin.rep_sold'), 'money', $sold->money, __('panel.orders_count', ['count' => $sold->many])],
                [__('panel.group_refunded'), 'money', $back->money, __('panel.orders_count', ['count' => $back->many])],
            ],
            'bars' => $this->bars($rows()->notRefunded(), 'order_transactions.created_at', 'SUM(admin_commission)', __('admin.rep_waddy'), 'money'),
            'chips' => [],
            'list' => $rows()->with(['order' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'store_id'), 'order.store' => fn ($q) => $q->withoutGlobalScope(\App\Scopes\ZoneScope::class)])->latest('created_at')->latest('id'),
            'columns' => [
                self::order(fn ($row) => $row->order_id),
                self::column(__('panel.store'), 'store', fn ($row) => $row->order?->store),
                self::column(__('panel.history_when'), 'day', fn ($row) => $row->created_at),
                self::column(__('panel.history_state'), 'state', fn ($row) => $refunded($row) ? 'refunded' : 'delivered'),
                self::column(__('panel.bill_total'), 'money', fn ($row) => $row->order_amount),
                self::column(__('admin.rep_store'), 'money', fn ($row) => $refunded($row) ? 0 : $row->store_amount),
                self::column(__('admin.rep_rider'), 'money', fn ($row) => $row->original_delivery_charge + $row->dm_tips),
                self::column(__('admin.rep_waddy_short'), 'money', fn ($row) => $refunded($row) ? 0 : $row->admin_commission, true),
            ],
        ];
    }

    private function ofOrders(): array
    {
        $counts = $this->orders('schedule_at')->toBase()->groupBy('order_status')->selectRaw('order_status AS state, COUNT(*) AS many, SUM(order_amount) AS money')->get()->keyBy('state');
        $of = fn (string $state) => $counts->only($state === 'running' ? $counts->keys()->diff(array_merge(...array_values(self::STATES)))->all() : self::STATES[$state]);
        $states = [...array_keys(self::STATES), 'running'];
        $only = in_array($this->only, $states, true) ? $this->only : '';

        return [
            'tiles' => [
                [__('admin.rep_orders'), 'count', $counts->sum('many'), __('admin.rep_worth', ['amount' => StoreOrderBoard::money((float) $counts->sum('money'))])],
                ...array_map(fn ($state) => [__("admin.rep_$state"), 'count', $of($state)->sum('many'), StoreOrderBoard::money((float) $of($state)->sum('money'))], array_filter($states, fn ($state) => in_array($state, ['delivered', 'canceled'], true) || $of($state)->isNotEmpty())),
            ],
            'bars' => $this->bars($this->orders('schedule_at'), 'orders.schedule_at', 'COUNT(*)', __('admin.rep_orders'), 'count'),
            'chips' => ['' => [__('panel.show_all'), $counts->sum('many')]] + collect($states)->mapWithKeys(fn ($state) => [$state => [__("admin.rep_$state"), $of($state)->sum('many')]])->all(),
            'list' => $this->orders('schedule_at')->with(['store', 'transaction'])->when($only, fn ($q) => $only === 'running' ? $q->whereNotIn('order_status', array_merge(...array_values(self::STATES))) : $q->whereIn('order_status', self::STATES[$only]))
                ->latest('schedule_at')->latest('orders.id'),
            'columns' => [
                self::order(fn ($row) => $row->id),
                self::column(__('panel.store'), 'store', fn ($row) => $row->store),
                self::column(__('panel.history_when'), 'day', fn ($row) => $row->schedule_at),
                self::column(__('panel.history_state'), 'state', fn ($row) => $row->order_status),
                self::column(__('admin.rep_pays'), 'text', fn ($row) => __($row->payment_method === 'cash_on_delivery' ? 'panel.board_cash' : 'panel.board_card')),
                self::column(__('panel.bill_delivery'), 'money', fn ($row) => $row->delivery_charge),
                self::column(__('panel.bill_tax'), 'money', fn ($row) => $row->total_tax_amount),
                self::column(__('panel.bill_total'), 'money', fn ($row) => $row->order_amount, true),
            ],
        ];
    }

    private function ofStores(): array
    {
        $in = fn (string $state) => "order_status IN ('" . implode("', '", self::STATES[$state]) . "')";
        $counts = "COUNT(*) AS placed, SUM(CASE WHEN {$in('delivered')} THEN 1 ELSE 0 END) AS delivered, SUM(CASE WHEN {$in('delivered')} THEN order_amount ELSE 0 END) AS sold,
            SUM(CASE WHEN {$in('canceled')} THEN 1 ELSE 0 END) AS canceled, SUM(CASE WHEN {$in('refunded')} THEN 1 ELSE 0 END) AS refunded, SUM(CASE WHEN {$in('asked')} THEN 1 ELSE 0 END) AS asked";
        $all = $this->orders('schedule_at')->toBase()->selectRaw("$counts, COUNT(DISTINCT store_id) AS stores")->first();
        $new = Store::withoutGlobalScopes(['translate', 'storage'])->whereBetween('created_at', $this->range->stored())->when($this->stores(), fn ($q, $stores) => $q->whereIn('stores.id', $stores))->count();

        return [
            'tiles' => [
                [__('admin.rep_stores_sold'), 'count', $all->stores, $new ? __('admin.rep_stores_new', ['count' => $new]) : null],
                [__('admin.rep_orders'), 'count', $all->placed],
                [__('admin.rep_delivered'), 'count', $all->delivered, StoreOrderBoard::money((float) $all->sold)],
                [__('admin.rep_canceled'), 'count', $all->canceled],
                [__('admin.rep_refunded'), 'count', $all->refunded, $all->asked ? __('admin.rep_asked') . ": $all->asked" : null],
            ],
            'bars' => null,
            'chips' => [],
            'list' => Store::query()->joinSub($this->orders('schedule_at')->toBase()->groupBy('store_id')->selectRaw("store_id, $counts"), 'told', 'told.store_id', '=', 'stores.id')
                ->select('stores.*', 'placed', 'delivered', 'sold', 'canceled', 'refunded', 'asked')->orderByDesc('sold')->orderByDesc('placed')->orderBy('stores.id'),
            'columns' => [
                self::column(__('panel.store'), 'store', fn ($row) => $row),
                self::column(__('admin.rep_orders'), 'count', fn ($row) => $row->placed),
                self::column(__('admin.rep_delivered'), 'count', fn ($row) => $row->delivered),
                self::column(__('admin.rep_delivered_part'), 'percent', fn ($row) => 100 * $row->delivered / max(1, $row->placed)),
                self::column(__('admin.rep_canceled'), 'count', fn ($row) => $row->canceled),
                self::column(__('admin.rep_asked'), 'count', fn ($row) => $row->asked),
                self::column(__('admin.rep_refunded'), 'count', fn ($row) => $row->refunded),
                self::column(__('admin.rep_average'), 'money', fn ($row) => $row->delivered ? $row->sold / $row->delivered : 0),
                self::column(__('admin.rep_sold'), 'money', fn ($row) => $row->sold, true),
            ],
        ];
    }

    private function ofProducts(): array
    {
        $words = $this->number() === null ? trim($this->typed) : '';
        $lines = fn () => DB::table('order_details')->join('orders', 'orders.id', '=', 'order_details.order_id')->whereNotNull('order_details.item_id')->whereIn('order_status', self::SOLD)
            ->whereBetween('order_details.created_at', $this->range->stored())->when($this->stores(false), fn ($q, $stores) => $q->whereIn('orders.store_id', $stores))
            ->when($this->number(), fn ($q, $number) => $q->where('orders.id', $number))
            ->when($words !== '', fn ($q) => $q->whereIn('order_details.item_id', DB::table('items')->select('id')->where('name', 'like', '%' . addcslashes($words, '%_\\') . '%')
                ->union(DB::table('translations')->select('translationable_id')->where('translationable_type', Item::class)->where('key', 'name')->where('value', 'like', '%' . addcslashes($words, '%_\\') . '%'))));
        $sums = 'SUM(order_details.quantity) AS sold, SUM(order_details.price * order_details.quantity) AS money, SUM(order_details.discount_on_item * order_details.quantity) AS off';
        $all = $lines()->selectRaw("$sums, COUNT(DISTINCT order_details.item_id) AS products")->first();

        return [
            'tiles' => [
                [__('admin.rep_products_sold'), 'count', $all->products],
                [__('admin.rep_pieces'), 'count', $all->sold],
                [__('admin.rep_product_money'), 'money', $all->money],
                [__('admin.rep_discounts'), 'money', $all->off],
            ],
            'bars' => null,
            'chips' => [],
            'list' => Item::withoutGlobalScopes([\App\Scopes\StoreScope::class])->with('store')->joinSub($lines()->groupBy('order_details.item_id')->selectRaw("order_details.item_id, $sums"), 'told', 'told.item_id', '=', 'items.id')
                ->select('items.*', 'told.sold AS pieces', 'told.money AS worth', 'told.off AS off')->orderByDesc('pieces')->orderByDesc('worth')->orderBy('items.id'),
            'columns' => [
                self::column(__('admin.rep_product'), 'product', fn ($row) => $row),
                self::column(__('panel.store'), 'store', fn ($row) => $row->store),
                self::column(__('admin.rep_pieces'), 'count', fn ($row) => $row->pieces),
                self::column(__('admin.rep_product_money'), 'money', fn ($row) => $row->worth),
                self::column(__('admin.rep_discounts'), 'money', fn ($row) => $row->off),
                self::column(__('admin.rep_piece'), 'money', fn ($row) => $row->pieces > 0 ? ($row->worth - $row->off) / $row->pieces : 0),
                self::column(__('panel.average_rating'), 'rating', fn ($row) => $row->rating_count ? $row->avg_rating : null),
            ],
        ];
    }

    private function ofExpenses(): array
    {
        $rows = fn () => Expense::where('created_by', 'admin')->where('amount', '>', 0)->whereBetween('expenses.created_at', $this->range->stored())
            ->when($this->number(), fn ($q, $number) => $q->where('order_id', $number))
            ->when($this->stores(), fn ($q, $stores) => $q->where(fn ($q) => $q->whereIn('store_id', $stores)->orWhereIn('order_id', DB::table('orders')->select('id')->whereIn('store_id', $this->stores()))));
        $types = $rows()->toBase()->groupBy('type')->selectRaw('type, COUNT(*) AS many, SUM(amount) AS money')->orderByDesc('money')->get();
        $only = $types->contains('type', $this->only) ? $this->only : '';

        return [
            'tiles' => [
                [__('admin.rep_expenses'), 'money', $types->sum('money'), __('admin.rep_expenses_about')],
                ...$types->take(4)->map(fn ($type) => [Words::expense($type->type), 'money', $type->money, __('admin.rep_times', ['count' => $type->many])])->all(),
            ],
            'bars' => $this->bars($rows(), 'expenses.created_at', 'SUM(amount)', __('admin.rep_expenses'), 'money'),
            'chips' => $types->count() > 1 ? ['' => [__('panel.show_all'), $types->sum('many')]] + $types->mapWithKeys(fn ($type) => [$type->type => [Words::expense($type->type), $type->many]])->all() : [],
            'list' => $rows()->with(['order' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'store_id'), 'order.store'])->when($only, fn ($q) => $q->where('type', $only))->latest('created_at')->latest('id'),
            'columns' => [
                self::column(__('admin.rep_expense'), 'text', fn ($row) => Words::expense($row->type)),
                self::order(fn ($row) => $row->order_id),
                self::column(__('panel.store'), 'store', fn ($row) => $row->order?->store),
                self::column(__('panel.history_when'), 'day', fn ($row) => $row->created_at),
                self::column(__('panel.payout_amount'), 'money', fn ($row) => $row->amount, true),
            ],
        ];
    }

    /** Everything that was sent or waits, to stores or to riders. */
    private function ofPayouts(): array
    {
        [$who, $state] = array_pad(explode('-', $this->only), 2, '');
        $who = $who === 'rider' ? 'rider' : 'store';
        $column = $who === 'rider' ? 'delivery_man_id' : 'store_id';
        $riders = DB::table('delivery_men')->select('id')->when($this->zone ?: Scope::adminZone(), fn ($q, $zone) => $q->where('zone_id', $zone))
            ->when(trim($this->typed) !== '', fn ($q) => $q->whereRaw("CONCAT(f_name, ' ', COALESCE(l_name, '')) LIKE ?", ['%' . addcslashes(trim($this->typed), '%_\\') . '%']));
        $rows = fn () => DisbursementDetails::whereNotNull($column)->whereBetween('disbursement_details.created_at', $this->range->stored())
            ->when($who === 'rider' ? $riders : $this->stores(), fn ($q, $people) => $q->whereIn($column, $people));
        $sums = $rows()->toBase()->groupBy('status')->selectRaw('status, COUNT(*) AS many, SUM(disbursement_amount) AS money')->get()->keyBy('status');
        $states = ['pending', 'completed', 'canceled'];
        $state = in_array($state, $states, true) ? $state : '';

        return [
            'who' => $who,
            'tiles' => array_map(fn ($each) => [__("panel.payout_$each"), 'money', $sums[$each]->money ?? 0, __('admin.rep_payouts', ['count' => $sums[$each]->many ?? 0])], $states),
            'bars' => null,
            'chips' => [$who => [__('panel.show_all'), $sums->sum('many')]] + collect($states)->mapWithKeys(fn ($each) => ["$who-$each" => [__("panel.payout_$each"), $sums[$each]->many ?? 0]])->all(),
            'list' => $rows()->with(['store', 'delivery_man', 'withdraw_method'])->when($state, fn ($q) => $q->where('status', $state))->latest('created_at')->latest('id'),
            'columns' => [
                self::column(__('panel.payout'), 'payout', fn ($row) => $row),
                $who === 'rider' ? self::column(__('admin.find_rider'), 'text', fn ($row) => $row->delivery_man ? OrderBoard::name($row->delivery_man) : null) : self::column(__('panel.store'), 'store', fn ($row) => $row->store),
                self::column(__('panel.history_when'), 'day', fn ($row) => $row->created_at),
                self::column(__('panel.payout_to'), 'text', fn ($row) => $row->withdraw_method?->method_name),
                self::column(__('panel.history_state'), 'paid', fn ($row) => $row->status),
                self::column(__('panel.payout_amount'), 'money', fn ($row) => $row->disbursement_amount, true),
            ],
        ];
    }

    // -------------------------------------------------------------------- taxes

    /** @return Collection<int, Tax> the rates that can be chosen */
    public static function rates(): Collection
    {
        return Tax::where('is_active', 1)->orderBy('name')->get(['id', 'name', 'tax_rate']);
    }

    /** Tax on what Waddy earned itself, at the rates the person chose for each part. */
    private function waddyTax(): array
    {
        $rates = self::rates()->keyBy('id');
        $earned = fn () => OrderTransaction::query()->whereNull('status')->whereBetween('created_at', $this->range->stored())->when($this->zone, fn ($q) => $q->where('zone_id', $this->zone));
        $plans = fn () => SubscriptionTransaction::query()->where('is_trial', 0)->whereBetween('created_at', $this->range->stored())->when($this->zone, fn ($q) => $q->whereIn('store_id', $this->stores(false)));
        $sums = $earned()->toBase()->selectRaw(collect(self::BASES)->filter()->map(fn ($sum, $part) => "SUM($sum) AS $part")->implode(', '))->first();
        $parts = [];
        foreach (self::BASES as $part => $sum) {
            $base = round((float) ($sum ? $sums->$part : $plans()->sum('paid_amount')), 2);
            $chosen = collect((array) ($this->rates[$part] ?? []))->map(fn ($id) => $rates[(int) $id] ?? null)->filter()->unique('id');
            $parts[$part] = ['base' => $base, 'rates' => $chosen->pluck('id')->all(), 'percent' => (float) $chosen->sum('tax_rate'),
                'each' => $chosen->map(fn ($rate) => [$rate->name, (float) $rate->tax_rate, round($base * $rate->tax_rate / 100, 2)])->values()->all(), 'tax' => round($base * $chosen->sum('tax_rate') / 100, 2)];
        }
        $only = isset(self::BASES[$this->only]) || $this->only === 'plans' ? $this->only : 'commission';
        $percent = $parts[$only]['percent'];
        $sum = self::BASES[$only];

        return [
            'parts' => $parts, 'open' => $only, 'rateChoices' => $rates->values(),
            'tiles' => [
                [__('admin.tax_owed'), 'money', array_sum(array_column($parts, 'tax'))],
                [__('admin.tax_base'), 'money', array_sum(array_column($parts, 'base'))],
            ],
            'bars' => null,
            'chips' => collect(self::BASES)->map(fn ($_, $part) => [__("admin.tax_$part"), null])->all(),
            'list' => $sum ? $earned()->select('order_transactions.*')->selectRaw("$sum AS base")->whereRaw("($sum) <> 0")->latest('created_at')->latest('id') : $plans()->with('store')->select('subscription_transactions.*', 'paid_amount AS base')->latest('created_at'),
            'columns' => [
                $sum ? self::order(fn ($row) => $row->order_id) : self::column(__('panel.store'), 'store', fn ($row) => $row->store),
                self::column(__('panel.history_when'), 'day', fn ($row) => $row->created_at),
                self::column(__('admin.tax_base'), 'money', fn ($row) => $row->base),
                self::column(__('admin.tax_percent'), 'percent', fn () => $percent),
                self::column(__('panel.bill_tax'), 'money', fn ($row) => $row->base * $percent / 100, true),
            ],
        ];
    }

    /** Tax that customers paid on orders, by store; of one store its orders. */
    private function storesTax(): array
    {
        $taxed = fn () => DB::table('orders')->whereIn('order_status', self::SOLD)->whereNotNull('orders.store_id')->whereBetween('orders.created_at', $this->range->stored())
            ->when($this->stores(), fn ($q, $stores) => $q->whereIn('orders.store_id', $stores))->when($this->number(), fn ($q, $number) => $q->where('orders.id', $number));
        $sums = 'COUNT(*) AS many, SUM(order_amount) AS money, SUM(total_tax_amount) AS tax';
        $all = $taxed()->selectRaw($sums)->first();
        $names = DB::table('order_taxes')->where('order_type', Order::class)->whereIn('order_id', $taxed()->select('orders.id'))
            ->groupBy('tax_name', 'tax_rate')->selectRaw('tax_name, tax_rate, SUM(tax_amount) AS money')->orderByDesc('money')->limit(4)->get();
        [$from, $to] = $this->range->stored();

        return [
            'tiles' => [
                [__('admin.tax_orders'), 'money', $all->tax],
                [__('panel.tax_on'), 'money', $all->money, __('panel.orders_count', ['count' => $all->many])],
                ...$names->map(fn ($name) => ["$name->tax_name " . round((float) $name->tax_rate, 2) . '%', 'money', $name->money])->all(),
            ],
            'bars' => null,
            'chips' => [],
            'list' => $this->store ? StoreMoneyLists::tax($this->store->id, $from, $to, $this->number())['orders']
                : Store::query()->joinSub($taxed()->groupBy('orders.store_id')->selectRaw("orders.store_id, $sums"), 'told', 'told.store_id', '=', 'stores.id')->select('stores.*', 'many', 'money', 'told.tax AS paid')->orderByDesc('paid')->orderByDesc('money')->orderBy('stores.id'),
            'columns' => $this->store ? [
                self::order(fn ($row) => $row->id),
                self::column(__('panel.history_when'), 'day', fn ($row) => $row->created_at),
                self::column(__('panel.bill_total'), 'money', fn ($row) => $row->order_amount),
                self::column(__('panel.bill_tax'), 'money', fn ($row) => $row->total_tax_amount, true),
            ] : [
                self::column(__('panel.store'), 'store', fn ($row) => $row),
                self::column(__('admin.rep_orders'), 'count', fn ($row) => $row->many),
                self::column(__('panel.tax_on'), 'money', fn ($row) => $row->money),
                self::column(__('panel.bill_tax'), 'money', fn ($row) => $row->paid, true),
            ],
        ];
    }

    // --------------------------------------------------------------------- parts

    /** A column of the list and of the file: its title, what it is, and how it is read from a row. The strong one is what the report is about. */
    private static function column(string $title, string $is, \Closure $of, bool $strong = false): array
    {
        return ['title' => $title, 'is' => $is, 'of' => $of, 'strong' => $strong];
    }

    private static function order(\Closure $of): array
    {
        return self::column(__('panel.order'), 'order', $of);
    }

    /** A value as it goes into a file. */
    public static function plain(array $column, $row): string|int|float
    {
        $value = $column['of']($row);

        return match ($column['is']) {
            'money' => round((float) $value, 2) + 0.0,
            'count' => (int) $value,
            'percent' => round((float) $value, 1) + 0.0,
            'rating' => $value === null ? '' : round((float) $value, 1),
            'order' => $value ? (int) $value : '',
            'day' => $value ? Carbon::parse($value)->setTimezone(AppClock::timezone())->format('Y-m-d H:i') : '',
            'state' => Words::state($value),
            'paid' => __("panel.payout_$value"),
            'payout' => (int) $value->disbursement_id,
            'store', 'product' => (string) $value?->name,
            default => (string) $value,
        };
    }

    /** The dates as bars: hours of one day, days of up to a quarter, else months. Null when there is nothing. */
    private function bars(Builder $rows, string $when, string $what, string $title, string $is): ?array
    {
        $zone = AppClock::timezone();
        $hours = $rows->toBase()->reorder()->selectRaw("SUBSTR($when, 1, 13) AS hour, $what AS value")->groupByRaw("SUBSTR($when, 1, 13)")->get()
            ->map(fn ($row) => [Carbon::parse("$row->hour:00:00", AppClock::storageTimezone())->setTimezone($zone), (float) $row->value]);
        if (!$hours->sum(fn ($hour) => abs($hour[1]))) {
            return null;
        }
        $from = ($this->range->key === 'all' ? $hours->min(fn ($hour) => $hour[0]) : $this->range->from)->copy();
        $days = (int) $from->copy()->startOfDay()->diffInDays($this->range->to->copy()->startOfDay()) + 1;
        [$key, $shown, $step, $at] = $days === 1 ? ['Y-m-d H', 'g a', 'addHour', $from->startOfDay()] : ($days <= 92 ? ['Y-m-d', $days <= 7 ? 'D' : 'j M', 'addDay', $from->startOfDay()] : ['Y-m', 'M Y', 'addMonthNoOverflow', $from->startOfMonth()]);
        $sums = $hours->groupBy(fn ($hour) => $hour[0]->format($key))->map(fn ($all) => $all->sum(fn ($hour) => $hour[1]));
        $bars = [];
        for ($at = $at->copy(); $at->lte($this->range->to); $at->$step()) {
            $named = $at->copy()->locale(app()->getLocale());
            $value = round($sums[$at->format($key)] ?? 0, 2);
            $bars[] = ['label' => $named->translatedFormat($shown), 'words' => $named->translatedFormat($days === 1 ? 'g a' : ($days <= 92 ? 'l j M' : 'F Y')) . ': ' . ($is === 'money' ? StoreOrderBoard::money($value) : number_format($value)), 'value' => $value];
        }

        return ['title' => $title . ' · ' . __($days === 1 ? 'admin.rep_by_hour' : ($days <= 92 ? 'admin.rep_by_day' : 'admin.rep_by_month')), 'is' => $is, 'bars' => $bars];
    }

    /** @return Collection<int, Zone> */
    public static function zones(): Collection
    {
        return Scope::adminZone() ? collect() : Zone::where('status', 1)->orderBy('name')->get(['id', 'name', 'display_name']);
    }
}
