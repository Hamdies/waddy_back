<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Models\Category;
use App\Models\Item;
use App\Models\Store;
use App\Services\ImageVariantService;
use App\Services\Search\SearchQuery;
use App\Services\StoreMenuService;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The products of all stores in one list (AD-5). One store's list is the store dashboard's own page, see Support\ActingStore. */
class ProductDesk
{
    public const PER_PAGE = 50;
    public const SHOWS = ['all', 'low', 'ran_out', 'hidden', 'no_photo'];
    public const SORTS = ['new', 'sold'];

    /** Products that are not waiting for approval, in the person's zone. */
    private static function products(): Builder
    {
        return DB::table('items as i')->join('stores as s', 's.id', '=', 'i.store_id')->leftJoin('store_configs as c', 'c.store_id', '=', 'i.store_id')
            ->where('i.is_approved', 1)->when(Scope::adminZone(), fn ($q, $zone) => $q->where('s.zone_id', $zone));
    }

    /** @param  array{show: string, kind: ?string, zone: ?int, typed: string}  $with */
    public static function filtered(array $with, bool $shown = true): Builder
    {
        $query = self::products()->when(Scope::ids($with['kind'] ?? ''), fn ($q, $ids) => $q->whereIn('i.module_id', $ids))->when($with['zone'], fn ($q, $zone) => $q->where('s.zone_id', $zone));
        self::named($query, $with['typed']);

        return $shown && $with['show'] !== 'all' ? $query->whereRaw(self::state($with['show'])) : $query;
    }

    /** By name in both languages, number, or barcode. */
    private static function named(Builder $query, string $typed): void
    {
        if (preg_match('/^#?(\d{1,9})$/', $typed, $number) && !StoreMenuService::barcodes($typed)) {
            $query->where('i.id', (int) $number[1]);

            return;
        }
        if ($barcodes = StoreMenuService::barcodes($typed)) {
            $query->where(fn ($q) => $q->whereIn('i.barcode', $barcodes)->orWhere('i.id', (int) $typed)
                ->orWhereIn('i.catalog_product_id', DB::table('catalog_products')->whereIn('barcode', $barcodes)->select('id')));

            return;
        }
        foreach (SearchQuery::fromString($typed)->terms() as $term) {
            $like = SearchQuery::contains($term);
            $query->where(fn ($q) => $q->where('i.name', 'like', $like)->orWhereExists(fn ($t) => $t->from('translations')->whereColumn('translations.translationable_id', 'i.id')
                ->where('translations.translationable_type', Item::class)->where('translations.key', 'name')->where('translations.value', 'like', $like)));
        }
    }

    /** The same lists as in the store's dashboard; "low" is what each store calls low. */
    private static function state(string $show): string
    {
        $stock = 'i.module_id IN (' . implode(',', self::stockModules() ?: [0]) . ')';
        $none = "($stock AND COALESCE(i.stock, 0) <= 0)";

        return match ($show) {
            'low' => "($stock AND i.status = 1 AND COALESCE(i.stock, 0) <= COALESCE(c.minimum_stock_for_warning, 0))",
            'ran_out' => $none,
            'hidden' => "(i.status = 0 AND NOT $none)",
            'no_photo' => "(i.image IS NULL OR i.image IN ('', 'def.png'))",
        };
    }

    /** @return int[] kinds of store that count their stock */
    private static function stockModules(): array
    {
        $kept = request()->attributes;
        if (!$kept->has('wd-stock-modules')) {
            $kept->set('wd-stock-modules', DB::table('modules')->get(['id', 'module_type'])->filter(fn ($module) => config("module.$module->module_type.stock"))->pluck('id')->map(intval(...))->all());
        }

        return $kept->get('wd-stock-modules');
    }

    /** @return array<string, int> how many each list has, with the other filters as they are */
    public static function counts(array $with): array
    {
        $query = self::filtered($with, false)->selectRaw('COUNT(*) AS `all`');
        foreach (array_slice(self::SHOWS, 1) as $show) {
            $query->selectRaw('SUM(CASE WHEN ' . self::state($show) . " THEN 1 ELSE 0 END) AS $show");
        }

        return array_map(intval(...), (array) $query->first());
    }

    public static function page(array $with, string $sort, int $total): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage();
        $query = self::filtered($with);
        $ids = ($sort === 'sold' ? $query->orderByDesc('i.order_count') : $query)->orderByDesc('i.id')->forPage($page, self::PER_PAGE)->pluck('i.id');

        return (new LengthAwarePaginator(self::rows($ids), $total, self::PER_PAGE, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]))->withQueryString();
    }

    /** @return Collection<int, object> these products in this order, with what the list and the file show */
    public static function rows(Collection $ids): Collection
    {
        $rows = DB::table('items as i')->join('stores as s', 's.id', '=', 'i.store_id')->leftJoin('store_configs as c', 'c.store_id', '=', 'i.store_id')->whereIntegerInRaw('i.id', $ids)
            ->get(['i.id', 'i.name', 'i.price', 'i.discount', 'i.discount_type', 'i.stock', 'i.status', 'i.image', 'i.barcode', 'i.category_id', 'i.module_id', 'i.variations', 'i.store_id', 's.name as store', 'c.minimum_stock_for_warning as low_at'])->keyBy('id');
        $names = self::names(Item::class, $ids);
        $stores = self::names(Store::class, $rows->pluck('store_id')->unique());
        $categories = Category::whereIn('id', $rows->pluck('category_id')->filter()->unique())->get()->pluck('name', 'id');
        $disks = DB::table('storages')->where('data_type', Item::class)->where('key', 'image')->whereIn('data_id', $ids->map(strval(...)))->pluck('value', 'data_id');
        $images = app(ImageVariantService::class);
        $counted = self::stockModules();

        return $ids->map(fn ($id) => $rows->get($id))->filter()->values()->each(function (object $row) use ($names, $stores, $categories, $disks, $images, $counted) {
            $disk = $disks[$row->id] ?? 'public';
            $row->name = $names[$row->id] ?? $row->name;
            $row->store = $stores[$row->store_id] ?? $row->store;
            $row->category = $categories[$row->category_id] ?? null;
            $row->photo = in_array((string) $row->image, StoreMenuService::NO_PHOTO, true) ? null : ($images->urls('product', $row->image, $disk)['webp']['thumb'] ?? Helpers::get_full_url('product', $row->image, $disk));
            $row->sizes = count(json_decode($row->variations ?? '[]', true) ?: []);
            $row->counted = in_array((int) $row->module_id, $counted, true);
            $row->state = match (true) {
                $row->counted && $row->stock <= 0 => 'none',
                !$row->status => 'hidden',
                $row->counted && $row->stock <= (int) $row->low_at => 'low',
                default => 'on',
            };
        });
    }

    private static function names(string $model, Collection $ids): Collection
    {
        return DB::table('translations')->where('translationable_type', $model)->where('locale', app()->getLocale())->where('key', 'name')->whereIntegerInRaw('translationable_id', $ids)->pluck('value', 'translationable_id');
    }

    /** Everything the list shows, for a file. */
    public static function all(array $with): \Generator
    {
        // The numbers once, then the rest in parts: looking for each part anew takes longer than the file itself.
        foreach (self::filtered($with)->orderByDesc('i.id')->pluck('i.id')->chunk(1000) as $ids) {
            yield from self::rows($ids->values());
        }
    }
}
