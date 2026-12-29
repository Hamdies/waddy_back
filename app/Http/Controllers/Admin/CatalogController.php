<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\CatalogProduct;
use App\Models\Category;
use App\Models\Store;
use App\Models\Unit;
use App\Services\AdminPanel\Scope;
use App\Services\CatalogMergeService;
use App\Services\CatalogService;
use App\Support\AdminMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Admin master catalogue (docs/catalog_plan.md, phase 4).
 *
 * Every content write goes through CatalogService::saveContent(), which
 * copies it to each store's listing. Price, stock and discount are the
 * store's and are only set here when a listing is first created.
 */
class CatalogController extends Controller
{
    public function __construct(private CatalogService $catalog, private CatalogMergeService $merger)
    {
    }

    public function index(Request $request)
    {
        $typed = self::typed($request);
        $drifted = CatalogProduct::where('module_id', self::kind())->drifted()->count();
        $show = $drifted && $request->query('drifted') ? 'drifted' : 'all';
        $products = self::named(CatalogProduct::where('module_id', self::kind()), $typed)
            ->when($show === 'drifted', fn ($query) => $query->drifted())
            ->withCount('listings')->withMin('listings', 'price')->with(['category', 'translations' => fn ($query) => $query->withoutGlobalScopes()->where('locale', app()->getLocale())])
            ->orderBy('name')->orderBy('id')->paginate(50)->withQueryString();

        return view('admin-views.catalog.index', ['products' => $products, 'typed' => $typed, 'show' => $show, 'counts' => ['all' => CatalogProduct::where('module_id', self::kind())->count(), 'drifted' => $drifted]]);
    }

    public function create()
    {
        return view('admin-views.catalog.form', $this->formData(new CatalogProduct(['status' => true, 'module_id' => self::kind()])));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($kind = self::kind(), 422);
        $said = $this->validated($request, $kind);
        $product = new CatalogProduct(['module_id' => $kind, 'status' => true]);
        $this->catalog->saveContent($product, $this->contentAttributes($request, $product), self::translations($said));

        return response()->json(['message' => translate('messages.catalog_product_created'), 'to' => route('admin.item.catalog.edit', $product->id)]);
    }

    public function edit(int $id)
    {
        $product = CatalogProduct::findOrFail($id);
        $zone = Scope::adminZone();
        $listings = DB::table('items')->join('stores', 'stores.id', '=', 'items.store_id')->where('items.catalog_product_id', $product->id)->when($zone, fn ($query) => $query->where('stores.zone_id', $zone))
            ->orderBy('items.price')->get(['items.id', 'items.price', 'items.discount', 'items.discount_type', 'items.stock', 'items.status', 'stores.id as store_id', 'stores.name as store_name']);

        // Stores that could list it: of this kind, not selling it yet, supermarkets first.
        $supermarkets = Helpers::supermarketStoreIds();
        $selling = DB::table('items')->where('catalog_product_id', $product->id)->pluck('store_id');
        $stores = Store::where('module_id', $product->module_id)->whereNotIn('id', $selling)->orderBy('name')->get(['id', 'name'])
            ->sortByDesc(fn ($store) => in_array($store->id, $supermarkets, true))->values();

        return view('admin-views.catalog.form', ['listings' => $listings, 'selling' => $selling->count(), 'stores' => $stores] + $this->formData($product));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $product = CatalogProduct::findOrFail($id);
        $said = $this->validated($request, $product->module_id, $product);
        $count = $this->catalog->saveContent($product, $this->contentAttributes($request, $product), self::translations($said));

        return response()->json(['message' => $count > 0 ? trans_choice('admin.cat_saved', $count, ['count' => $count]) : translate('messages.catalog_product_updated')]);
    }

