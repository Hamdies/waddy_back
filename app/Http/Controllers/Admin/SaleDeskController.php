<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Item;
use App\Scopes\StoreScope;
use App\Services\AdminPanel\PromoDesk;
use App\Services\AdminPanel\Scope;
use App\Services\AdminPanel\StoreDesk;
use App\Support\StoreWords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Products at a lower price for some hours, and only so many of each (AD-7). */
class SaleDeskController extends Controller
{
    public function index(Request $request)
    {
        $sales = FlashSale::withoutGlobalScope('translate')->with('translations')->withCount('products')->withSum('products as sold', 'sold')->orderByRaw('CASE WHEN end_date >= ? THEN 0 ELSE 1 END', [now()->format('Y-m-d H:i:s')])->latest('id')->paginate(30);

        return view('admin-views.grow.sales', ['sales' => $sales, 'kinds' => StoreDesk::kinds(), 'may' => !Scope::adminZone(), 'add' => $request->boolean('add')]);
    }

    public function show($sale)
    {
        $sale = FlashSale::withoutGlobalScope('translate')->with('translations')->findOrFail($sale);

        return view('admin-views.grow.sale', ['sale' => $sale, 'rows' => self::rows($sale)->with(['item' => fn ($q) => $q->withoutGlobalScope(StoreScope::class)->with('store')])->latest('id')->paginate(50), 'may' => !Scope::adminZone()]);
    }

    /** The products of a sale; of a zone, only those of its stores. */
    private static function rows(FlashSale $sale): Builder
    {
        return FlashSaleItem::where('flash_sale_id', $sale->id)->when(Scope::adminZone(), fn ($q, $zone) => $q->whereIn('item_id', DB::table('items')->join('stores', 'stores.id', '=', 'items.store_id')->where('stores.zone_id', $zone)->select('items.id')));
    }

