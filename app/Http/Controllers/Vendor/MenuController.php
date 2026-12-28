<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Api\V1\Vendor\MenuController as AppMenuController;
use App\Models\CatalogProduct;
use App\Models\Category;
use App\Models\Item;
use App\Models\Store;
use App\Models\StoreConfig;
use App\Models\TempProduct;
use App\Services\ItemApproval;
use App\Services\StoreCatalogue;
use App\Services\StoreMenuService;
use App\Services\StorePriceService;
use App\Services\StoreProductAdd;
use App\Services\StoreStockSpeed;
use App\Support\ActingStore;
use App\Support\StoreOwned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The dashboard's Products page. The same counts, pages and changes as the
 * app's Menu tab, for the signed-in store (VD-3), and what only the dashboard
 * has (RD-3): prices and names in the list, prices of many, the short add form.
 */
class MenuController extends AppMenuController
{
    protected const FILTERS = StoreMenuService::PANEL_FILTERS;

    protected function store(Request $request): Store
    {
        return Helpers::get_store_data();
    }

    public function summary(Request $request): JsonResponse
    {
        return $this->invalid($request->all(), self::RULE)
            ?? response()->json($this->menu($request)->summary($request->search, false, $request->type, true));
    }

    public function items(Request $request): JsonResponse
    {
        $response = parent::items($request);
        if (!$response->isOk()) {
            return $response;
        }
        // What only the dashboard's table shows.
        $data = $response->getData(true);
        $ids = array_column($data['items'], 'id');
        $more = DB::table('items')->whereIntegerInRaw('id', $ids)->get(['id', 'category_id', 'image', 'barcode', 'catalog_product_id'])->keyBy('id');
        $categories = Category::whereIn('id', $more->pluck('category_id')->filter()->unique()->values())->get()->pluck('name', 'id');
        $taxes = Helpers::getTaxSystemType(false)['productWiseTax'] && $ids
            ? DB::table('taxables')->join('taxes', 'taxes.id', '=', 'taxables.tax_id')->where('taxable_type', Item::class)->whereIntegerInRaw('taxable_id', $ids)
                ->get(['taxable_id', 'name', 'tax_rate'])->groupBy('taxable_id') : collect();
        $speed = $this->menu($request)->lowAt() === null ? null : new StoreStockSpeed($this->store($request));
        foreach ($data['items'] as &$item) {
            $row = $more[$item['id']];
            $item['category_name'] = $categories[$row->category_id ?? 0] ?? null;
            $item['taxes'] = ($taxes[$item['id']] ?? collect())->map(fn ($tax) => "$tax->name ($tax->tax_rate%)")->all();
            $item['barcode'] = $row->barcode;
            $item['photo'] = in_array((string) $row->image, StoreMenuService::NO_PHOTO, true) ? null : ($item['thumb'] ?? $item['image']);
            // Its name and photo are the catalogue's.
            $item['linked'] = (bool) $row->catalog_product_id;
            $item['ends'] = $speed && $item['status'] ? $speed->words($item['id'], $item['stock']) : null;
            unset($item['thumb'], $item['image']);
        }

        return $response->setData($data);
    }

    /** The lists that take longer to count: nothing sold lately, no photo and how many of those the catalogue has. */
    public function more(Request $request): JsonResponse
    {
        $store = $this->store($request);
        $menu = $this->menu($request);
        // Without sales every product is unsold, and that is no news.
        $unsold = (new StoreStockSpeed($store))->soldLately() ? count($menu->idsMatching(['filter' => 'unsold'])) : 0;
        $noPhoto = count($menu->idsMatching(['filter' => 'no_photo']));

        return response()->json(['unsold' => $unsold, 'no_photo' => $noPhoto, 'photos' => $noPhoto ? count((new StoreCatalogue($store))->photos()) : 0]);
    }

    // ------------------------------------------------------- price, name, choices

    private function mayNotEdit(Request $request): ?JsonResponse
    {
        $store = $this->store($request);

        return !ActingStore::on() && !$store->item_section && $store->product_uploaad_check === 'commission' ? $this->refuse('unauthorized', 'messages.permission_denied') : null;
    }

