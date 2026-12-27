<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\CatalogProduct;
use App\Models\Item;
use App\Models\Store;
use App\Services\Search\SearchQuery;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** What the Waddy catalogue can give a store (RD-3): a product by its barcode or name, and photos for products without one. */
class StoreCatalogue
{
    private const SUGGESTED = 4;
    private const PHOTOS = 200;

    public function __construct(private Store $store)
    {
    }

    private function products()
    {
        return CatalogProduct::query()->active()->where('module_id', $this->store->module_id);
    }

    /** For the add form: name and photo of a product the store does not sell yet. */
    public function byBarcode(string $typed): ?array
    {
        $barcodes = StoreMenuService::barcodes($typed);

        return $barcodes ? $this->rows($this->products()->whereIn('barcode', $barcodes)->limit(1)->get())[0] ?? null : null;
    }

    /** Products with these words in their name that the store does not sell yet. */
    public function byName(string $typed): array
    {
        $terms = SearchQuery::fromString($typed)->terms();
        if (!$terms) {
            return [];
        }
        $query = $this->products()->whereNotNull('image')->whereNotIn('image', StoreMenuService::NO_PHOTO)
            ->whereNotIn('id', DB::table('items')->where('store_id', $this->store->id)->whereNotNull('catalog_product_id')->select('catalog_product_id'));
        foreach ($terms as $term) {
            $like = SearchQuery::contains($term);
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhereIn('id', DB::table('translations')
                ->where('translationable_type', CatalogProduct::class)->where('key', 'name')->where('value', 'like', $like)->select('translationable_id')));
        }

