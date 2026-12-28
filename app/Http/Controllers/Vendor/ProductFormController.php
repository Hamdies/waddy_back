<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\AddOn;
use App\Models\Brand;
use App\Models\CommonCondition;
use App\Models\Item;
use App\Models\Store;
use App\Models\TempProduct;
use App\Models\Unit;
use App\Scopes\StoreScope;
use App\Services\ItemApproval;
use App\Services\StoreMenuService;
use App\Services\StoreProductAdd;
use App\Services\StoreProductForm;
use App\Support\ActingStore;
use App\Support\StoreOwned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The full product form (RD-7): a new product, a change, a copy that waits for approval, or a product of the gallery. */
class ProductFormController extends Controller
{
    public function create()
    {
        $why = (new StoreProductAdd(Helpers::get_store_data()))->refusal();

        return $why ? redirect(ActingStore::route('list'))->with('panel_said', __("panel.$why")) : $this->page(null);
    }

    public function edit(Request $request, $id)
    {
        $store = Helpers::get_store_data();
        if ($request->boolean('product_gellary')) {
            $why = (new StoreProductAdd($store))->refusal();

            return $why ? redirect(ActingStore::route('product_gallery'))->with('panel_said', __("panel.$why")) : $this->page($this->fromGallery($store, $id), true);
        }
        if ($this->mayNotEdit($store)) {
            return redirect(ActingStore::route('list'))->with('panel_said', __('panel.add_not_allowed'));
        }

        // What waits for approval is approved or refused by Waddy, not changed.
        if (ActingStore::on() && ($request->boolean('temp_product') || !$this->product(false, $id)->is_approved)) {
            return redirect(ActingStore::route('pending_item_list'));
        }

        return $this->page($this->product($request->boolean('temp_product'), $id));
    }

