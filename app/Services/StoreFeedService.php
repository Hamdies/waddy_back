<?php

namespace App\Services;

use App\Models\CatalogProduct;
use App\Models\StoreFeed;
use App\Models\StoreFeedFile;
use App\Models\StoreFeedProduct;
use App\Support\AppClock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Applies a grocer's price and stock file to their listings.
 *
 * Writes only price, discount and stock, and only where they differ. Names,
 * photos and status are never touched: an item the store hid stays hidden,
 * and running out is stock 0, not status 0.
 *
 * In test mode everything is worked out and reported, and no listing changes.
 */
class StoreFeedService
{
    private const CHUNK = 200;

    /** Rows kept in a file's report; the counts are always complete. */
    private const REPORT_ROWS = 500;

    /** Listings created per file, so the first file cannot run past the job's timeout. */
    private const NEW_LISTINGS = 300;

    public function __construct(private CatalogService $catalog)
    {
    }

    public function process(StoreFeedFile $file, bool $force = false): StoreFeedFile
    {
        // Two files for one store at once would each compare against half-written numbers.
        return Cache::lock('store-feed:' . $file->store_feed_id, 600)
            ->block(60, fn () => $this->run($file, $force));
    }

    private function run(StoreFeedFile $file, bool $force): StoreFeedFile
    {
        $feed = $file->feed()->firstOrFail();
        if ($feed->mode === 'off') {
            return $this->finish($file, 'ignored', 'This feed is switched off.');
        }
        if ($feed->mode === 'live' && $feed->last_snapshot_at && $file->snapshot_at?->lt($feed->last_snapshot_at)) {
            return $this->finish($file, 'ignored', 'A newer file was already applied.');
        }

        $read = StoreFeedReader::read(Storage::disk('local')->path($file->path), pathinfo($file->original_name, PATHINFO_EXTENSION));
        if ($read['error']) {
            return $this->finish($file, 'rejected', $read['error']);
        }
        if ($read['total'] === 0) {
            return $this->finish($file, 'rejected', 'The file has column names but no products.');
        }

        [$rows, $otherBranch, $error] = self::forBranch($read['rows'], $feed->external_store_no);
        if ($error) {
            return $this->finish($file, 'rejected', $error);
        }

        $this->remember($feed, $rows);
        $matched = $this->match($feed, $rows);
        // In the file but unreadable is not the same as missing from it.
        $unread = array_filter(array_map(fn ($issue) => StoreFeedReader::barcode($issue['barcode']), $read['issues']));
        $plan = $this->plan($feed, $file, $matched['linked'], $unread, $force);

        $counts = [
            'rows' => $read['total'],
            'valid' => count($rows),
            'other_branch' => $otherBranch,
            'issues' => count($read['issues']),
            'matched' => count($matched['linked']),
            'review' => $matched['review'],
            'ignored' => $matched['ignored'],
            'new_listings' => count($matched['new']),
            'changed' => count($plan['changes']),
            'price_held' => count($plan['held']),
            'now_out' => $plan['now_out'],
            'missing' => $plan['missing'],
        ];
        $report = [
            'issues' => array_slice($read['issues'], 0, self::REPORT_ROWS),
            'held' => array_slice($plan['held'], 0, self::REPORT_ROWS),
            'changes' => array_slice($plan['changes'], 0, self::REPORT_ROWS),
            'problems' => array_slice($plan['problems'], 0, self::REPORT_ROWS),
        ];

        $reason = $force ? null : self::holdReason($counts, $plan['in_stock_before'], $feed->is_full_list ? $feed->last_row_count : null);
        if ($reason) {
            return $this->finish($file, 'held', $reason, $counts, $report);
        }
        if ($feed->mode !== 'live') {
            $feed->update(['last_row_count' => count($rows)]);

            return $this->finish($file, 'tested', 'Test mode: nothing was changed.', $counts, $report);
        }

        $this->apply($plan['changes']);
        $counts['new_listings'] = $this->addListings($feed, $matched['new']);
        $feed->update(['last_row_count' => count($rows), 'last_snapshot_at' => $file->snapshot_at]);

        return $this->finish($file, 'applied', null, $counts, $report);
    }