    /** A refusal in the words of lang/{locale}/panel.php. */
    private function no(string $key, int $status = 422, string $field = 'refused'): JsonResponse
    {
        return response()->json(['errors' => [['code' => $field, 'message' => __("panel.$key")]]], $status);
    }

    public function price(Request $request): JsonResponse
    {
        if ($refused = $this->mayNotEdit($request) ?? $this->invalid($request->all(), ['id' => 'required|integer', 'price' => 'required|numeric|between:0.01,999999999999.99'])) {
            return $refused;
        }
        $done = (new StorePriceService($this->store($request)))->set((int) $request->id, round((float) $request->price, 2));

        return is_string($done) ? $this->no($done) : response()->json($done);
    }

    /** {percent, and which products as in status()} */
    public function prices(Request $request): JsonResponse
    {
        if ($refused = $this->mayNotEdit($request) ?? $this->invalid($request->only('percent'), [
            'percent' => 'required|integer|not_in:0|between:' . StorePriceService::MIN_PERCENT . ',' . StorePriceService::MAX_PERCENT,
        ])) {
            return $refused;
        }
        $ids = $this->chosen($request, $this->menu($request));
        if ($ids instanceof JsonResponse) {
            return $ids;
        }
        if (count($ids) > StorePriceService::MAX_WAITING && StorePriceService::needsApproval()) {
            return response()->json(['errors' => [['code' => 'many', 'message' => __('panel.prices_too_many', ['max' => StorePriceService::MAX_WAITING])]]], 422);
        }
        set_time_limit(120);
        $prices = new StorePriceService($this->store($request));

        return response()->json($prices->change($ids, (int) $request->percent) + ['last' => $prices->last()]);
    }

    public function undoPrices(Request $request): JsonResponse
    {
        $prices = new StorePriceService($this->store($request));
        if ($request->boolean('keep')) {
            $prices->forget();

            return response()->json(['back' => 0]);
        }
        if ($refused = $this->mayNotEdit($request)) {
            return $refused;
        }
        set_time_limit(120);
        $back = $prices->undo();

        return $back === null ? $this->no('prices_undo_gone', 410) : response()->json(['back' => $back]);
    }

    /** The name in the language of the dashboard. */
    public function name(Request $request): JsonResponse
    {
        if ($refused = $this->mayNotEdit($request) ?? $this->invalid($request->all(), ['id' => 'required|integer', 'name' => 'required|string|max:191'])) {
            return $refused;
        }
        $item = StoreOwned::inPanel(Item::class, $request->id);
        if ($item->catalog_product_id) {
            return $this->no('item_name_waddy');
        }
        $name = trim($request->name);
        $where = fn (string $type, int $id) => ['translationable_type' => $type, 'translationable_id' => $id, 'locale' => app()->getLocale(), 'key' => 'name'];
        $old = DB::table('translations')->where($where(Item::class, $item->id))->value('value');
        $saved = $item->getRawOriginal('name');
        // The name without a language is the one other languages fall back to: it moves along while it says the same.
        $plain = $old === null || $old === $saved ? $name : $saved;
        $waiting = ItemApproval::rules()['anything'];
        if ($waiting) {
            $copy = ItemApproval::waitingCopy((object) (['name' => $plain] + (array) DB::table('items')->find($item->id)), ['name']);
            DB::table('translations')->updateOrInsert($where(TempProduct::class, $copy), ['value' => $name]);
        } else {
            DB::table('items')->where('id', $item->id)->update(['name' => $plain, 'updated_at' => now()]);
            DB::table('translations')->updateOrInsert($where(Item::class, $item->id), ['value' => $name]);
        }

        return response()->json(['name' => $waiting ? ($old ?? $saved) : $name, 'waiting' => $waiting]);
    }

