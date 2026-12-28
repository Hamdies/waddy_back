<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\CatalogProduct;
use App\Models\Category;
use App\Models\Item;
use App\Models\Store;
use App\Support\ActingStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The short add form (RD-3): a new product, a copy of one the store has, or
 * one from the Waddy catalogue. Same limits and approval as the long form.
 */
class StoreProductAdd
{
    /** What a copy does not take from the product it comes from. */
    private const NOT_COPIED = ['slug', 'barcode', 'catalog_product_id', 'catalog_linked_at', 'catalog_content_backup', 'order_count', 'avg_rating', 'rating_count', 'rating',
        'unavailable_since', 'available_again_at', 'recommended', 'translations', 'storage'];

    /** Tables that say more about a product, by its id. */
    private const MORE = ['item_tag', 'item_nutrition', 'allergy_item', 'item_generic_names', 'pharmacy_item_details', 'ecommerce_item_details'];

    public function __construct(private Store $store)
    {
    }

    /** Why this store cannot add products now, as a text key; null when it can. */
    public function refusal(): ?string
    {
        return match (true) {
            $this->store->store_business_model === 'unsubscribed', $this->store->store_business_model === 'subscription' && !$this->store->store_sub => 'add_no_plan',
            !$this->store->item_section && !ActingStore::on() => $this->store->store_business_model === 'commission' ? 'add_not_allowed' : 'add_plan_full',
            default => null,
        };
    }

    /** Main categories of this kind of store with their sub-categories. Those the store uses come first. */
    public static function categories(Store $store): Collection
    {
        $all = Category::where('module_id', $store->module_id)->where('status', 1)->where(fn ($q) => $q->whereNull('store_id')->orWhere('store_id', $store->id))->get();
        $used = array_flip(DB::table('items')->where('store_id', $store->id)->whereNotNull('category_id')->distinct()->pluck('category_id')->all());
        $subs = $all->filter(fn ($c) => $c->parent_id)->groupBy('parent_id');

        return $all->reject(fn ($c) => $c->parent_id)->map(function ($main) use ($subs, $used) {
            $below = ($subs[$main->id] ?? collect())->sortBy('name')->values();

            return ['id' => $main->id, 'name' => $main->name, 'subs' => $below->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->all(),
                'used' => isset($used[$main->id]) || $below->contains(fn ($c) => isset($used[$c->id]))];
        })->sortBy([['used', 'desc'], ['name', 'asc']])->values();
    }

    /**
     * @param  array  $in  the checked fields of the form
     * @return array{id: int, waiting: bool}
     */
    public function add(array $in, ?UploadedFile $photo, ?Item $source = null, ?CatalogProduct $product = null): array
    {
        // Outside the transaction: a file is not taken back by the database.
        $image = $photo && !$product ? Helpers::upload('product/', 'png', $photo) : null;

        return DB::transaction(function () use ($in, $image, $source, $product) {
            $waiting = ItemApproval::rules()['new'];
            $id = $product ? $this->fromCatalogue($product, $in) : $this->fromForm($in, $image, $source);
            DB::table('items')->where('id', $id)->update(['barcode' => StoreMenuService::barcodes($in['barcode'] ?? null)[0] ?? null] + ($waiting ? ['is_approved' => 0] : []));
            if ($waiting) {
                ItemApproval::waitingCopy(DB::table('items')->find($id));
            }
            $this->closeWhenFull();

            return ['id' => $id, 'waiting' => $waiting];
        });
    }

    /** Name, photo, category and text are the catalogue's; price and stock are the store's. */
    private function fromCatalogue(CatalogProduct $product, array $in): int
    {
        return app(CatalogService::class)->addListing($product, $this->store->id, (float) $in['price'], (int) ($in['stock'] ?? 0), (float) ($in['discount'] ?? 0))->id;
    }