    /**
     * Keeps this branch's rows.
     *
     * @return array{0: array, 1: int, 2: ?string} rows, how many were for other branches, error
     */
    public static function forBranch(array $rows, ?string $storeNo): array
    {
        $wanted = trim((string) $storeNo);
        if ($wanted === '') {
            $branches = array_values(array_unique(array_column($rows, 'store_no')));

            return count($branches) > 1
                ? [[], 0, 'The file covers several branches (' . implode(', ', array_slice($branches, 0, 5)) . '). Set this store\'s Store No first.']
                : [$rows, 0, null];
        }
        // A file without the column is trusted to be this branch's own.
        $kept = array_values(array_filter($rows, fn ($r) => $r['store_no'] === '' || strcasecmp($r['store_no'], $wanted) === 0));

        return $rows && !$kept
            ? [[], count($rows), "No rows for Store No {$wanted} in this file."]
            : [$kept, count($rows) - count($kept), null];
    }

    /** Why a whole file needs a person first, or null. */
    public static function holdReason(array $counts, int $inStockBefore, ?int $lastRowCount): ?string
    {
        $bad = $counts['rows'] - $counts['valid'] - $counts['other_branch'];
        if ($bad >= 10 && $bad > $counts['rows'] * 0.3) {
            return "{$bad} of {$counts['rows']} rows could not be read.";
        }
        if ($lastRowCount && $counts['valid'] < $lastRowCount * 0.5) {
            return "Only {$counts['valid']} products; the last file had {$lastRowCount}.";
        }
        if ($counts['price_held'] >= 5 && $counts['price_held'] > $counts['matched'] * 0.2) {
            return "{$counts['price_held']} prices changed by more than the limit.";
        }
        if ($counts['now_out'] >= 20 && $counts['now_out'] > $inStockBefore * 0.5) {
            return "{$counts['now_out']} products would go out of stock at once.";
        }

        return null;
    }

    /** What the file says is left, minus our orders the till has not seen, minus the buffer. */
    public static function sellableStock(array $row, StoreFeed $feed, int $openQuantity): ?int
    {
        if ($row['available'] !== null) {
            return $row['available'] ? $feed->yes_stock : 0;
        }
        if ($row['stock'] === null) {
            return null;
        }
        if ($feed->stock_type === 'yes_no') {
            return $row['stock'] > 0 ? $feed->yes_stock : 0;
        }
        $left = $row['stock'] - $openQuantity;

        return $left <= $feed->stock_buffer ? 0 : $left;
    }

    /**
     * What one row changes on one listing.
     *
     * @return array{update: array, held: ?float} held = the price change in percent, when too big
     */
    public static function decide(array $row, object $item, StoreFeed $feed, int $openQuantity, bool $force): array
    {
        $update = [];
        $stock = self::sellableStock($row, $feed, $openQuantity);
        if ($stock !== null && $stock !== (int) $item->stock) {
            $update['stock'] = $stock;
        }

        $price = $row['original'] ?? $row['final'];
        $discount = round($price - $row['final'], 3);
        $current = self::finalPrice($item);
        $change = $current > 0 ? abs($row['final'] - $current) / $current * 100 : 0;
        if (!$force && $change > $feed->max_price_change) {
            return ['update' => $update, 'held' => round($change, 1)];
        }

        if (abs($price - (float) $item->price) >= 0.001) {
            $update['price'] = $price;
        }
        $sameDiscount = $discount > 0
            ? $item->discount_type === 'amount' && abs($discount - (float) $item->discount) < 0.001
            : (float) $item->discount == 0;
        if (!$sameDiscount) {
            $update['discount'] = $discount;
            $update['discount_type'] = 'amount';
        }

        return ['update' => $update, 'held' => null];
    }

    public static function finalPrice(object $item): float
    {
        $price = (float) $item->price;
        $discount = (float) $item->discount;

        return round($price - ($item->discount_type === 'percent' ? $price * $discount / 100 : $discount), 3);
    }

