<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\Category;
use App\Models\Item;
use App\Models\Store;
use App\Models\StoreFeed;
use App\Models\Translation;
use App\Services\Search\SearchQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * LC-3: the store app's Menu tab for a store of any size. The summary counts
 * the products per category, pages bring slim rows, and changes to many
 * products are one call.
 *
 * Everything starts from products(), so another store's product can neither
 * be read nor changed. Counts and page ids are answered from the index
 * idx_items_store_category alone; keep the columns used here in step with it.
 */
class StoreMenuService
{
    public const FILTERS = ['all', 'available', 'low', 'out'];
    /** The dashboard's list has these too: no stock, switched off by hand, no sales lately, no photo. */
    public const PANEL_FILTERS = [...self::FILTERS, 'ran_out', 'hidden', 'unsold', 'no_photo'];
    public const PER_PAGE = 50;
    /** Category id for products without a category. */
    public const OTHER = 0;

    private const CHUNK = 1000;
    /** How `items.variations` says a product has none, besides NULL. */
    private const NO_VARIATIONS = ['', '[]', 'null'];
    /** What `items.image` is without a photo, besides NULL. */
    public const NO_PHOTO = ['', 'def.png'];

    /** @var array<int, int>|null used category id => the top category it is shown under */
    private ?array $tops = null;
    private ?Collection $categories = null;

    public function __construct(private Store $store)
    {
    }

    /** The approved products of this store and nothing else. */
    private function products(): Builder
    {
        return Item::withoutGlobalScopes()->where('items.store_id', $this->store->id)->where('items.is_approved', 1);
    }

    /** "Low" is at or below this; null when this kind of store keeps no stock. */
    public function lowAt(): ?int
    {
        if (!config("module.{$this->store->module?->module_type}.stock")) {
            return null;
        }
        return max(0, (int) floor((float) $this->store->storeConfig?->minimum_stock_for_warning));
    }

    // ---------------------------------------------------------------- reading