    /** Every store with a price beside it gets the product. */
    public function addToStores(Request $request, int $id): JsonResponse
    {
        $product = CatalogProduct::findOrFail($id);
        $rows = array_filter((array) $request->input('stores'), fn ($row) => is_array($row) && trim((string) ($row['price'] ?? '')) !== '');
        $wrong = Validator::make(['stores' => $rows], ['stores' => 'required|array', 'stores.*.price' => 'required|numeric|min:0.01|max:99999999', 'stores.*.stock' => 'nullable|integer|min:0|max:1000000000'], ['stores.required' => __('admin.cat_price_missing')]);
        if ($wrong->fails()) {
            return response()->json(['message' => $wrong->errors()->has('stores') ? $wrong->errors()->first('stores') : __('admin.cat_price_wrong')], 422);
        }

        $added = 0;
        foreach (Store::where('module_id', $product->module_id)->whereIn('id', array_keys($rows))->pluck('id') as $store) {
            $added += $this->catalog->addListing($product, $store, (float) $rows[$store]['price'], (int) ($rows[$store]['stock'] ?? 0)) ? 1 : 0;
        }

        return $added ? response()->json(['message' => trans_choice('admin.cat_added', $added, ['count' => $added])]) : response()->json(['message' => __('admin.cat_price_missing')], 422);
    }

    /** Step 1: find the duplicate and see what will happen, store by store. */
    public function mergePreview(Request $request, int $id)
    {
        $survivor = CatalogProduct::findOrFail($id);
        $duplicate = $request->query('duplicate');
        $loser = is_scalar($duplicate) && $duplicate ? CatalogProduct::where('module_id', $survivor->module_id)->findOrFail((int) $duplicate) : null;
        // Without a search: what begins the same.
        $typed = self::typed($request);
        $words = $typed !== '' ? $typed : implode(' ', array_slice(preg_split('/\s+/u', trim($survivor->name)), 0, 2));
        $candidates = $loser ? collect() : self::named(CatalogProduct::where('module_id', $survivor->module_id)->whereKeyNot($survivor->id), $words)->withCount('listings')->with('translations')->orderBy('name')->limit(30)->get();

        return view('admin-views.catalog.merge', ['survivor' => $survivor, 'loser' => $loser, 'typed' => $typed, 'candidates' => $candidates,
            'plan' => $loser ? $this->merger->plan($survivor, $loser) : [], 'blockers' => $loser ? $this->merger->blockers($survivor, $loser) : []]);
    }

    /** Step 2: the survivor keeps its content; the duplicate's listings move to it. */
    public function merge(Request $request, int $id): JsonResponse
    {
        $survivor = CatalogProduct::findOrFail($id);
        $loser = CatalogProduct::findOrFail((int) $request->input('duplicate'));
        if ($blockers = $this->merger->blockers($survivor, $loser)) {
            return response()->json(['message' => implode(' ', $blockers)], 422);
        }

        return response()->json(['message' => translate('messages.catalog_merged', $this->merger->merge($survivor, $loser)), 'to' => route('admin.item.catalog.edit', $survivor->id)]);
    }

    /** The kind of store chosen above the page; only shops have a catalogue. */
    private static function kind(): ?int
    {
        return AdminMenu::current(['grocery'])?->id;
    }

    private static function typed(Request $request): string
    {
        return is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';
    }