    /** Price and stock of each size or colour of one product. */
    public function choices(Request $request): JsonResponse
    {
        $item = StoreOwned::inPanel(Item::class, $request->id);
        if ($request->isMethod('get')) {
            return response()->json(['choices' => array_map(fn ($choice) => ['type' => (string) $choice['type'], 'price' => (float) ($choice['price'] ?? 0), 'stock' => (int) ($choice['stock'] ?? 0)],
                json_decode($item->variations ?? '[]', true) ?: [])]);
        }
        if ($refused = $this->mayNotEdit($request) ?? $this->invalid($request->all(), [
            'choices' => 'required|array|max:500', 'choices.*.type' => 'required|string',
            'choices.*.price' => 'required|numeric|between:0,999999999999.99', 'choices.*.stock' => 'required|integer|between:0,1000000000',
        ])) {
            return $refused;
        }

        $done = (new StorePriceService($this->store($request)))->setChoices($item, $request->input('choices'));

        return is_string($done) ? $this->no($done) : response()->json($done);
    }

    // --------------------------------------------------------- adding, catalogue

    /** ?barcode= or ?name=: what the Waddy catalogue knows, and whether the store sells it already. */
    public function known(Request $request): JsonResponse
    {
        $catalogue = new StoreCatalogue($this->store($request));
        if ($request->filled('name')) {
            return response()->json(['products' => $catalogue->byName(mb_substr((string) $request->name, 0, 100))]);
        }
        $menu = $this->menu($request);
        $mine = $menu->withBarcode((string) $request->barcode);

        return response()->json([
            'barcode' => (bool) StoreMenuService::barcodes((string) $request->barcode),
            'mine' => $mine ? array_intersect_key($menu->rows([$mine[0]])[0], ['id' => 1, 'name' => 1]) : null,
            'product' => $mine ? null : $catalogue->byBarcode((string) $request->barcode),
        ]);
    }

    /** What the add form starts with when a product is copied. */
    public function source(Request $request): JsonResponse
    {
        $item = StoreOwned::inPanel(Item::class, $request->id);
        $row = $this->menu($request)->rows([$item->id])[0] ?? null;
        $names = DB::table('translations')->where('translationable_type', Item::class)->where('translationable_id', $item->id)->where('key', 'name')->pluck('value', 'locale');

        return response()->json([
            'id' => $item->id, 'name' => $item->name, 'names' => $names->except(app()->getLocale()),
            'category_id' => $item->category_id, 'price' => (float) $item->price, 'unit_id' => $item->unit_id, 'description' => strip_tags((string) $item->description),
            'discount' => $item->discount_type === 'percent' ? (float) $item->discount : null, 'max' => $item->maximum_cart_quantity, 'veg' => (int) $item->veg,
            'from' => substr((string) $item->available_time_starts, 0, 5), 'to' => substr((string) $item->available_time_ends, 0, 5),
            'image' => $row && !in_array((string) $item->getRawOriginal('image'), StoreMenuService::NO_PHOTO, true) ? ($row['thumb'] ?? $row['image']) : null,
            'taxes' => DB::table('taxables')->where('taxable_type', Item::class)->where('taxable_id', $item->id)->pluck('tax_id'),
            'prescription' => (int) DB::table('pharmacy_item_details')->where('item_id', $item->id)->value('is_prescription_required'),
        ]);
    }

