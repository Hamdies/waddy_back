<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Api\V1\Vendor\MenuController as AppMenuController;
use App\Models\Category;
use App\Models\Item;
use App\Models\Store;
use App\Models\StoreConfig;
use App\Support\StoreOwned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** VD-3: the dashboard's product list. The same counts, pages and changes as the app's Menu tab, for the signed-in store. */
class MenuController extends AppMenuController
{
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
        $categoryIds = DB::table('items')->whereIntegerInRaw('id', $ids)->pluck('category_id', 'id');
        $categories = Category::whereIn('id', $categoryIds->filter()->unique()->values())->get()->pluck('name', 'id');
        $taxes = Helpers::getTaxSystemType(false)['productWiseTax'] && $ids
            ? DB::table('taxables')->join('taxes', 'taxes.id', '=', 'taxables.tax_id')->where('taxable_type', Item::class)->whereIntegerInRaw('taxable_id', $ids)
                ->get(['taxable_id', 'name', 'tax_rate'])->groupBy('taxable_id') : collect();
        foreach ($data['items'] as &$item) {
            $item['price_text'] = Helpers::format_currency($item['price']);
            $item['category_name'] = $categories[$categoryIds[$item['id']] ?? 0] ?? null;
            $item['taxes'] = ($taxes[$item['id']] ?? collect())->map(fn ($tax) => "$tax->name ($tax->tax_rate%)")->all();
        }

        return $response->setData($data);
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
        if (!$this->store($request)->item_section) {
            return $this->refuse('unauthorized', 'messages.permission_denied');
        }
        StoreOwned::inPanel(Item::class, $request->id);
        DB::table('items')->where('id', $request->id)->update(['recommended' => $request->boolean('recommended') ? 1 : 0, 'updated_at' => now()]);

        return response()->json(['recommended' => $request->boolean('recommended')]);
    }
}
