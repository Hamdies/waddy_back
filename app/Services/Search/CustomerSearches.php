<?php

namespace App\Services\Search;

use App\Models\Item;
use App\Models\Store;
use App\Services\StoreTips;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What customers search for, kept for two weeks, and what a store could sell of
 * it but does not (RD-7). Written after the answer has gone out, so a search is
 * not slower for it, and never stops one.
 */
class CustomerSearches
{
    private const KEPT_DAYS = 14;
    private const LOOKS_BACK_DAYS = 7;
    /** Letters typed within this long are one search. */
    private const TYPING_MINUTES = 3;
    private const SHORTEST = 3;
    private const LONGEST = 40;
    /** Different people who searched the same. */
    private const PEOPLE = 3;
    private const LOOKED_AT = 10;

    private const ITEM_TEXT = ['translations' => 'value', 'tags' => 'tag', 'category' => 'name'];

    /** @param  int|null  $module  the kind of store the search was in, or the one its results were in */
    public static function note(Request $request, ?int $module): void
    {
        $words = mb_strtolower(SearchQuery::fromString($request['name'])->text());
        $zones = array_filter((array) json_decode((string) $request->header('zoneId'), true), 'is_numeric');
        $store = is_numeric($request['store_id']) ? (int) $request['store_id'] : null;
        if (!$zones || (!$module && !$store) || ItemSearch::page($request['offset']) > 1 || !self::isWords($words)) {
            return;
        }
        $person = auth('api')->id() ?? $request->ip() . $request->userAgent();
        $row = ['who' => hash_hmac('sha1', (string) $person, (string) config('app.key')), 'words' => $words, 'zones' => substr(',' . implode(',', array_map(intval(...), $zones)) . ',', 0, 100), 'module_id' => $module, 'store_id' => $store];
        dispatch(fn () => rescue(fn () => self::keep($row), report: false))->afterResponse();
    }

    private static function isWords(string $words): bool
    {
        return mb_strlen($words) >= self::SHORTEST && mb_strlen($words) <= self::LONGEST && preg_match('/\p{L}{2}/u', $words);
    }

    private static function keep(array $row): void
    {
        $last = DB::table('customer_searches')->where('who', $row['who'])->where('updated_at', '>=', now()->subMinutes(self::TYPING_MINUTES))->orderByDesc('id')->first(['id', 'words', 'store_id']);
        // "oat", "oat m", "oat milk": the app asks while someone types.
        if ($last && $last->store_id == $row['store_id'] && (str_starts_with($row['words'], $last->words) || str_starts_with($last->words, $row['words']))) {
            $longer = mb_strlen($row['words']) >= mb_strlen($last->words) ? $row : [];
            DB::table('customer_searches')->where('id', $last->id)->update($longer + ['updated_at' => now()]);

            return;
        }
        DB::table('customer_searches')->insert($row + ['created_at' => now(), 'updated_at' => now()]);
    }

    public static function forgetOld(): void
    {
        DB::table('customer_searches')->where('updated_at', '<', now()->subDays(self::KEPT_DAYS))->delete();
    }

    /**
     * What several people looked for near this store, or in it, and it does not sell.
     *
     * @return array{words: string, people: int}|null
     */
    public static function missing(Store $store): ?array
    {
        return Cache::remember(self::key($store->id), now()->addHour(), fn () => self::find($store) ?? []) ?: null;
    }

    /** After a product is added or renamed, or a tip put away. */
    public static function look(int $store): void
    {
        Cache::forget(self::key($store));
    }

    private static function key(int $store): string
    {
        return "store_missed_search_$store";
    }

    private static function find(Store $store): ?array
    {
        $skipped = StoreTips::skipped($store->id);
        $searches = DB::table('customer_searches')->where('updated_at', '>=', now()->subDays(self::LOOKS_BACK_DAYS))
            ->where(fn ($query) => $query->where('store_id', $store->id)
                ->orWhere(fn ($near) => $near->whereNull('store_id')->where('module_id', $store->module_id)->where('zones', 'like', "%,$store->zone_id,%")))
            ->groupBy('words')->selectRaw('words, COUNT(DISTINCT who) AS people')->havingRaw('COUNT(DISTINCT who) >= ?', [self::PEOPLE])
            ->orderByDesc('people')->orderBy('words')->limit(self::LOOKED_AT + count($skipped))->get();

        foreach ($searches as $search) {
            $words = SearchQuery::fromString($search->words);
            if (in_array(self::tip($search->words), $skipped, true)) {
                continue;
            }
            $sold = ItemSearch::applyTextMatch(Item::withoutGlobalScopes()->where('store_id', $store->id), $words, ['items.name'], self::ITEM_TEXT)->exists();
            // The name of a store is not something to sell.
            if (!$sold && !ItemSearch::applyTextMatch(Store::withoutGlobalScopes()->where('zone_id', $store->zone_id), $words, ['stores.name'], ['translations' => 'value'])->exists()) {
                return ['words' => $search->words, 'people' => (int) $search->people];
            }
        }

        return null;
    }

    public static function tip(string $words): string
    {
        return "search:$words";
    }
}
