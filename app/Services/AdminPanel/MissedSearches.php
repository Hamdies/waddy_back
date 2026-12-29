<?php

namespace App\Services\AdminPanel;

use App\Models\Item;
use App\Models\Store;
use App\Models\Zone;
use App\Services\Search\CustomerSearches;
use App\Services\Search\SearchQuery;
use App\Services\StoreTips;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What several customers of one area looked for this week and no store there
 * sells (AD-7). Searches inside one store are not here: that store's own
 * dashboard says them. Nobody is named, only counted.
 */
class MissedSearches
{
    public const DAYS = 7;

    /** Different people who searched the same. */
    public const PEOPLE = 3;

    /** The most searched ones, so counting stays short however much is searched. */
    private const LOOKED_AT = 50;

    private const KEY = 'admin_missed_searches';
    private const FRESH_MINUTES = 60;

    /** What the admin put away is kept with the stores' own, under no store. */
    private const WADDY = 0;

    /** @return list<array{words: string, people: int, module: int, zones: list<int>, zone: string, last: string, stores: int}> */
    public static function rows(): array
    {
        return self::mine(self::last() ?? self::count());
    }

    /** The same without ever waiting: empty until somebody counted. */
    public static function ready(): array
    {
        return self::mine(self::last() ?? []);
    }

    /**
     * The last count. When it is an hour old, or there is none, it is counted again
     * after the page has gone out: with 30,000 products that takes some seconds.
     */
    private static function last(): ?array
    {
        $last = Cache::get(self::KEY);
        $old = fn (?array $count) => ($count['at'] ?? 0) < now()->subMinutes(self::FRESH_MINUTES)->timestamp;
        if ($old($last) && Cache::add(self::KEY . '_counting', true, now()->addMinutes(5))) {
            dispatch(fn () => rescue(fn () => $old(Cache::get(self::KEY)) && self::count(), report: false))->afterResponse();
        }

        return $last['rows'] ?? null;
    }

    private static function count(): array
    {
        $rows = self::find();
        Cache::put(self::KEY, ['at' => now()->timestamp, 'rows' => $rows], now()->addDays(2));
        Cache::forget(self::KEY . '_counting');

        return $rows;
    }

    public static function hide(string $words): void
    {
        StoreTips::skip(self::WADDY, CustomerSearches::tip($words));
    }

    public static function showAgain(string $words): void
    {
        DB::table('store_skipped_tips')->where('store_id', self::WADDY)->where('tip', CustomerSearches::tip($words))->delete();
    }

    /** @return list<string> */
    public static function hidden(): array
    {
        return array_values(array_map(fn ($tip) => mb_substr($tip, mb_strlen(CustomerSearches::tip(''))), StoreTips::skipped(self::WADDY)));
    }

    /** Without what was put away, and for somebody of one zone only that zone. */
    private static function mine(array $rows): array
    {
        $hidden = self::hidden();
        $zone = Scope::adminZone();

        return array_values(array_filter($rows, fn ($row) => !in_array($row['words'], $hidden, true) && (!$zone || in_array((int) $zone, $row['zones'], true))));
    }

    private static function find(): array
    {
        $searches = DB::table('customer_searches')->where('updated_at', '>=', now()->subDays(self::DAYS))->whereNull('store_id')->whereNotNull('module_id')
            ->groupBy('words', 'module_id', 'zones')->selectRaw('words, module_id, zones, COUNT(DISTINCT who) AS people, MAX(updated_at) AS last')->havingRaw('COUNT(DISTINCT who) >= ?', [self::PEOPLE])
            ->orderByDesc('people')->orderBy('words')->limit(self::LOOKED_AT)->get();
        $names = Zone::withoutGlobalScopes()->get(['id', 'name', 'display_name'])->mapWithKeys(fn ($zone) => [$zone->id => $zone->display_name ?: $zone->name]);

        $rows = [];
        foreach ($searches as $search) {
            $zones = array_map(intval(...), explode(',', trim($search->zones, ',')));
            $stores = Store::withoutGlobalScopes()->where('module_id', $search->module_id)->whereIn('zone_id', $zones)->where('status', 1)->pluck('id');
            $words = SearchQuery::fromString($search->words);
            // The name of a store is not something to sell.
            if ($stores->isEmpty() || CustomerSearches::sold(Item::withoutGlobalScopes()->whereIn('store_id', $stores)->where('status', 1), $words) || CustomerSearches::isStore(Store::withoutGlobalScopes()->whereIn('zone_id', $zones), $words)) {
                continue;
            }
            $rows[] = ['words' => $search->words, 'people' => (int) $search->people, 'module' => (int) $search->module_id, 'zones' => $zones, 'zone' => collect($zones)->map(fn ($zone) => $names[$zone] ?? null)->filter()->implode(__('panel.comma')), 'last' => (string) $search->last, 'stores' => $stores->count()];
        }

        return $rows;
    }
}
