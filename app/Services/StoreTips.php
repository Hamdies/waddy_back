<?php

namespace App\Services;

use App\Models\Item;
use App\Services\Search\CustomerSearches;
use Illuminate\Support\Facades\DB;

/** Two tips of Home that need a memory (RD-7): products that keep running out, and tips a store has put away. */
class StoreTips
{
    private const SKIPPED_DAYS = 90;
    private const RUN_OUT_DAYS = 7;
    private const RUN_OUT_TIMES = 3;
    private const KEPT_DAYS = 60;
    /** The alert is for the whole store; it is not raised to where it would name more products than this. */
    private const MOST_LOW = 50;

    /** Called wherever a stock number is saved. Once a day per product, and never in the way of an order. */
    public static function stockChanged(int $item, int $store, ?int $before, ?int $after): void
    {
        if ((int) $before > 0 && (int) $after <= 0) {
            rescue(fn () => DB::table('item_run_outs')->insertOrIgnore(['item_id' => $item, 'store_id' => $store, 'day' => now()->toDateString(), 'created_at' => now()]), report: false);
        }
    }

    /**
     * A product that ran out on three days of the last week, and the alert that would have been in time for it.
     *
     * @return array{id: int, name: string, times: int, alert: int, low: int}|null
     */
    public static function runsOut(StoreMenuService $menu, StoreStockSpeed $speed, int $store): ?array
    {
        $lowAt = $menu->lowAt();
        if ($lowAt === null) {
            return null;
        }
        $often = DB::table('item_run_outs')->where('store_id', $store)->where('day', '>', now()->subDays(self::RUN_OUT_DAYS)->toDateString())
            ->groupBy('item_id')->selectRaw('item_id, COUNT(*) AS times')->havingRaw('COUNT(*) >= ?', [self::RUN_OUT_TIMES])->orderByDesc('times')->orderBy('item_id')->limit(5)->pluck('times', 'item_id');
        $skipped = $often->isEmpty() ? [] : self::skipped($store);
        foreach ($often as $id => $times) {
            // What two usual days sell: time to order more. Without a usual day there is nothing to suggest.
            $alert = max(5, (int) ceil(2 * $speed->perDay($id)));
            if (!$speed->perDay($id) || $alert <= $lowAt || in_array("alert:$id", $skipped, true) || !$item = $menu->rows([$id])[0] ?? null) {
                continue;
            }
            $low = Item::withoutGlobalScopes()->where('store_id', $store)->where('status', 1)->where(fn ($query) => $query->where('stock', '<=', $alert)->orWhereNull('stock'))->limit(self::MOST_LOW + 1)->pluck('id')->count();
            if ($low <= self::MOST_LOW) {
                return ['id' => $id, 'name' => $item['name'], 'times' => (int) $times, 'alert' => $alert, 'low' => $low];
            }
        }

        return null;
    }

    /** @return list<string> */
    public static function skipped(int $store): array
    {
        return DB::table('store_skipped_tips')->where('store_id', $store)->where('updated_at', '>=', now()->subDays(self::SKIPPED_DAYS))->pluck('tip')->all();
    }

    public static function skip(int $store, string $tip): void
    {
        DB::table('store_skipped_tips')->updateOrInsert(['store_id' => $store, 'tip' => $tip], ['created_at' => now(), 'updated_at' => now()]);
        CustomerSearches::look($store);
    }

    public static function forgetOld(): void
    {
        DB::table('item_run_outs')->where('day', '<', now()->subDays(self::KEPT_DAYS)->toDateString())->delete();
        DB::table('store_skipped_tips')->where('updated_at', '<', now()->subDays(self::SKIPPED_DAYS))->delete();
        CustomerSearches::forgetOld();
    }
}
