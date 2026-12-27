<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreHoliday;
use App\Support\AppClock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * RD-6: closed days. On the first one the store is paused until the end of the
 * last one, as busy mode does it, so every app version shows it closed and it
 * opens by itself. Orders scheduled for those days are refused.
 */
class StoreHolidayService
{
    public const MAX_DAYS = 60;
    public const MAX_COMING = 20;

    /** Not over yet, the next one first. */
    public static function coming(int $storeId): Collection
    {
        return StoreHoliday::where('store_id', $storeId)->where('last_day', '>=', AppClock::now()->toDateString())->orderBy('first_day')->get();
    }

    /** Whether an order may not be scheduled for this day. */
    public static function covers(int $storeId, \DateTimeInterface $day): bool
    {
        $date = $day->format('Y-m-d');

        // Never fail an order over this, for instance before the migration has run.
        return (bool) rescue(fn () => StoreHoliday::where('store_id', $storeId)->where('first_day', '<=', $date)->where('last_day', '>=', $date)->exists(), false, false);
    }

    /** @return StoreHoliday|string the holiday, or why not (a key of lang/panel.php) */
    public static function add(Store $store, string $first, string $last): StoreHoliday|string
    {
        $today = AppClock::now()->toDateString();
        if ($first < $today || $last < $first) {
            return 'holiday_wrong_days';
        }
        if (Carbon::parse($first)->diffInDays($last) >= self::MAX_DAYS) {
            return 'holiday_wrong_long';
        }
        $coming = self::coming($store->id);
        if ($coming->contains(fn (StoreHoliday $other) => self::day($other->first_day) <= $last && self::day($other->last_day) >= $first)) {
            return 'holiday_wrong_twice';
        }
        if ($coming->count() >= self::MAX_COMING) {
            return 'holiday_wrong_many';
        }
        $holiday = StoreHoliday::create(['store_id' => $store->id, 'first_day' => $first, 'last_day' => $last]);
        if ($first === $today) {
            self::begin($holiday);
        }

        return $holiday->fresh();
    }

    /** Taken back; a store closed by it opens now. */
    public static function remove(StoreHoliday $holiday): void
    {
        $running = $holiday->closed_at !== null && self::day($holiday->first_day) <= AppClock::now()->toDateString();
        $holiday->delete();
        $store = Store::withoutGlobalScopes()->find($holiday->store_id);
        if ($running && $store?->paused_until) {
            StoreBusyService::off($store);
        }
    }

    /** Scheduler, every minute, after pauses that ended were lifted. */
    public static function beginDue(): int
    {
        $today = AppClock::now()->toDateString();
        $due = StoreHoliday::whereNull('closed_at')->where('first_day', '<=', $today)->where('last_day', '>=', $today)->get();
        $due->each(fn (StoreHoliday $holiday) => self::begin($holiday));

        return $due->count();
    }

    private static function begin(StoreHoliday $holiday): void
    {
        // Only one of two runs at the same moment gets past this.
        if (!StoreHoliday::whereKey($holiday->id)->whereNull('closed_at')->update(['closed_at' => now()])) {
            return;
        }
        $store = Store::withoutGlobalScopes()->find($holiday->store_id);
        // A store that someone closed by hand stays closed until they open it.
        if ($store && ($store->active || $store->paused_until)) {
            StoreBusyService::pauseUntil($store, Carbon::parse(self::day($holiday->last_day), AppClock::timezone())->addDay()->startOfDay());
        }
    }

    /** Someone opened the store during a holiday: it is over. */
    public static function endNow(int $storeId): void
    {
        $today = AppClock::now()->toDateString();
        StoreHoliday::where('store_id', $storeId)->whereNotNull('closed_at')->where('first_day', '<=', $today)->where('last_day', '>=', $today)->delete();
    }

    public static function day($date): string
    {
        return substr((string) $date, 0, 10);
    }
}
