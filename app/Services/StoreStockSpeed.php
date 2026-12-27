<?php

namespace App\Services;

use App\Models\Store;
use App\Support\AppClock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * How fast products sell (RD-3): when one that is on the shelf now will run
 * out, and which ones nobody buys. Figures are kept for 15 minutes.
 */
class StoreStockSpeed
{
    public const UNSOLD_DAYS = 30;

    private const DAYS = 14;
    /** Fewer days than this say nothing about a usual day. */
    private const MIN_DAYS = 7;
    /** A product has to sell on this many of them, or one big order would look like a habit. */
    private const MIN_DAYS_SOLD = 4;
    /** "About 3 days left" is said from this many days down. */
    private const SOON_DAYS = 3;

    private ?array $figures = null;

    public function __construct(private Store $store)
    {
    }

    /** Lines of orders that were not cancelled, since then. */
    private function lines(int $days)
    {
        return DB::table('order_details')->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->where('orders.store_id', $this->store->id)->whereNotIn('orders.order_status', ['canceled', 'failed', 'refunded'])
            ->where('orders.created_at', '>=', now()->subDays($days))->whereNotNull('order_details.item_id');
    }

    /** Ids of what customers bought in the last 30 days. */
    public function soldLately(): array
    {
        return Cache::remember("store_sold_lately_{$this->store->id}", now()->addMinutes(15),
            fn () => $this->lines(self::UNSOLD_DAYS)->distinct()->pluck('order_details.item_id')->map(fn ($id) => (int) $id)->all());
    }

    /** @return array{day: array<int, float>, hours: list<float>} product => sold on a usual day, and which part of a day's sales each hour has */
    private function figures(): array
    {
        return $this->figures ??= Cache::remember("store_stock_speed_{$this->store->id}", now()->addMinutes(15), function () {
            $sales = $this->lines(self::DAYS)->get(['order_details.item_id', 'order_details.quantity', 'orders.created_at']);
            $sold = $on = $hours = $times = [];
            foreach ($sales as $sale) {
                // Many products share a moment, and reading a date is the slow part.
                [$date, $hour] = $times[$sale->created_at] ??= explode(' ', Carbon::parse($sale->created_at, AppClock::storageTimezone())->timezone(AppClock::timezone())->format('Y-m-d G'));
                $sold[$sale->item_id] = ($sold[$sale->item_id] ?? 0) + (int) $sale->quantity;
                $on[$sale->item_id][$date] = true;
                $hours[(int) $hour] = ($hours[(int) $hour] ?? 0) + (int) $sale->quantity;
            }
            $first = $sales->min('created_at');
            $days = $first ? (int) ceil(Carbon::parse($first)->diffInMinutes(now()) / 1440) : 0;
            if ($days < self::MIN_DAYS) {
                return ['day' => [], 'hours' => []];
            }
            $all = array_sum($hours);

            return [
                'day' => array_map(fn ($count) => $count / $days, array_filter($sold, fn ($id) => count($on[$id]) >= self::MIN_DAYS_SOLD, ARRAY_FILTER_USE_KEY)),
                'hours' => array_map(fn ($hour) => ($hours[$hour] ?? 0) / $all, range(0, 23)),
            ];
        });
    }

    /** Sold on a usual day; null when that is not known. */
    public function perDay(int $item): ?float
    {
        return $this->figures()['day'][$item] ?? null;
    }

    /** Products that sell at least this many a day, the fastest first. */
    public function fast(float $atLeast, int $limit): array
    {
        $day = array_filter($this->figures()['day'], fn ($count) => $count >= $atLeast);
        arsort($day);

        return array_slice(array_keys($day), 0, $limit);
    }

    /**
     * When this many will be sold.
     *
     * @return array{at: Carbon}|array{days: int}|null at: an hour today; days: about so many more days
     */
    public function lasts(int $item, int $stock): ?array
    {
        $perDay = $this->perDay($item);
        if (!$perDay || $stock <= 0) {
            return null;
        }
        $now = AppClock::now();
        $left = (float) $stock;
        for ($hour = $now->hour; $hour < 24; $hour++) {
            $from = $hour === $now->hour ? $now->minute / 60 : 0.0;
            $sells = $perDay * $this->figures()['hours'][$hour] * (1 - $from);
            if ($sells > 0 && $left <= $sells) {
                $minutes = (int) round(($hour + $from + $left / $sells * (1 - $from)) * 60);
                // To the hour: it is a guess. Never one that has passed.
                $at = max($now->hour + 1, (int) round($minutes / 60));

                return $at > 23 ? ['days' => 1] : ['at' => $now->copy()->setTime($at, 0)];
            }
            $left -= $sells;
        }
        $days = (int) ceil($left / $perDay);

        return $days <= self::SOON_DAYS ? ['days' => $days] : null;
    }

    /** lasts() in words, for the list. */
    public function words(int $item, int $stock): ?string
    {
        $lasts = $this->lasts($item, $stock);

        return match (true) {
            $lasts === null => null,
            isset($lasts['at']) => __('panel.item_ends_at', ['time' => self::hour($lasts['at'])]),
            $lasts['days'] === 1 => __('panel.item_ends_tomorrow'),
            default => __('panel.item_ends_days', ['count' => $lasts['days']]),
        };
    }

    public static function hour(Carbon $at): string
    {
        return $at->copy()->locale(app()->getLocale())->translatedFormat('g a');
    }
}