        return $this->rows($query->orderBy('name')->limit(self::SUGGESTED)->get());
    }

    private function rows(Collection $products): array
    {
        $names = $this->names($products->pluck('id')->all());
        $categories = \App\Models\Category::whereIn('id', $products->pluck('category_id')->filter())->get()->pluck('name', 'id');

        return $products->map(fn (CatalogProduct $product) => [
            'id' => $product->id,
            'name' => $names[$product->id] ?? $product->name,
            'image' => $this->photo($product->image, $product->image_storage),
            'category' => $categories[$product->category_id] ?? null,
        ])->all();
    }

    private function names(array $ids): array
    {
        return DB::table('translations')->where('translationable_type', CatalogProduct::class)->where('locale', app()->getLocale())->where('key', 'name')
            ->whereIn('translationable_id', $ids)->pluck('value', 'translationable_id')->all();
    }

    private function photo(?string $image, ?string $disk): ?string
    {
        if (in_array((string) $image, StoreMenuService::NO_PHOTO, true)) {
            return null;
        }

        return app(ImageVariantService::class)->urls('product', $image, $disk ?: 'public')['webp']['thumb'] ?? Helpers::get_full_url('product', $image, $disk ?: 'public');
    }

    // ------------------------------------------------------------------ photos

    /**
     * Catalogue photos for the store's products that have none: the same
     * barcode, or the same name in either language, letter for letter apart
     * from how it is written (CatalogMatcher). The store says yes to each.
     *
     * @return list<array{id: int, name: string, from: string, catalog_id: int, image: string}>
     */
    public function photos(?array $only = null): array
    {
        $items = DB::table('items')->where('store_id', $this->store->id)->where('is_approved', 1)
            ->where(fn ($q) => $q->whereNull('image')->orWhereIn('image', StoreMenuService::NO_PHOTO))
            ->when($only !== null, fn ($q) => $q->whereIntegerInRaw('id', $only))
            ->orderByDesc('id')->get(['id', 'name', 'barcode', 'catalog_product_id']);
        if ($items->isEmpty()) {
            return [];
        }
        [$byName, $byBarcode] = $this->known();
        $texts = DB::table('translations')->where('translationable_type', Item::class)->where('key', 'name')
            ->whereIntegerInRaw('translationable_id', $items->pluck('id'))->get(['translationable_id', 'locale', 'value'])->groupBy('translationable_id');

        $found = [];
        foreach ($items as $item) {
            $names = ($texts[$item->id] ?? collect())->pluck('value', 'locale');
            $match = $byBarcode[(string) $item->barcode] ?? null;
            foreach ([$item->name, ...$names] as $name) {
                $match ??= $byName[CatalogMatcher::normalize($name)] ?? null;
            }
            if ($match) {
                $found[$item->id] = ['name' => $names[app()->getLocale()] ?? $item->name, 'match' => $match];
            }
            if (count($found) >= self::PHOTOS) {
                break;
            }
        }
        $products = $this->products()->whereIn('id', array_column($found, 'match'))->get()->keyBy('id');
        $names = $this->names($products->keys()->all());
        $rows = [];
        foreach ($found as $id => $one) {
            if ($product = $products->get($one['match'])) {
                $rows[] = ['id' => $id, 'name' => $one['name'], 'from' => $names[$product->id] ?? $product->name, 'catalog_id' => $product->id,
                    'image' => $this->photo($product->image, $product->image_storage)];
            }
        }

        return $rows;
    }

    /** @return array{0: array<string, int>, 1: array<string, int>} catalogue products with a photo, by name and by barcode */
    private function known(): array
    {
        $with = fn () => $this->products()->whereNotNull('image')->whereNotIn('image', StoreMenuService::NO_PHOTO);
        $state = $with()->toBase()->selectRaw('COUNT(*) AS n, MAX(updated_at) AS at')->first();

        return Cache::remember('catalogue_photos_' . $this->store->module_id . '_' . md5("$state->n|$state->at"), now()->addDay(), function () use ($with) {
            $names = $barcodes = $twice = [];
            $add = function (?string $name, int $id) use (&$names, &$twice) {
                $name = CatalogMatcher::normalize($name);
                if ($name !== '' && ($names[$name] ?? $id) !== $id) {
                    $twice[$name] = true; // two products with one name: nobody can tell which
                }
                $names[$name] = $id;
            };
            foreach ($with()->toBase()->get(['id', 'name', 'barcode']) as $product) {
                $add($product->name, (int) $product->id);
                if ($product->barcode && $barcode = StoreFeedReader::barcode($product->barcode)) {
                    $barcodes[$barcode] = (int) $product->id;
                }
            }
            foreach (DB::table('translations')->where('translationable_type', CatalogProduct::class)->where('key', 'name')
                ->whereIn('translationable_id', $with()->toBase()->select('id'))->get(['translationable_id', 'value']) as $text) {
                $add($text->value, (int) $text->translationable_id);
            }

            return [array_diff_key($names, $twice, ['' => 1]), $barcodes];
        });
    }

    /** Gives these products the catalogue photo that photos() found for them. The file is shared; it is only deleted when nothing uses it. */
    public function usePhotos(array $ids): int
    {
        $found = $this->photos($ids);
        $products = CatalogProduct::whereIn('id', array_column($found, 'catalog_id'))->get()->keyBy('id');

        return DB::transaction(function () use ($found, $products) {
            $done = 0;
            foreach ($found as $row) {
                $product = $products[$row['catalog_id']];
                $changed = DB::table('items')->where('id', $row['id'])->where('store_id', $this->store->id)
                    ->where(fn ($q) => $q->whereNull('image')->orWhereIn('image', StoreMenuService::NO_PHOTO))
                    ->update(['image' => $product->image, 'updated_at' => now()]);
                if ($changed) {
                    self::disk($row['id'], 'image', $product->image_storage ?: 'public');
                    $done++;
                }
            }

            return $done;
        });
    }

    /** Where the files of a product are kept. */
    public static function disk(int $item, string $key, string $disk): void
    {
        DB::table('storages')->updateOrInsert(['data_type' => Item::class, 'data_id' => (string) $item, 'key' => $key], ['value' => $disk, 'created_at' => now(), 'updated_at' => now()]);
    }
}