    private function fromForm(array $in, ?string $image, ?Item $source): int
    {
        $category = DB::table('categories')->find($in['category_id']);
        $path = array_filter([(int) $category->parent_id, (int) $category->id]);

        $item = $source ? $source->replicate(self::NOT_COPIED) : new Item;
        $blank = ['images' => [], 'variations' => '[]', 'food_variations' => '[]', 'add_ons' => '[]', 'attributes' => '[]', 'choice_options' => '[]'];
        $choices = $source ? (json_decode($source->variations ?? '[]', true) ?: []) : [];
        $item->forceFill(($source ? [] : $blank) + [
            'name' => $in['name'],
            'description' => $in['description'] ?? $source?->getRawOriginal('description') ?? '',
            'category_id' => $category->id,
            'category_ids' => json_encode(array_map(fn ($id, $at) => ['id' => (string) $id, 'position' => $at + 1], array_values($path), array_keys(array_values($path)))),
            'price' => $in['price'],
            // With choices the stock is theirs, and a copy starts with none of them on the shelf.
            'stock' => $choices ? 0 : (int) ($in['stock'] ?? 0),
            'variations' => $choices ? json_encode(array_map(fn ($choice) => ['stock' => 0] + $choice, $choices)) : '[]',
            'unit_id' => $in['unit_id'] ?? null,
            'maximum_cart_quantity' => $in['max'] ?? null,
            'veg' => (int) ($in['veg'] ?? $source?->veg ?? 0),
            'available_time_starts' => $in['from'] ?? $source?->available_time_starts ?? '00:00:00',
            'available_time_ends' => $in['to'] ?? $source?->available_time_ends ?? '23:59:59',
            'store_id' => $this->store->id,
            'module_id' => $this->store->module_id,
            'status' => 1,
            'is_approved' => 1,
        ]);
        if (isset($in['discount']) || !$source || ($item->discount_type === 'amount' && $item->discount >= $in['price'])) {
            $item->forceFill(['discount' => $in['discount'] ?? 0, 'discount_type' => 'percent']);
        }
        $item->image = $image ?? $source?->image;
        $item->save();

        if ($source) {
            $this->copyRest($source->id, $item->id, $image === null);
        }
        $this->texts($item->id, $in);
        $this->details($item->id, $in, (bool) $source);

        return $item->id;
    }

    private function copyRest(int $from, int $to, bool $samePhoto): void
    {
        $copy = function (string $table, array $where, array $as) {
            $rows = DB::table($table)->where($where)->get()->map(fn ($row) => array_merge(array_diff_key((array) $row, ['id' => 1]), $as));
            DB::table($table)->insert($rows->all());
        };
        foreach (self::MORE as $table) {
            $copy($table, ['item_id' => $from], ['item_id' => $to]);
        }
        $copy('translations', ['translationable_type' => Item::class, 'translationable_id' => $from, 'key' => 'description'], ['translationable_id' => $to]);
        $copy('taxables', ['taxable_type' => Item::class, 'taxable_id' => $from], ['taxable_id' => $to]);
        // The file itself is shared, so it is where the first product has it.
        $disks = DB::table('storages')->where(['data_type' => Item::class, 'data_id' => (string) $from])->whereIn('key', $samePhoto ? ['image', 'images'] : ['images'])->pluck('value', 'key');
        foreach ($disks as $key => $disk) {
            StoreCatalogue::disk($to, $key, $disk);
        }
    }

    private function texts(int $id, array $in): void
    {
        $write = fn (string $locale, string $key, ?string $value) => trim((string) $value) === '' ? null
            : DB::table('translations')->updateOrInsert(['translationable_type' => Item::class, 'translationable_id' => $id, 'locale' => $locale, 'key' => $key], ['value' => $value]);
        $write(app()->getLocale(), 'name', $in['name']);
        $write(app()->getLocale(), 'description', $in['description'] ?? null);
        foreach ($in['names'] ?? [] as $locale => $name) {
            $write($locale, 'name', $name);
        }
    }

    private function details(int $id, array $in, bool $copied): void
    {
        $type = $this->store->module->module_type;
        if ($type === 'pharmacy') {
            DB::table('pharmacy_item_details')->updateOrInsert(['item_id' => $id], ['is_prescription_required' => (int) ($in['prescription'] ?? 0)] + ($copied ? [] : ['is_basic' => 0]));
        }
        if (!$copied && $type === 'ecommerce') {
            DB::table('ecommerce_item_details')->insert(['item_id' => $id]);
        }
        if (array_key_exists('taxes', $in)) {
            $setup = DB::table('system_tax_setups')->where('is_active', 1)->where('is_default', 1)->value('id');
            DB::table('taxables')->where(['taxable_type' => Item::class, 'taxable_id' => $id])->delete();
            DB::table('taxables')->insert(array_map(fn ($tax) => ['taxable_type' => Item::class, 'taxable_id' => $id, 'system_tax_setup_id' => $setup, 'tax_id' => $tax], $in['taxes']));
        }
    }

    /** The plan's limit, as the long form counts it. */
    private function closeWhenFull(): void
    {
        $limit = $this->store->store_business_model === 'subscription' ? $this->store->store_sub?->max_product : null;
        if (is_numeric($limit) && $limit > 0 && DB::table('items')->where('store_id', $this->store->id)->count() >= $limit) {
            DB::table('stores')->where('id', $this->store->id)->update(['item_section' => 0]);
        }
    }
}
