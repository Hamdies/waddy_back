<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Store;
use App\Models\StoreOffer;
use App\Support\AppClock;
use App\Support\OfferWords;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * What a store could offer now, read from its own orders (RD-5, S6): quiet
 * hours, a quiet weekday, baskets just under a round amount, customers who
 * stopped coming. Every idea says why; nothing starts by itself.
 */
class StoreIdeas
{
    /** Fewer delivered orders in a month than this say nothing about its hours. */
    private const MIN_ORDERS = 20;
    /** A weekday is quiet at this share of the other days or less. */
    private const QUIET_DAY = 0.7;
    /** Morning, lunch, evening, night: the parts the store app's Insights uses. */
    private const PARTS = [[6, 12], [12, 16], [16, 20], [20, 24]];
    /** Came in this many days, but not in the last AWAY days. */
    private const KNOWN = 180;
    public const AWAY = 30;

    public function __construct(private Store $store)
    {
    }

    /** Whether the store has a discount now, or one that is paused or yet to start: another would replace it. */
    public function hasDiscount(): bool
    {
        return StoreOffer::where('store_id', $this->store->id)->whereIn('type', ['percent', 'amount'])->whereIn('status', ['active', 'paused'])->get()
            ->contains(fn (StoreOffer $offer) => OfferWords::offerState($offer) !== 'over');
    }

    /** Average orders for each weekday (0 = Sunday) and hour of the last 30 days, or null with too few orders. */
    private function average(): ?array
    {
        $insights = StorePerformanceInsightsService::build($this->store, 'month');
        if (($insights['orders'] ?? 0) < self::MIN_ORDERS) {
            return null;
        }
        ['by_day_hour' => $grid, 'day_count' => $days] = $insights['hours'];

        return array_map(fn ($day) => array_map(fn ($count) => $days[$day] ? $count / $days[$day] : 0, $grid[$day]), range(0, 6));
    }

    /** @return array{from: int, to: int, orders: float}|null the quietest hours of an average day, 24 hour clock; to is 0 for midnight */
    public function quietHours(): ?array
    {
        $average = $this->average();

        return $average ? self::quietPart($average) : null;
    }

    /**
     * The part of the day with the fewest orders among those that have any (a
     * part with none is most likely closed), as the store app finds it.
     *
     * @param  float[][]  $average  7 days of 24 hours
     */
    public static function quietPart(array $average): ?array
    {
        $hourly = array_map(fn ($hour) => array_sum(array_column($average, $hour)) / 7, range(0, 23));
        $total = [0, 0, 0, 0];
        foreach ($hourly as $hour => $count) {
            $total[self::part($hour)] += $count;
        }
        $open = array_filter($total, fn ($count) => $count > 0);
        if (count($open) < 2) {
            return null;
        }
        $part = array_search(min($open), $total, true);

        // Only while the store has orders at all.
        $used = array_keys(array_filter($hourly));
        [$first, $last] = [min($used), max($used) + 1];
        [$from, $to] = self::PARTS[$part];
        $from = $from < $first && $first < $to ? $first : $from;
        $to = $last > $from && $last < $to ? $last : $to;

        return ['from' => $from, 'to' => $to % 24, 'orders' => round($total[$part], 1)];
    }

    private static function part(int $hour): int
    {
        return match (true) {
            $hour < 6 => 3, $hour < 12 => 0, $hour < 16 => 1, $hour < 20 => 2, default => 3,
        };
    }

    /** @return array{day: int, date: string, orders: float, others: float}|null a weekday clearly quieter than the rest, and when it comes next */
    public function quietDay(): ?array
    {
        $average = $this->average();
        if (!$average) {
            return null;
        }
        $days = array_filter(array_map('array_sum', $average), fn ($count) => $count > 0); // closed days are not quiet days
        if (count($days) < 4) {
            return null;
        }
        $day = array_search(min($days), $days, true);
        $others = (array_sum($days) - $days[$day]) / (count($days) - 1);
        if ($days[$day] > self::QUIET_DAY * $others) {
            return null;
        }
        $today = AppClock::now()->startOfDay();
        $date = $today->copy()->addDays((($day - $today->dayOfWeek + 7) % 7) ?: 7);

        return ['day' => $day, 'date' => $date->toDateString(), 'orders' => round($days[$day], 1), 'others' => round($others, 1)];
    }

    /** @return array{average: float, min: int, off: int}|null a minimum a little above the usual basket, and what to give for it */
    public function biggerBasket(): ?array
    {
        $average = Cache::remember("store_basket_{$this->store->id}", now()->addHour(), function () {
            $row = Order::withoutGlobalScopes()->where('store_id', $this->store->id)->where('order_status', 'delivered')->where('created_at', '>=', now()->subDays(30))
                ->toBase()->selectRaw('COUNT(*) AS orders, AVG(order_amount - delivery_charge) AS basket')->first();

            return $row->orders >= self::MIN_ORDERS ? round((float) $row->basket, 2) : 0;
        });

        return $average > 0 ? ['average' => $average] + self::basketStep($average) : null;
    }

    /** A quarter above the usual basket, rounded up to a number people know, and about a tenth of it back. */
    public static function basketStep(float $average): array
    {
        $step = $average < 80 ? 10 : ($average < 400 ? 25 : 50);
        $min = (int) (ceil($average * 1.25 / $step) * $step);

        return ['min' => $min, 'off' => max(5, (int) (round($min / 10 / 5) * 5))];
    }

    /** Signed-in customers who ordered before and not in the last month. */
    public function away(): int
    {
        return Cache::remember("store_away_{$this->store->id}", now()->addHours(3), fn () => Order::withoutGlobalScopes()->toBase()
            ->where('store_id', $this->store->id)->where('order_status', 'delivered')->whereNotNull('user_id')->where('is_guest', 0)
            ->where('created_at', '>=', now()->subDays(self::KNOWN))->groupBy('user_id')
            ->havingRaw('MAX(created_at) < ?', [now()->subDays(self::AWAY)])->pluck('user_id')->count());
    }

    /** Products nobody bought lately; none when the store has no sales yet, because then it is every product. */
    public function unsold(): int
    {
        return Cache::remember("store_unsold_{$this->store->id}", now()->addMinutes(15), fn () => (new StoreStockSpeed($this->store))->soldLately()
            ? count((new StoreMenuService($this->store))->idsMatching(['filter' => 'unsold'])) : 0);
    }

    /** "3 pm" */
    public static function hour(int $hour): string
    {
        return Carbon::createFromTime($hour % 24)->locale(app()->getLocale())->translatedFormat('g a');
    }

    public static function dayName(int $day): string
    {
        return Carbon::create(2026, 11, 1 + $day)->locale(app()->getLocale())->translatedFormat('l'); // 1 Nov 2026 is a Sunday
    }
}