    public function save(Request $request, $sale = null): JsonResponse
    {
        abort_if((bool) Scope::adminZone(), 403);
        $sale = $sale ? FlashSale::withoutGlobalScope('translate')->findOrFail($sale) : new FlashSale;
        $validator = Validator::make($request->all(), [
            'title_en' => 'required_without:title_ar|nullable|string|max:100', 'title_ar' => 'nullable|string|max:100', 'module' => 'required|integer|in:' . StoreDesk::kinds()->pluck('id')->implode(','),
            'start_date' => 'required|date_format:Y-m-d', 'from_time' => 'required|date_format:H:i', 'end_date' => 'required|date_format:Y-m-d', 'until_time' => 'required|date_format:H:i', 'share' => 'required|numeric|min:0|max:100',
        ], ['title_en.*' => __('admin.bonus_wrong_name'), 'title_ar.*' => __('admin.bonus_wrong_name'), 'module.*' => __('admin.word_kind_missing'), 'share.*' => __('admin.sale_wrong_share'), '*' => __('admin.sale_wrong_hours')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        [$from, $until] = ["{$said['start_date']} {$said['from_time']}:00", "{$said['end_date']} {$said['until_time']}:00"];
        if ($until <= $from) {
            return self::wrong(__('admin.sale_wrong_hours'), 'end_date');
        }
        $items = $sale->exists ? $sale->products()->pluck('item_id')->all() : [];
        if ($items && $sale->module_id != $said['module']) {
            return self::wrong(__('admin.sale_kind_stays'), 'module');
        }
        if ($other = PromoDesk::twice($items, $sale, $from, $until)) {
            return self::wrong(__('admin.sale_wrong_twice', ['sale' => $other->title, 'name' => Item::withoutGlobalScopes()->find($other->item_id)?->getRawOriginal('name')]), 'start_date');
        }
        $new = !$sale->exists;
        DB::transaction(function () use ($sale, $said, $from, $until, $new) {
            $sale->forceFill(['start_date' => $from, 'end_date' => $until, 'module_id' => $said['module'], 'admin_discount_percentage' => $said['share'], 'vendor_discount_percentage' => 100 - $said['share'], 'title' => ($said['title_en'] ?? '') ?: $said['title_ar'], ...($new ? ['is_publish' => 0] : [])])->save();
            StoreWords::write($sale, 'title', ['en' => $said['title_en'] ?? '', 'ar' => $said['title_ar'] ?? '']);
            $sale->save();
        });

        return response()->json(['message' => __('admin.sale_saved'), ...($new ? ['to' => route('admin.grow.sales.show', $sale->id)] : [])]);
    }

    public function turn(Request $request, $sale): JsonResponse
    {
        abort_if((bool) Scope::adminZone(), 403);
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        $sale = FlashSale::findOrFail($sale);
        if ($on && !$sale->products()->exists()) {
            return self::wrong(__('admin.sale_empty'), 'status');
        }
        $sale->forceFill(['is_publish' => $on])->save();

        return response()->json(['message' => __($on ? 'admin.sale_on' : 'admin.sale_off')]);
    }

    public function drop($sale): JsonResponse
    {
        abort_if((bool) Scope::adminZone(), 403);
        $sale = FlashSale::findOrFail($sale);
        DB::transaction(function () use ($sale) {
            $sale->products()->delete();
            $sale->translations()->delete();
            $sale->delete();
        });

        return response()->json(['message' => __('admin.sale_gone'), 'to' => route('admin.grow.sales')]);
    }

    // -------------------------------------------------------------- its products

    public function saveItem(Request $request, $sale, $row = null): JsonResponse
    {
        $sale = FlashSale::findOrFail($sale);
        $row = $row ? self::rows($sale)->findOrFail($row) : (new FlashSaleItem)->forceFill(['status' => 1, 'sold' => 0]);
        $validator = Validator::make($request->all(), [
            'product' => [$row->exists ? 'exclude' : 'required', 'integer'], 'kind' => 'required|in:percent,amount', 'discount' => 'required|numeric|min:0.01|max:100000', 'stock' => 'required|integer|min:1|max:1000000',
        ], ['product.*' => __('admin.banner_wrong_product'), 'kind.*' => __('admin.offer_wrong_value'), 'discount.*' => __('admin.offer_wrong_value'), 'stock.*' => __('admin.sale_wrong_stock')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        // Of the person's zone, and a product customers can buy.
        $item = Item::withoutGlobalScope(StoreScope::class)->with('store')->where('is_approved', 1)->find($row->item_id ?? $said['product']);
        if (!$item?->store) {
            return self::wrong(__('admin.banner_wrong_product'), 'product');
        }
        if (!$row->exists) {
            if ($item->module_id != $sale->module_id) {
                return self::wrong(__('admin.sale_other_kind', ['kind' => StoreDesk::kind($sale->module_id)]), 'product');
            }
            if ($sale->products()->where('item_id', $item->id)->exists()) {
                return self::wrong(__('admin.sale_has_it'), 'product');
            }
            if ($other = PromoDesk::twice([$item->id], $sale, $sale->start_date->format('Y-m-d H:i:s'), $sale->end_date->format('Y-m-d H:i:s'))) {
                return self::wrong(__('admin.sale_wrong_twice', ['sale' => $other->title, 'name' => $item->name]), 'product');
            }
        }
        $row->forceFill(['discount_type' => $said['kind'], 'discount' => $said['discount']]);
        // The cheapest size must still cost something.
        $least = collect(json_decode((string) $item->variations, true))->pluck('price')->push($item->price)->filter(fn ($price) => $price > 0)->min() ?? 0;
        if (PromoDesk::price($row, (float) $least) <= 0) {
            return self::wrong(__('admin.sale_wrong_free'), 'discount');
        }
        if ($item->module?->module_type !== 'food' && !$row->exists && $said['stock'] > $item->stock) {
            return self::wrong(__('admin.sale_wrong_more', ['count' => (int) $item->stock]), 'stock');
        }
        if ($said['stock'] < $row->sold) {
            return self::wrong(__('admin.sale_wrong_less', ['count' => (int) $row->sold]), 'stock');
        }
        $price = PromoDesk::price($row, (float) $item->price);
        $row->forceFill(['flash_sale_id' => $sale->id, 'item_id' => $item->id, 'stock' => $said['stock'], 'available_stock' => $said['stock'] - $row->sold, 'price' => $price, 'discount_amount' => $item->price - $price])->save();

        return response()->json(['message' => __('admin.sale_item_saved', ['name' => $item->name])]);
    }

    public function turnItem(Request $request, $sale, $row): JsonResponse
    {
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        self::rows(FlashSale::findOrFail($sale))->findOrFail($row)->forceFill(['status' => $on])->save();

        return response()->json(['message' => __($on ? 'admin.sale_item_on' : 'admin.sale_item_off')]);
    }

    public function dropItem($sale, $row): JsonResponse
    {
        self::rows(FlashSale::findOrFail($sale))->findOrFail($row)->delete();

        return response()->json(['message' => __('admin.sale_item_gone')]);
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