    public function add(Request $request): JsonResponse
    {
        $store = $this->store($request);
        $adding = new StoreProductAdd($store);
        if ($why = $adding->refusal()) {
            return $this->no($why, 403);
        }
        $type = $store->module->module_type;
        $known = $request->filled('catalog_id') ? CatalogProduct::where('module_id', $store->module_id)->active()->find($request->catalog_id) : null;
        if ($request->filled('catalog_id') && !$known) {
            return $this->no('item_gone');
        }
        $source = $request->filled('copy_of') ? StoreOwned::inPanel(Item::class, $request->copy_of) : null;
        $hasPhoto = $source && !in_array((string) $source->getRawOriginal('image'), StoreMenuService::NO_PHOTO, true);
        $category = Rule::exists('categories', 'id')->where(fn ($q) => $q->where('module_id', $store->module_id)->where(fn ($q) => $q->whereNull('store_id')->orWhere('store_id', $store->id)));
        $validator = Validator::make($request->all(), [
            'name' => $known ? 'nullable' : 'required|string|max:191',
            'names' => 'nullable|array',
            'names.*' => 'nullable|string|max:191',
            'category_id' => $known ? 'nullable' : ['required', 'integer', $category],
            'price' => 'required|numeric|between:0.01,999999999999.99',
            'stock' => 'nullable|integer|between:0,1000000000',
            'barcode' => ['nullable', 'string', fn ($field, $value, $fail) => StoreMenuService::barcodes($value) ? null : $fail(__('panel.add_barcode_wrong'))],
            // As in the long form: food may go without a photo.
            'image' => [Rule::requiredIf(!$known && !$hasPhoto && $type !== 'food'), 'nullable', 'image', 'max:5120'],
            'description' => 'nullable|string|max:1000',
            'unit_id' => 'nullable|integer|exists:units,id',
            'discount' => 'nullable|numeric|min:0|lt:100',
            'max' => 'nullable|integer|between:1,100000',
            'veg' => 'nullable|boolean',
            'from' => 'nullable|date_format:H:i',
            'to' => 'nullable|date_format:H:i|after:from',
            'prescription' => 'nullable|boolean',
            'taxes' => 'nullable|array',
            'taxes.*' => 'integer|exists:taxes,id',
        ], [
            'required' => __('panel.add_required'), 'image.required' => __('panel.add_photo_required'), 'image' => __('panel.add_photo_wrong'), 'image.max' => __('panel.add_photo_wrong'),
            'uploaded' => __('panel.add_photo_wrong'), 'price.*' => __('panel.add_price_wrong'), 'stock.*' => __('panel.add_stock_wrong'), 'discount.*' => __('panel.add_discount_wrong'), 'to.after' => __('panel.add_times_wrong'),
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 422);
        }
        if ($request->filled('barcode') && $this->menu($request)->withBarcode($request->barcode)
            || $known && DB::table('items')->where('store_id', $store->id)->where('catalog_product_id', $known->id)->exists()) {
            return $this->no('add_already', 422, 'barcode');
        }
        $in = array_filter($validator->validated(), fn ($value) => $value !== null);
        if ($request->boolean('has_taxes') && Helpers::getTaxSystemType(false)['productWiseTax']) {
            $in['taxes'] = array_values(array_unique(array_map(intval(...), $in['taxes'] ?? [])));
        } else {
            unset($in['taxes']);
        }
        // Only languages the dashboard offers.
        $in['names'] = array_intersect_key($in['names'] ?? [], array_flip(self::otherLanguages()));

        return response()->json($adding->add($in, $request->file('image'), $source, $known));
    }

    /** @return string[] languages of product names besides the one the dashboard is in */
    public static function otherLanguages(): array
    {
        $all = json_decode((string) Helpers::get_mail_status('language'), true) ?: ['en', 'ar'];

        return array_values(array_diff($all, [app()->getLocale()]));
    }

    public function photos(Request $request): JsonResponse
    {
        $catalogue = new StoreCatalogue($this->store($request));
        if ($request->isMethod('get')) {
            return response()->json(['photos' => $catalogue->photos()]);
        }
        if ($refused = $this->mayNotEdit($request) ?? $this->invalid($request->all(), ['ids' => 'required|array|max:200', 'ids.*' => 'integer'])) {
            return $refused;
        }

        return response()->json(['done' => $catalogue->usePhotos(array_map(intval(...), $request->input('ids')))]);
    }

    /** "Low" is at or below this many. */
    public function lowAlert(Request $request): JsonResponse
    {
        if ($refused = $this->invalid($request->all(), ['low_at' => 'required|integer|min:0|max:1000000'])) {
            return $refused;
        }
        StoreConfig::updateOrCreate(['store_id' => $this->store($request)->id], ['minimum_stock_for_warning' => (int) $request->low_at]);

        return response()->json(['low_at' => (int) $request->low_at]);
    }

    public function recommended(Request $request): JsonResponse
    {
        if ($refused = $this->invalid($request->all(), ['id' => 'required|integer', 'recommended' => 'required|boolean'])) {
            return $refused;
        }
        if (!$this->store($request)->item_section && !ActingStore::on()) {
            return $this->refuse('unauthorized', 'messages.permission_denied');
        }
        StoreOwned::inPanel(Item::class, $request->id);
        DB::table('items')->where('id', $request->id)->update(['recommended' => $request->boolean('recommended') ? 1 : 0, 'updated_at' => now()]);

        return response()->json(['recommended' => $request->boolean('recommended')]);
    }
}