    /** Every barcode in the file gets a row, so new ones show up for review. */
    private function remember(StoreFeed $feed, array $rows): void
    {
        $now = now();
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('store_feed_products')->upsert(array_map(fn ($row) => [
                'store_feed_id' => $feed->id,
                'barcode' => $row['barcode'],
                'name' => $row['name'],
                'last_price' => $row['final'],
                'last_stock' => $row['stock'] ?? ($row['available'] === null ? null : (int) $row['available']),
                'last_seen_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk), ['store_feed_id', 'barcode'], ['name', 'last_price', 'last_stock', 'last_seen_at', 'updated_at']);
        }
    }

    /**
     * Finds each row's listing: the match we remember, else the catalogue's
     * barcode. A catalogue product the store does not list yet becomes a new
     * listing, if it has a photo.
     */
    private function match(StoreFeed $feed, array $rows): array
    {
        $storeItems = DB::table('items')->where('store_id', $feed->store_id)->get(['id', 'catalog_product_id']);
        $itemIds = $storeItems->pluck('id', 'id');
        $itemByCatalog = $storeItems->whereNotNull('catalog_product_id')->pluck('id', 'catalog_product_id');
        $known = StoreFeedProduct::where('store_feed_id', $feed->id)->get()->keyBy(fn ($p) => (string) $p->barcode);
        $taken = $known->pluck('item_id')->filter()->flip();

        $moduleId = DB::table('stores')->where('id', $feed->store_id)->value('module_id');
        $catalog = CatalogProduct::where('module_id', $moduleId)->active()->get(['id', 'barcode', 'image', 'module_id']);
        $catalogById = $catalog->keyBy('id');
        $catalogByBarcode = $catalog->whereNotNull('barcode')->keyBy(fn ($p) => (string) StoreFeedReader::barcode($p->barcode));

        $linked = $new = [];
        $review = $ignored = 0;
        foreach ($rows as $row) {
            $product = $known[$row['barcode']];
            if ($product->ignored) {
                $ignored++;
                continue;
            }
            // The listing was deleted since: forget it and match again.
            if ($product->item_id && !isset($itemIds[$product->item_id])) {
                $product->update(['item_id' => null]);
            }
            if (!$product->item_id) {
                $entry = $product->catalog_product_id
                    ? $catalogById->get($product->catalog_product_id)
                    : $catalogByBarcode->get($row['barcode']);
                $itemId = $entry ? $itemByCatalog->get($entry->id) : null;
                if ($itemId && !isset($taken[$itemId])) {
                    $product->update(['item_id' => $itemId]);
                    $taken[$itemId] = true;
                } elseif ($entry && !$itemId && $entry->image && $entry->image !== 'def.png') {
                    $new[] = ['row' => $row, 'catalog_id' => $entry->id, 'feed_product_id' => $product->id];
                    continue;
                } else {
                    $review++;
                    continue;
                }
            }
            $linked[$product->item_id] = $row;
        }

        return compact('linked', 'new', 'review', 'ignored');
    }

    /**
     * @param array<int, array> $linked item id => file row
     * @param array<int, string> $unread barcodes the file has but whose row could not be used
     */
    private function plan(StoreFeed $feed, StoreFeedFile $file, array $linked, array $unread, bool $force): array
    {
        $plan = ['changes' => [], 'held' => [], 'problems' => [], 'now_out' => 0, 'missing' => 0, 'in_stock_before' => 0];
        $columns = ['id', 'name', 'price', 'discount', 'discount_type', 'stock', 'variations'];

        foreach (array_chunk(array_keys($linked), self::CHUNK) as $ids) {
            $open = $this->openQuantities($feed, $ids, $file->snapshot_at ?? $file->created_at);
            foreach (DB::table('items')->whereIn('id', $ids)->get($columns) as $item) {
                $row = $linked[$item->id];
                $base = ['item_id' => $item->id, 'barcode' => $row['barcode'], 'name' => $item->name];
                if ($item->stock > 0) {
                    $plan['in_stock_before']++;
                }
                // One barcode cannot say which size or colour it is.
                if (!empty(json_decode((string) $item->variations, true))) {
                    $plan['problems'][] = $base + ['reason' => 'This product has variations; update it by hand'];
                    continue;
                }
                $decision = self::decide($row, $item, $feed, (int) ($open[$item->id] ?? 0), $force);
                if ($decision['held'] !== null) {
                    $plan['held'][] = $base + ['from' => self::finalPrice($item), 'to' => $row['final'], 'percent' => $decision['held']];
                }
                if ($decision['update']) {
                    $plan['changes'][] = $this->change($base, $item, $decision['update']);
                    if ($item->stock > 0 && ($decision['update']['stock'] ?? null) === 0) {
                        $plan['now_out']++;
                    }
                }
            }
        }

        if ($feed->is_full_list) {
            $missing = DB::table('store_feed_products')
                ->join('items', 'items.id', '=', 'store_feed_products.item_id')
                ->where('store_feed_products.store_feed_id', $feed->id)
                ->where('store_feed_products.ignored', false)
                ->where('items.stock', '>', 0)
                ->get(['items.id', 'items.name', 'items.price', 'items.discount', 'items.discount_type', 'items.stock', 'store_feed_products.barcode']);
            foreach ($missing as $item) {
                if (isset($linked[$item->id]) || in_array((string) $item->barcode, $unread, true)) {
                    continue;
                }
                $plan['changes'][] = $this->change(['item_id' => $item->id, 'barcode' => $item->barcode, 'name' => $item->name], $item, ['stock' => 0]);
                $plan['in_stock_before']++;
                $plan['now_out']++;
                $plan['missing']++;
            }
        }

        return $plan;
    }

    private function change(array $base, object $item, array $update): array
    {
        return $base + [
            'update' => $update,
            'before' => array_intersect_key((array) $item, $update),
        ];
    }

    /**
     * How many of each item our customers ordered that the grocer's till did
     * not know about when it made the file.
     *
     * @return array<int, int> item id => quantity
     */
    public function openQuantities(StoreFeed $feed, array $itemIds, Carbon $snapshot): array
    {
        $query = DB::table('order_details')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->where('orders.store_id', $feed->store_id)
            ->whereIn('order_details.item_id', $itemIds)
            ->whereNotIn('orders.order_status', ['canceled', 'failed']);

        if ($feed->till_timing === 'end_of_day') {
            $dayStart = $snapshot->copy()->setTimezone(AppClock::timezone())->startOfDay()->setTimezone(AppClock::storageTimezone());
            $query->where('orders.created_at', '>=', $dayStart);
        } else {
            // A step can be skipped, so the next one stands in for it.
            $rungUp = $feed->till_timing === 'pickup'
                ? 'COALESCE(orders.picked_up, orders.delivered)'
                : 'COALESCE(orders.handover, orders.picked_up, orders.delivered)';
            // Two days back: an order stuck open for longer is not holding stock.
            $query->where('orders.created_at', '>=', $snapshot->copy()->subDays(2))
                ->where(fn ($q) => $q->whereRaw("{$rungUp} IS NULL")
                    ->orWhereRaw("{$rungUp} > ?", [$snapshot->format('Y-m-d H:i:s')]));
        }

        return $query->groupBy('order_details.item_id')
            ->selectRaw('order_details.item_id, SUM(order_details.quantity) AS quantity')
            ->pluck('quantity', 'item_id')
            ->map(fn ($quantity) => (int) $quantity)
            ->all();
    }

    private function apply(array $changes): void
    {
        foreach (array_chunk($changes, self::CHUNK) as $chunk) {
            DB::transaction(function () use ($chunk) {
                foreach ($chunk as $change) {
                    DB::table('items')->where('id', $change['item_id'])->update($change['update'] + ['updated_at' => now()]);
                }
            });
        }
    }

    private function addListings(StoreFeed $feed, array $new): int
    {
        $added = 0;
        foreach (array_slice($new, 0, self::NEW_LISTINGS) as $entry) {
            $row = $entry['row'];
            $price = $row['original'] ?? $row['final'];
            $item = $this->catalog->addListing(
                CatalogProduct::findOrFail($entry['catalog_id']),
                $feed->store_id,
                $price,
                self::sellableStock($row, $feed, 0) ?? 0,
                round($price - $row['final'], 3),
                'amount'
            );
            if ($item) {
                StoreFeedProduct::where('id', $entry['feed_product_id'])->update(['item_id' => $item->id]);
                $added++;
            }
        }

        return $added;
    }

    private function finish(StoreFeedFile $file, string $status, ?string $message, ?array $counts = null, ?array $report = null): StoreFeedFile
    {
        $file->update(compact('status', 'message', 'counts', 'report') + ['processed_at' => now()]);

        return $file;
    }

    /**
     * Listings that might be this barcode, best first. Only ever suggested:
     * a wrong match would sell one product at another's price.
     */
    public static function suggestions(string $name, Collection $candidates, int $limit = 5): Collection
    {
        $wanted = CatalogMatcher::normalize($name);

        return $candidates
            ->map(function ($candidate) use ($wanted) {
                $normalized = $candidate->normalized ??= CatalogMatcher::normalize($candidate->name);
                $score = $normalized === $wanted ? 2.0 : (CatalogMatcher::isPossibleMatch($normalized, $wanted)
                    ? CatalogMatcher::similarity($normalized, $wanted) : 0.0);

                return ['id' => $candidate->id, 'name' => $candidate->name, 'score' => $score];
            })
            ->filter(fn ($c) => $c['score'] > 0)
            ->sortByDesc('score')
            ->take($limit)
            ->values();
    }
}