    /** Without an id a new product, from the gallery or not. */
    public function save(Request $request, $id = null): JsonResponse
    {
        $store = Helpers::get_store_data();
        $why = $id ? ($this->mayNotEdit($store) ? 'add_not_allowed' : null) : (new StoreProductAdd($store))->refusal();
        if ($why) {
            return $this->wrong('refused', __("panel.$why"), 403);
        }
        $gallery = !$id && $request->filled('gallery') ? $this->fromGallery($store, $request->gallery) : null;
        $item = $id ? $this->product(false, $id) : null;
        if ($item && !$item->is_approved && ActingStore::on()) {
            return $this->wrong('refused', __('admin.item_waits'));
        }
        $waiting = $item && $request->boolean('temp') ? TempProduct::withoutGlobalScope('translate')->with('translations')->where('store_id', $store->id)->where('item_id', $item->id)->first() : null;
        $was = $waiting ?? $item ?? $gallery;
        $form = new StoreProductForm($store);

        // Lists are sent as one field, so no limit on the number of fields can cut them off.
        $lists = array_map(fn ($value) => is_array($list = json_decode((string) $value, true)) ? $list : [], $request->only(['choices', 'variants', 'options']));
        $in = array_merge($request->except(['choices', 'variants', 'options']), ['choices' => [], 'variants' => [], 'options' => []], $lists);
        $managed = (bool) $item?->catalog_product_id;
        $category = Rule::exists('categories', 'id')->where(fn ($q) => $q->where('module_id', $store->module_id)->where(fn ($q) => $q->whereNull('store_id')->orWhere('store_id', $store->id)));
        $price = 'numeric|between:0,999999999999.99';
        $validator = Validator::make($in, [
            'name' => [Rule::requiredIf(!$managed), 'nullable', 'string', 'max:191'],
            'names' => 'nullable|array', 'names.*' => 'nullable|string|max:191',
            'description' => 'nullable|string|max:1000',
            'descriptions' => 'nullable|array', 'descriptions.*' => 'nullable|string|max:1000',
            'category_id' => $managed ? 'nullable' : ['required', 'integer', ...((int) $request->category_id === (int) $was?->category_id ? [] : [$category])],
            'price' => $in['choices'] ? 'nullable' : 'required|numeric|between:0.01,999999999999.99',
            'discount' => 'nullable|numeric|between:0,999999999',
            'discount_type' => 'nullable|in:percent,amount',
            'stock' => 'nullable|integer|between:0,1000000000',
            'max' => 'nullable|integer|between:1,100000',
            'barcode' => ['nullable', 'string', fn ($field, $value, $fail) => StoreMenuService::barcodes($value) ? null : $fail(__('panel.add_barcode_wrong'))],
            // Food may go without a photo, as in the short form.
            'image' => [Rule::requiredIf(!$was && $store->module->module_type !== 'food'), 'nullable', 'image', 'max:5120'],
            'item_images' => 'nullable|array', 'item_images.*' => 'image|max:5120',
            'removed' => 'nullable|array', 'removed.*' => 'string',
            'unit_id' => 'nullable|integer|exists:units,id',
            'condition_id' => 'nullable|integer|exists:common_conditions,id',
            'brand_id' => 'nullable|integer|exists:brands,id',
            'generic_name' => 'nullable|string|max:191',
            'from' => 'nullable|date_format:H:i', 'to' => 'nullable|date_format:H:i|after:from',
            'addons' => 'nullable|array', 'addons.*' => ['integer', Rule::exists('add_ons', 'id')->where('store_id', $store->id)],
            'taxes' => 'nullable|array', 'taxes.*' => 'integer|exists:taxes,id',
            ...array_merge(...array_map(fn ($list) => [$list => 'nullable|array|max:50', "$list.*" => 'string|max:100'], ['tags', 'nutritions', 'allergies'])),
            ...array_fill_keys(['veg', ...$form->ticks()], 'nullable|boolean'),
            'choices' => 'array|max:4', 'choices.*.id' => 'required|integer|exists:attributes,id',
            'choices.*.options' => 'required|array|max:50', 'choices.*.options.*' => 'required|string|max:50',
            'variants' => 'array|max:' . StoreProductForm::MAX_VARIANTS, 'variants.*.type' => 'required|string',
            'variants.*.price' => "required|$price", 'variants.*.stock' => 'nullable|integer|between:0,1000000000',
            'options' => 'array|max:30', 'options.*.name' => 'required|string|max:191', 'options.*.type' => 'required|in:single,multi', 'options.*.required' => 'required|boolean',
            'options.*.min' => 'nullable|integer|between:0,100', 'options.*.max' => 'nullable|integer|between:0,100',
            'options.*.values' => 'required|array|between:1,100', 'options.*.values.*.label' => 'required|string|max:191', 'options.*.values.*.price' => "nullable|$price",
        ], [
            'variants.*' => __('panel.form_choice_prices'), 'choices.*' => __('panel.form_choice_empty'), 'options.*' => __('panel.form_option_empty'),
            'image.required' => __('panel.add_photo_required'), 'image' => __('panel.add_photo_wrong'), 'image.max' => __('panel.add_photo_wrong'), 'item_images.*.max' => __('panel.add_photo_wrong'),
            'uploaded' => __('panel.add_photo_wrong'), 'price.required' => __('panel.add_required'), 'price.*' => __('panel.add_price_wrong'), 'stock.*' => __('panel.add_stock_wrong'), 'max.*' => __('panel.add_stock_wrong'),
            'discount.*' => __('panel.add_discount_wrong'), 'to.after' => __('panel.add_times_wrong'), 'required' => __('panel.add_required'),
        ]);
        if ($validator->fails()) {
            $errors = collect($validator->errors()->messages())->map(fn ($words, $field) => ['code' => match ($first = strtok($field, '.')) {
                'variants' => 'choices', 'names', 'descriptions' => $field, default => $first,
            }, 'message' => $words[0]])->unique('code')->values();

            return response()->json(['errors' => $errors], 422);
        }
        $in = $validator->validated() + ['tags' => [], 'nutritions' => [], 'allergies' => [], 'addons' => [], 'removed' => []];
        foreach (['tags', 'nutritions', 'allergies', 'addons', 'removed'] as $list) {
            $in[$list] = array_values(array_unique(array_filter(array_map(fn ($word) => trim(str_replace(',', ' ', (string) $word)), $in[$list] ?? []), fn ($word) => $word !== '')));
        }
        if (Helpers::getTaxSystemType(false)['productWiseTax']) {
            $in['taxes'] = array_values(array_unique(array_map(intval(...), $in['taxes'] ?? [])));
        } else {
            unset($in['taxes']);
        }
        if ($refusal = StoreProductForm::refusal($in)) {
            return $this->wrong($refusal[0], __("panel.$refusal[1]", ['max' => StoreProductForm::MAX_VARIANTS]));
        }
        $pictures = count(StoreProductForm::pictures($was)) - count($in['removed']) + count($request->file('item_images', []));
        if ($pictures > StoreProductForm::MAX_PICTURES && $request->hasFile('item_images')) {
            return $this->wrong('item_images', __('panel.form_pictures_many', ['max' => StoreProductForm::MAX_PICTURES]));
        }
        if (filled($in['barcode'] ?? null) && array_diff((new StoreMenuService($store))->withBarcode($in['barcode']), [$item?->id])) {
            return $this->wrong('barcode', __('panel.add_already'));
        }

        $done = $form->save($in, $request, $item, $was, (bool) $gallery);
        if (isset($done['errors'])) {
            return $this->wrong('refused', $done['errors'][0]['message'] ?? __('panel.failed'));
        }
        $name = $in['name'] ?? $item?->name;
        $said = match (true) {
            $done['managed'] => 'form_saved_managed',
            $done['waiting'] => $item?->is_approved ? 'form_saved_waiting' : 'add_waiting',
            default => $item ? 'form_saved' : 'add_done',
        };

        return response()->json(['id' => $done['id'], 'waiting' => $done['waiting'], 'message' => __("panel.$said", ['name' => "\u{2068}$name\u{2069}"]),
            'to' => $done['waiting'] ? ActingStore::route('pending_item_list') : ActingStore::route('view', $done['id'])]);
    }

