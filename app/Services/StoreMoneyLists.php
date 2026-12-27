<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Expenses and tax of a store between two moments. The app and the dashboard both read them here, so their numbers are the same. */
class StoreMoneyLists
{
    /** Tax counts these: a refund that was only asked for, or turned down, leaves the order as it was. */
    private const TAXED = ['delivered', 'refund_requested', 'refund_request_canceled'];

    /** Discounts and deliveries the store paid for. */
    public static function expenses(int $storeId, Carbon $from, Carbon $to, ?string $order = null): Builder
    {
        return Expense::where('created_by', 'vendor')->where('store_id', $storeId)->where('amount', '>', 0)
            ->whereBetween('created_at', [$from, $to])
            ->when(self::numbers($order), fn ($query, $numbers) => self::anyLike($query, 'order_id', $numbers))
            ->orderByDesc('created_at')->orderByDesc('id');
    }

    /** @return array{summary: object, orders: Builder, names: Collection} */
    public static function tax(int $storeId, Carbon $from, Carbon $to, ?string $order = null): array
    {
        $taxed = fn ($query) => $query->where('orders.store_id', $storeId)->whereIn('order_status', self::TAXED)->whereBetween('orders.created_at', [$from, $to])
            ->when(self::numbers($order), fn ($query, $numbers) => self::anyLike($query, 'orders.id', $numbers));

        return [
            'summary' => $taxed(DB::table('orders'))->selectRaw('COUNT(*) as total_orders, SUM(order_amount) as total_order_amount, SUM(total_tax_amount) as total_tax')->first(),
            'orders' => $taxed(Order::with(['orderTaxes' => fn ($query) => $query->select('id', 'order_id', 'order_type', 'tax_name', 'tax_amount', 'tax_type', 'tax_rate')]))
                ->select(['id', 'order_amount', 'total_tax_amount', 'order_type', 'created_at', 'order_status', 'payment_status'])->latest('created_at')->latest('id'),
            'names' => DB::table('order_taxes')->where('order_type', Order::class)->where('order_taxes.store_id', $storeId)
                ->whereIn('order_id', $taxed(DB::table('orders'))->select('orders.id'))
                ->selectRaw('tax_name, SUM(tax_amount) as total_tax, CAST(tax_rate AS CHAR) as tax_label')->groupBy('tax_name', 'tax_rate')->get(),
        ];
    }

    private static function numbers(?string $typed): array
    {
        return array_values(array_filter(explode(' ', str_replace('#', '', (string) $typed)), fn ($word) => $word !== ''));
    }

    private static function anyLike($query, string $column, array $words)
    {
        return $query->where(function ($query) use ($column, $words) {
            foreach ($words as $word) {
                $query->orWhere($column, 'like', '%' . addcslashes($word, '%_\\') . '%');
            }
        });
    }
}