    /** A barcode typed on an Arabic keyboard is the same barcode. */
    private static function digits(string $typed): string
    {
        return trim(strtr($typed, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), range(0, 9))));
    }

    /** By barcode, or by every word of the name in either language. */
    private static function named($query, string $typed)
    {
        if (preg_match('/^\d{6,}$/', $barcode = self::digits($typed))) {
            return $query->where('barcode', $barcode);
        }
        foreach (array_filter(preg_split('/\s+/u', $typed)) as $word) {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhereIn('id', DB::table('translations')->select('translationable_id')->where('translationable_type', CatalogProduct::class)->where('key', 'name')->where('value', 'like', $like)));
        }

        return $query;
    }

    private function formData(CatalogProduct $product): array
    {
        // The shared tree only: store-owned categories never hold catalogue products.
        $categories = Category::where('parent_id', 0)->whereNull('store_id')->where('module_id', $product->module_id)
            ->with(['childes' => fn ($query) => $query->whereNull('store_id')->orderByDesc('priority')->orderBy('name')])->orderByDesc('priority')->orderBy('name')->get();
        $words = [];
        foreach (['name', 'description'] as $field) {
            $kept = $product->exists ? DB::table('translations')->where('translationable_type', CatalogProduct::class)->where('translationable_id', $product->id)->where('key', $field)->pluck('value', 'locale') : collect();
            $first = (string) $product->$field;
            $language = preg_match('/\p{Arabic}/u', $first) ? 'ar' : 'en';
            foreach (['en', 'ar'] as $each) {
                $words[$field][$each] = (string) ($kept[$each] ?? ($each === $language ? $first : ''));
            }
        }

        return ['product' => $product, 'words' => $words, 'categories' => $categories, 'units' => Unit::orderBy('unit')->get(), 'photos' => $this->catalog->decodeImages($product->images), 'listings' => collect(), 'selling' => 0, 'stores' => collect()];
    }

    private function validated(Request $request, int $kind, ?CatalogProduct $product = null): array
    {
        $photo = 'nullable|image|mimes:jpg,jpeg,png,webp|max:' . (config('upload.max_image_kb') ?? 2048);

        $request->merge(['barcode' => self::digits((string) $request->input('barcode'))]);

        return Validator::make($request->all(), [
            'name.en' => 'required_without:name.ar|nullable|string|max:191', 'name.ar' => 'nullable|string|max:191', 'description.*' => 'nullable|string|max:1000',
            'barcode' => 'nullable|string|max:32|unique:catalog_products,barcode' . ($product ? ',' . $product->id : ''),
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('module_id', $kind)->whereNull('store_id')], 'unit_id' => 'nullable|integer|exists:units,id', 'image' => $photo, 'images.*' => $photo,
        ], ['name.en.required_without' => __('admin.word_name_missing'), 'category_id.required' => __('admin.cat_category_missing'), 'barcode.unique' => __('admin.cat_barcode_twice')])->stopOnFirstFailure()->validate();
    }

    private function contentAttributes(Request $request, CatalogProduct $product): array
    {
        $category = Category::withoutGlobalScope('translate')->findOrFail((int) $request->input('category_id'));
        $categoryIds = $category->parent_id
            ? [['id' => (string) $category->parent_id, 'position' => 1], ['id' => (string) $category->id, 'position' => 2]]
            : [['id' => (string) $category->id, 'position' => 1]];

        $attributes = [
            'name' => trim((string) $request->input('name.en')) ?: trim((string) $request->input('name.ar')),
            'description' => trim((string) $request->input('description.en')) ?: (trim((string) $request->input('description.ar')) ?: null),
            'barcode' => $request->filled('barcode') ? trim($request->input('barcode')) : null,
            'unit_id' => $request->input('unit_id') ?: null,
            'category_id' => $category->id,
            'category_ids' => $categoryIds,
            'status' => $request->boolean('status'),
        ];

        // Old files are removed by saveContent() once no store or backup uses them.
        if ($request->hasFile('image')) {
            $attributes['image'] = Helpers::upload('product/', 'png', $request->file('image'));
            $attributes['image_storage'] = Helpers::getDisk();
        }

        $removed = (array) $request->input('remove_images', []);
        $gallery = array_values(array_filter(
            $this->catalog->decodeImages($product->images),
            fn ($image) => !in_array($image['img'], $removed, true)
        ));
        foreach (array_filter((array) $request->file('images', [])) as $file) {
            $gallery[] = ['img' => Helpers::upload('product/', 'png', $file), 'storage' => Helpers::getDisk()];
        }
        $attributes['images'] = $gallery;

        return $attributes;
    }

    private static function translations(array $said): array
    {
        $rows = [];
        foreach (['name', 'description'] as $key) {
            foreach (['en', 'ar'] as $locale) {
                if (trim((string) ($said[$key][$locale] ?? '')) !== '') {
                    $rows[] = ['locale' => $locale, 'key' => $key, 'value' => trim($said[$key][$locale])];
                }
            }
        }

        return $rows;
    }
}