    private function wrong(string $field, string $words, int $status = 422): JsonResponse
    {
        return response()->json(['errors' => [['code' => $field, 'message' => $words]]], $status);
    }

    private function mayNotEdit(Store $store): bool
    {
        return !ActingStore::on() && !$store->item_section && $store->product_uploaad_check === 'commission';
    }

    private function product(bool $waiting, $id): Item|TempProduct
    {
        return StoreOwned::inPanel(($waiting ? TempProduct::class : Item::class)::withoutGlobalScope('translate')->with('translations'), $id);
    }

    /** Products of other stores only where Waddy opened the gallery to all of them. */
    private function fromGallery(Store $store, $id): Item
    {
        abort_unless(ActingStore::on() || Helpers::get_mail_status('product_gallery'), 404);
        $items = Item::withoutGlobalScope('translate')->with('translations')->where('is_approved', 1)->where('items.module_id', $store->module_id);
        if (ActingStore::on() || (int) Helpers::get_mail_status('access_all_products') === 1) {
            return $items->withoutGlobalScope(StoreScope::class)->findOrFail($id);
        }

        return StoreOwned::inPanel($items, $id);
    }

    private function page(Item|TempProduct|null $product, bool $gallery = false)
    {
        $store = Helpers::get_store_data();
        $form = new StoreProductForm($store);
        $start = $form->start($product, $gallery);
        if (!$product) {
            $start['name'] = mb_substr(trim((string) request()->query('name')), 0, 191); // from "customers searched for" on Home
        }
        $waiting = $product instanceof TempProduct;
        $tax = Helpers::getTaxSystemType();
        $rules = ItemApproval::rules();
        $words = fn (string $table, string $word) => DB::table($table)->orderBy($word)->limit(500)->pluck($word)->all();
        $new = !$product || $gallery;

        return view('vendor-views.product.form', [
            'store' => $store, 'type' => $store->module->module_type, 'form' => $form, 'start' => $start, 'product' => $product,
            'new' => $new, 'gallery' => $gallery, 'waiting' => $waiting,
            'managed' => !$new && ($waiting ? DB::table('items')->where('id', $product->item_id)->value('catalog_product_id') : $product->catalog_product_id),
            'action' => $new ? ActingStore::route('form.add') : ActingStore::route('form.save', $waiting ? $product->item_id : $product->id),
            'approval' => $new ? $rules['new'] : $rules['anything'],
            'categories' => StoreProductAdd::categories($store),
            'categoryNow' => $start['category_id'] ? \App\Models\Category::find($start['category_id']) : null,
            'units' => $form->has('unit') ? Unit::orderBy('unit')->get() : collect(),
            'conditions' => $form->has('common_condition') ? CommonCondition::get(['id', 'name']) : collect(),
            'brands' => $form->has('brand') ? Brand::active()->where(fn ($q) => $q->where('module_id', $store->module_id)->orWhereNull('module_id'))->get() : collect(),
            'addons' => $form->has('add_on') ? AddOn::where('store_id', $store->id)->orderBy('name')->get() : collect(),
            'attributes' => $store->module->module_type !== 'food' ? \App\Models\Attribute::orderBy('name')->get(['id', 'name']) : collect(),
            'taxes' => $tax['productWiseTax'] ? $tax['taxVats'] : [],
            'languages' => MenuController::otherLanguages(),
            'known' => ['nutritions' => $form->has('nutrition') ? $words('nutritions', 'nutrition') : [], 'allergies' => $form->has('allergy') ? $words('allergies', 'allergy') : [], 'generic_name' => $form->has('generic_name') ? $words('generic_names', 'generic_name') : []],
        ]);
    }
}