    /**
     * Counts for the filter buttons and each category, in the store's own order.
     *
     * @param  bool  $withSubs  for the dashboard: also each category's used subcategories, as `subs`, and its own filters
     */
    public function summary(?string $search = null, bool $countable = false, ?string $type = null, bool $withSubs = false): array
    {
        $lowAt = $this->lowAt();
        $low = $lowAt === null ? '0' : "items.status = 1 AND COALESCE(items.stock, 0) <= $lowAt";
        $noStock = $lowAt === null ? '0' : 'COALESCE(items.stock, 0) <= 0';
        $keys = ['total', 'available', 'low', ...($withSubs ? ['ran_out', 'hidden'] : [])];
        $rows = $this->matching(['search' => $search, 'countable' => $countable, 'type' => $type])
            ->selectRaw("items.category_id, COUNT(*) AS total, SUM(items.status = 1) AS available, SUM($low) AS low"
                . ($withSubs ? ", SUM($noStock) AS ran_out, SUM(items.status = 0 AND NOT ($noStock)) AS hidden" : ''))
            ->groupBy('items.category_id')->toBase()->get();

        $categories = $this->categoriesOf($rows->pluck('category_id')->filter()->all());
        $counts = $subs = [];
        foreach ($rows as $row) {
            $top = $this->topOf($row->category_id, $categories);
            foreach ($keys as $key) {
                $counts[$top][$key] = ($counts[$top][$key] ?? 0) + (int) $row->$key;
            }
            if ($withSubs && $top !== self::OTHER && $top !== (int) $row->category_id) {
                $subs[$top][] = ['id' => (int) $row->category_id, 'name' => $categories->get($row->category_id)->name]
                    + array_map(intval(...), array_intersect_key((array) $row, array_flip($keys))) + ['out' => $row->total - $row->available];
            }
        }

        $shown = StoreCategoryService::sort($categories->only(array_keys($counts))->values(), StoreCategoryService::settings($this->store->id));
        $list = $shown->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name] + $counts[$c->id])->all();
        if (isset($counts[self::OTHER])) {
            $list[] = ['id' => self::OTHER, 'name' => null] + $counts[self::OTHER];
        }
        $list = array_map(fn ($c) => $c + ['out' => $c['total'] - $c['available']]
            + ($withSubs ? ['subs' => collect($subs[$c['id']] ?? [])->sortBy('name')->values()->all()] : []), $list);
        $sum = fn (string $key) => array_sum(array_column($list, $key));

        return [
            'total' => $sum('total'),
            'available' => $sum('available'),
            'low' => $sum('low'),
            'out' => $sum('out'),
            ...($withSubs ? ['ran_out' => $sum('ran_out'), 'hidden' => $sum('hidden')] : []),
            'low_at' => $lowAt,
            'low_names' => $sum('low') ? $this->lowNames() : [],
            // Stock count is offered when at least one product has a single stock number.
            'has_countable' => $lowAt !== null && $this->matching(['countable' => true])->exists(),
            // The next file from the store's till replaces a stock count made by hand.
            'live_feed' => $lowAt !== null && StoreFeed::where('store_id', $this->store->id)->where('mode', 'live')->exists(),
            'categories' => $list,
        ];
    }

    /** @param  array{category_id?: ?int, sub_category_id?: ?int, filter?: ?string, search?: ?string, type?: ?string, countable?: bool}  $rule */
    public function page(array $rule, int $page): array
    {
        $query = $this->matching($rule);
        // Ids first, so skipping to a far page never reads the skipped products.
        $ids = (clone $query)->orderByDesc('items.id')->forPage($page, self::PER_PAGE)->toBase()->pluck('items.id')->all();

        return ['total' => $query->count(), 'page' => $page, 'per_page' => self::PER_PAGE, 'items' => $this->rows($ids)];
    }

    /** Slim rows for these products of the store, newest first. */
    public function rows(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $items = $this->products()->whereIntegerInRaw('items.id', $ids)->orderByDesc('items.id')->toBase()
            ->get(['id', 'name', 'price', 'status', 'stock', 'variations', 'recommended', 'image', 'category_id', 'unavailable_since', 'available_again_at']);
        $names = $this->names($items->pluck('id')->all());
        $disks = DB::table('storages')->where('data_type', Item::class)->where('key', 'image')
            // data_id is text: comparing it with numbers would skip its index.
            ->whereIn('data_id', $items->pluck('id')->map(fn ($id) => (string) $id)->all())->pluck('value', 'data_id');
        $categories = $this->categoriesOf($items->pluck('category_id')->filter()->all());
        $images = app(ImageVariantService::class);
        $time = fn (?string $at) => $at ? Carbon::parse($at)->toIso8601String() : null;

        return $items->map(function ($i) use ($names, $disks, $categories, $images, $time) {
            $disk = $disks[$i->id] ?? 'public';
            return [
                'id' => $i->id,
                'name' => $names[$i->id] ?? $i->name,
                'price' => (float) $i->price,
                'status' => (int) $i->status,
                'stock' => (int) $i->stock,
                'has_variations' => self::hasVariations($i->variations),
                'recommended' => (int) $i->recommended,
                'category_id' => $this->topOf($i->category_id, $categories),
                'image' => Helpers::get_full_url('product', $i->image, $disk),
                'thumb' => $images->urls('product', $i->image, $disk)['webp']['thumb'] ?? null,
                'unavailable_since' => $time($i->unavailable_since),
                'available_again_at' => $time($i->available_again_at),
            ];
        })->all();
    }

    /** Products matching the category, filter button and search text together. */
    private function matching(array $rule): Builder
    {
        $query = $this->products();

        if (($rule['category_id'] ?? null) !== null) {
            $this->inCategory($query, (int) $rule['category_id']);
        }
        if (($rule['sub_category_id'] ?? null) !== null) {
            $query->where('items.category_id', (int) $rule['sub_category_id']);
        }
        if (in_array($rule['type'] ?? null, ['veg', 'non_veg'], true)) {
            $query->where('items.veg', $rule['type'] === 'veg' ? 1 : 0);
        }

        $filter = $rule['filter'] ?? 'all';
        $lowAt = in_array($filter, ['low', 'ran_out', 'hidden'], true) ? $this->lowAt() : null;
        match ($filter) {
            'available' => $query->where('items.status', 1),
            'out' => $query->where('items.status', 0),
            'low' => $lowAt === null
                ? $query->whereRaw('1 = 0')
                : $query->where('items.status', 1)->where(fn ($q) => $q->where('items.stock', '<=', $lowAt)->orWhereNull('items.stock')),
            'ran_out' => $lowAt === null ? $query->whereRaw('1 = 0') : $query->whereRaw('COALESCE(items.stock, 0) <= 0'),
            'hidden' => $query->where('items.status', 0)->when($lowAt !== null, fn ($q) => $q->where('items.stock', '>', 0)),
            'unsold' => $query->where('items.status', 1)->where('items.created_at', '<', now()->subDays(StoreStockSpeed::UNSOLD_DAYS))
                ->whereIntegerNotInRaw('items.id', (new StoreStockSpeed($this->store))->soldLately()),
            'no_photo' => $query->where(fn ($q) => $q->whereNull('items.image')->orWhereIn('items.image', self::NO_PHOTO)),
            default => null,
        };

        if (!empty($rule['countable'])) {
            $query->where(fn ($q) => $q->whereNull('items.variations')->orWhereIn('items.variations', self::NO_VARIATIONS));
        }

        // A barcode that is known finds its product and nothing else.
        if ($scanned = $this->withBarcode($rule['search'] ?? null)) {
            return $query->whereIntegerInRaw('items.id', $scanned);
        }
        // Every word, in the name as saved or in any of its translations.
        foreach (SearchQuery::fromString($rule['search'] ?? null)->terms() as $term) {
            $like = SearchQuery::contains($term);
            $query->where(fn ($q) => $q->where('items.name', 'like', $like)
                ->orWhereExists(fn ($t) => $t->from('translations')->whereColumn('translations.translationable_id', 'items.id')
                    ->where('translations.translationable_type', Item::class)->where('translations.key', 'name')
                    ->where('translations.value', 'like', $like)));
        }
        return $query;
    }

    private function inCategory(Builder $query, int $category): void
    {
        if ($this->tops === null) {
            $used = $this->products()->whereNotNull('items.category_id')->distinct()->toBase()->pluck('items.category_id')->all();
            $categories = $this->categoriesOf($used);
            $this->tops = [];
            foreach ($used as $id) {
                $this->tops[$id] = $this->topOf($id, $categories);
            }
        }
        $ids = array_keys($this->tops, $category, true);
        $query->where(function ($q) use ($ids, $category) {
            $q->whereIntegerInRaw('items.category_id', $ids);
            if ($category === self::OTHER) {
                $q->orWhereNull('items.category_id');
            }
        });
    }

    /** At least these categories and their parents, by id; each is read once per request. */
    private function categoriesOf(array $ids): Collection
    {
        $this->categories ??= collect();
        $load = function ($ids) {
            $missing = collect($ids)->filter()->unique()->reject(fn ($id) => $this->categories->has($id));
            if ($missing->isNotEmpty()) {
                $this->categories = $this->categories->union(Category::whereIn('id', $missing->values())->get()->keyBy('id')->toBase());
            }
        };
        $load($ids);
        $load($this->categories->only($ids)->pluck('parent_id'));
        return $this->categories;
    }

    private function topOf($id, Collection $categories): int
    {
        $category = $id ? $categories->get($id) : null;
        if (!$category) {
            return self::OTHER;
        }
        return $category->parent_id && $categories->has($category->parent_id) ? $category->parent_id : $category->id;
    }

    /** @return array<int, string> item id => name in the current language */
    private function names(array $ids): array
    {
        return Translation::where('translationable_type', Item::class)->where('locale', app()->getLocale())->where('key', 'name')
            ->whereIntegerInRaw('translationable_id', $ids)->toBase()->pluck('value', 'translationable_id')->all();
    }

    /** How many products are running low, without the rest of the summary. */
    public function lowCount(): int
    {
        return $this->lowAt() === null ? 0 : $this->matching(['filter' => 'low'])->count();
    }

    /** The first few products with these words in their name, or with this barcode. */
    public function find(string $search, int $limit): array
    {
        return SearchQuery::fromString($search)->isEmpty() ? [] : $this->rows($this->matching(['search' => $search])->orderByDesc('items.id')->limit($limit)->toBase()->pluck('items.id')->all());
    }

    /** Ids of this store's products with this barcode: typed when they were added, in the catalogue, or in the till's file. */
    public function withBarcode(?string $typed): array
    {
        $barcodes = self::barcodes($typed);
        if (!$barcodes) {
            return [];
        }
        $products = $this->products()->select('items.id')->toBase();

        return (clone $products)->whereIn('items.barcode', $barcodes)->pluck('id')
            ->merge((clone $products)->whereIn('items.catalog_product_id', DB::table('catalog_products')->whereIn('barcode', $barcodes)->select('id'))->pluck('id'))
            ->merge((clone $products)->whereIn('items.id', DB::table('store_feed_products')->join('store_feeds', 'store_feeds.id', '=', 'store_feed_products.store_feed_id')
                ->where('store_feeds.store_id', $this->store->id)->whereIn('store_feed_products.barcode', $barcodes)->whereNotNull('item_id')->select('item_id'))->pluck('id'))
            ->unique()->values()->all();
    }

    /** The ways the same barcode is written, the one we save first; none when it is not a barcode. Zeros in front come and go between scanners. */
    public static function barcodes(?string $typed): array
    {
        $plain = preg_match('/^[\p{Nd}\s-]{6,40}$/u', trim((string) $typed)) ? StoreFeedReader::barcode($typed) : null;

        return $plain === null || strlen($plain) < 5 ? [] : [$plain, "0$plain", "00$plain", "000$plain"];
    }

    /** The two lowest, for the "running low" banner. */
    public function lowNames(): array
    {
        $low = $this->matching(['filter' => 'low'])->orderBy('items.stock')->limit(2)->toBase()->pluck('items.name', 'items.id')->all();
        return array_values(array_replace($low, $this->names(array_keys($low))));
    }

    private static function hasVariations(?string $variations): bool
    {
        return $variations !== null && !in_array($variations, self::NO_VARIATIONS, true);
    }

    // --------------------------------------------------------------- changing

    /**
     * Ids of the products a "select all" covers.
     *
     * @param  int[]  $except  products unticked by hand
     */
    public function idsMatching(array $rule, array $except = []): array
    {
        return $this->matching($rule)->toBase()->pluck('items.id')->diff($except)->values()->all();
    }

    /** How many more products may be switched on; null when there is no limit. */
    public function roomToSwitchOn(): ?int
    {
        $over = $this->store->product_uploaad_check;
        return is_numeric($over) ? max(0, -(int) $over) : null;
    }

    /**
     * Switches products on, or off for a while. Products already in that state
     * are left alone, so an undo with the returned ids restores exactly what changed.
     *
     * @return array{ids: int[], available_again_at: ?Carbon}|null null: the package does not allow that many
     */
    public function setStatus(array $ids, bool $on, string $for = 'manual'): ?array
    {
        $backAt = $on ? null : ItemAvailabilityService::backAt($this->store, $for);

        return DB::transaction(function () use ($ids, $on, $backAt) {
            $changed = [];
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                array_push($changed, ...$this->products()->whereIntegerInRaw('items.id', $chunk)
                    ->where('items.status', $on ? 0 : 1)->lockForUpdate()->toBase()->pluck('items.id')->all());
            }
            $room = $on ? $this->roomToSwitchOn() : null;
            if ($room !== null && count($changed) > $room) {
                return null;
            }
            foreach (array_chunk($changed, self::CHUNK) as $chunk) {
                $this->products()->whereIntegerInRaw('items.id', $chunk)->update([
                    'status' => $on ? 1 : 0,
                    'unavailable_since' => $on ? null : now(),
                    'available_again_at' => $backAt,
                ]);
            }
            return ['ids' => $changed, 'available_again_at' => $changed ? $backAt : null];
        });
    }

    /**
     * Saves a stock count. A product counted at 0 comes off the menu; one that
     * was off at 0 and has stock again goes back on, if the package has room.
     *
     * @param  array<int, int>  $counts  item id => stock
     * @return array{saved: list<array{id: int, stock: int, status: int}>, failed: list<array{id: int, reason: string}>}
     */
    public function saveStock(array $counts): array
    {
        return DB::transaction(function () use ($counts) {
            $items = $this->products()->whereIntegerInRaw('items.id', array_keys($counts))->lockForUpdate()->toBase()
                ->get(['id', 'stock', 'status', 'variations'])->keyBy('id');
            $room = $this->roomToSwitchOn();
            $saved = $failed = [];
            foreach ($counts as $id => $stock) {
                $item = $items->get($id);
                if (!$item || self::hasVariations($item->variations)) {
                    $failed[] = ['id' => $id, 'reason' => $item ? 'has_variations' : 'not_found'];
                    continue;
                }
                $change = ['stock' => $stock];
                $status = (int) $item->status;
                if ($stock === 0 && $status === 1) {
                    $status = 0;
                    $change += ['status' => 0, 'unavailable_since' => now(), 'available_again_at' => null];
                } elseif ($stock > 0 && $status === 0 && (int) $item->stock <= 0 && ($room === null || $room > 0)) {
                    $status = 1;
                    $room = $room === null ? null : $room - 1;
                    $change += ['status' => 1, 'unavailable_since' => null, 'available_again_at' => null];
                }
                $this->products()->where('items.id', $id)->update($change);
                StoreTips::stockChanged($id, $this->store->id, (int) $item->stock, $stock);
                $saved[] = ['id' => $id, 'stock' => $stock, 'status' => $status];
            }
            return ['saved' => $saved, 'failed' => $failed];
        });
    }
}
