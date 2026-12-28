<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\AddOn;
use App\Models\AddonCategory;
use App\Support\StoreOwned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Extras a customer can add to a dish (RD-7). */
class AddOnController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->search);
        $languages = MenuController::otherLanguages();
        $tax = Helpers::getTaxSystemType();
        $addons = AddOn::where('store_id', Helpers::get_store_id())->orderBy('name')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            ->paginate(config('default_pagination'))->withQueryString();
        $names = $this->texts($addons->pluck('id')->all());
        $taxes = $tax['productWiseTax'] ? DB::table('taxables')->where('taxable_type', AddOn::class)->whereIn('taxable_id', $addons->pluck('id'))->get(['taxable_id', 'tax_id'])->groupBy('taxable_id') : collect();
        foreach ($addons as $addon) {
            $addon->names = ($names[$addon->id] ?? collect())->pluck('value', 'locale')->all();
            $addon->taxes = ($taxes[$addon->id] ?? collect())->pluck('tax_id')->map(intval(...))->all();
        }

        return view('vendor-views.addon.index', ['addons' => $addons, 'search' => $search, 'languages' => $languages, 'categories' => $this->categories(),
            'taxes' => $tax['productWiseTax'] ? $tax['taxVats'] : [], 'mayEdit' => (bool) Helpers::get_store_data()->item_section]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, new AddOn, 'addon_added');
    }

    public function update(Request $request, $id): JsonResponse
    {
        return $this->save($request, StoreOwned::inPanel(AddOn::class, $id), 'addon_saved');
    }

    public function delete($id): JsonResponse
    {
        if ($no = $this->mayNot()) {
            return $no;
        }
        $addon = StoreOwned::inPanel(AddOn::class, $id);
        $name = $addon->name;
        DB::transaction(function () use ($addon) {
            $addon->translations()->delete();
            $addon->taxVats()->delete();
            $addon->delete();
        });

        return response()->json(['message' => __('panel.item_deleted', ['name' => "\u{2068}$name\u{2069}"])]);
    }

    private function save(Request $request, AddOn $addon, string $said): JsonResponse
    {
        if ($no = $this->mayNot()) {
            return $no;
        }
        $categories = $this->categories()->pluck('id');
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:191', 'names' => 'nullable|array', 'names.*' => 'nullable|string|max:191',
            'price' => 'required|numeric|between:0,999999999999.99',
            'category_id' => $categories->isEmpty() ? 'nullable' : ['required', Rule::in([...$categories, $addon->addon_category_id])],
            'taxes' => 'nullable|array', 'taxes.*' => 'integer|exists:taxes,id',
        ], ['name.required' => __('panel.addon_name_needed'), 'price.*' => __('panel.addon_price_wrong'), 'category_id.*' => __('panel.addon_category_needed')]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 422);
        }
        $name = trim($request->name);
        DB::transaction(function () use ($request, $addon, $name) {
            $here = app()->getLocale();
            $write = fn (string $locale, ?string $value) => DB::table('translations')->updateOrInsert(['translationable_type' => AddOn::class, 'translationable_id' => $addon->id, 'locale' => $locale, 'key' => 'name'], ['value' => $value]);
            $saved = $addon->exists ? DB::table('translations')->where(['translationable_type' => AddOn::class, 'translationable_id' => $addon->id, 'locale' => $here, 'key' => 'name'])->value('value') : null;
            // The name without a language moves along while it says the same, as in the products list.
            $addon->name = !$addon->exists || $saved === null || $saved === $addon->getRawOriginal('name') ? $name : $addon->getRawOriginal('name');
            $addon->price = $request->price;
            $addon->store_id = Helpers::get_store_id();
            if ($request->filled('category_id')) {
                $addon->addon_category_id = $request->category_id;
            }
            $addon->save();
            $write($here, $name);
            foreach (MenuController::otherLanguages() as $code) {
                $typed = trim((string) $request->input("names.$code"));
                $typed === '' ? DB::table('translations')->where(['translationable_type' => AddOn::class, 'translationable_id' => $addon->id, 'locale' => $code, 'key' => 'name'])->delete() : $write($code, $typed);
            }
            if (Helpers::getTaxSystemType(false)['productWiseTax']) {
                $setup = DB::table('system_tax_setups')->where('is_active', 1)->where('is_default', 1)->value('id');
                DB::table('taxables')->where(['taxable_type' => AddOn::class, 'taxable_id' => $addon->id])->delete();
                DB::table('taxables')->insert(array_map(fn ($tax) => ['taxable_type' => AddOn::class, 'taxable_id' => $addon->id, 'system_tax_setup_id' => $setup, 'tax_id' => (int) $tax], array_values(array_unique($request->input('taxes', [])))));
            }
        });

        return response()->json(['id' => $addon->id, 'message' => __("panel.$said", ['name' => "\u{2068}$name\u{2069}"])]);
    }

    private function mayNot(): ?JsonResponse
    {
        return Helpers::get_store_data()->item_section ? null : response()->json(['errors' => [['code' => 'refused', 'message' => __('panel.add_not_allowed')]]], 403);
    }

    private function categories(): Collection
    {
        $store = Helpers::get_store_data();

        return AddonCategory::where(fn ($query) => $query->whereNull('store_id')->orWhere('store_id', $store->id))
            ->where(fn ($query) => $query->where('module_id', $store->module_id)->orWhereNull('module_id'))->where('status', 1)->get(['id', 'name']);
    }

    private function texts(array $ids): Collection
    {
        return DB::table('translations')->where('translationable_type', AddOn::class)->whereIn('translationable_id', $ids)->where('key', 'name')->get(['translationable_id', 'locale', 'value'])->groupBy('translationable_id');
    }
}
