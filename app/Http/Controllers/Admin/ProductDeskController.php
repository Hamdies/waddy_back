<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Zone;
use App\Scopes\StoreScope;
use App\Services\AdminPanel\ApprovalDesk;
use App\Services\AdminPanel\ProductDesk;
use App\Services\AdminPanel\Scope;
use App\Services\AdminPanel\StoreDesk;
use App\Services\SheetDownload;
use App\Support\AppClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Products of all stores (AD-5): the list, approvals, and the way to one store's own list and form. */
class ProductDeskController extends Controller
{
    public function index(Request $request)
    {
        // Addresses of the list before AD-5.
        if ($store = self::number($request, 'store_id')) {
            return to_route('admin.products.store.list', $store);
        }
        [$with, $sort] = self::asked($request);
        $counts = ProductDesk::counts($with);

        return view('admin-views.products.list', ['with' => $with, 'sort' => $sort, 'counts' => $counts, 'rows' => ProductDesk::page($with, $sort, $counts[$with['show']]),
            'zones' => Zone::where('status', 1)->orderBy('name')->get(['id', 'name', 'display_name'])]);
    }

    public function file(Request $request)
    {
        [$with] = self::asked($request);
        $heads = [__('admin.col_number'), ...array_map(fn ($word) => __("panel.$word"), ['add_name', 'add_category']), __('admin.find_store'), __('panel.product_price'), __('panel.form_discount'), __('panel.add_stock'), __('panel.add_barcode'), __('admin.col_state')];
        $rows = (function () use ($with) {
            foreach (ProductDesk::all($with) as $row) {
                yield [$row->id, $row->name, $row->category, $row->store, (float) $row->price, $row->discount > 0 ? (float) $row->discount . ($row->discount_type === 'amount' ? '' : '%') : '', $row->counted ? (int) $row->stock : '', $row->barcode, __("admin.item_is_$row->state")];
            }
        })();

        return SheetDownload::make('products-' . AppClock::now()->toDateString() . '.xlsx', $heads, $rows);
    }

    /** Which store: to see its list, to add a product, to upload a file, or to copy one of another store. */
    public function pick(Request $request)
    {
        $for = in_array($request->query('for'), ['new', 'copy', 'upload'], true) ? $request->query('for') : 'list';
        $item = $for === 'copy' ? self::item(self::number($request, 'item') ?? 0) : null;
        $typed = self::typed($request);
        $stores = StoreDesk::joined()->with('zone')->when($item, fn ($q) => $q->where('module_id', $item->module_id)->whereKeyNot($item->store_id))
            ->when($typed !== '', fn ($q) => StoreDesk::named($q, $typed))->orderBy('name')->paginate(ProductDesk::PER_PAGE)->withQueryString();

        return view('admin-views.products.pick', ['for' => $for, 'item' => $item, 'typed' => $typed, 'stores' => $stores, 'to' => fn ($store) => match ($for) {
            'new' => route('admin.products.store.add-new', $store),
            'upload' => route('admin.products.store.bulk-import', $store),
            'copy' => route('admin.products.store.edit', ['store' => $store, 'id' => $item->id, 'product_gellary' => 1]),
            default => route('admin.products.store.list', $store),
        }]);
    }

    /** One product, when only its number is known. */
    public function open($item)
    {
        $item = self::item((int) $item);

        return to_route('admin.products.store.view', ['store' => $item->store_id, 'id' => $item->id]);
    }

    private static function item(int $id): Item
    {
        return Item::withoutGlobalScope(StoreScope::class)->whereHas('store')->findOrFail($id);
    }

    // --------------------------------------------------------------- approvals

    public function approvals(Request $request)
    {
        $show = $request->query('show') === 'refused' ? 'refused' : 'waiting';
        $typed = self::typed($request);
        $store = self::number($request, 'store');
        $rows = ApprovalDesk::page($show, $typed, $store);
        $open = ($id = self::number($request, 'open')) ? ApprovalDesk::waiting($show)->with(['store', 'item'])->find($id) : null;
        $one = $open ?? $rows->first();

        return view('admin-views.products.approvals', ['show' => $show, 'typed' => $typed, 'store' => $store, 'rows' => $rows, 'opened' => (bool) $open, 'one' => $one, 'detail' => $one ? ApprovalDesk::detail($one) : null,
            'same' => $one && !$store && $show === 'waiting' ? ApprovalDesk::waiting()->where('store_id', $one->store_id)->count() : 0, 'reasons' => ApprovalDesk::REASONS]);
    }

    public function decide(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), ['ids' => 'required|array|max:' . ApprovalDesk::PER_PAGE, 'ids.*' => 'integer', 'yes' => 'required|boolean', 'reason' => 'nullable|string|max:40', 'other' => 'nullable|string|max:400']);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }
        $said = $validator->validated();
        $yes = (bool) $said['yes'];
        // The store may read either language.
        $why = in_array($said['reason'] ?? null, ApprovalDesk::REASONS, true) ? __("admin.itemno_$said[reason]", [], 'ar') . ' · ' . __("admin.itemno_$said[reason]", [], 'en') : trim($said['other'] ?? '');
        if (!$yes && $why === '') {
            return response()->json(['message' => __('admin.paperno_why')], 422);
        }
        @set_time_limit(120);
        [$done, $name] = ApprovalDesk::decide(array_values(array_unique(array_map(intval(...), $said['ids']))), $yes, $why);
        if (!$done) {
            return response()->json(['message' => __('admin.item_already')], 422);
        }

        return response()->json(['message' => $done > 1 ? trans_choice('admin.item_yes_many', $done, ['count' => $done]) : __($yes ? 'admin.item_yes_done' : 'admin.item_no_done', ['name' => "\u{2068}$name\u{2069}"]),
            'to' => route('admin.products.approvals', array_filter(['store' => self::number($request, 'store')]))]);
    }

    // ----------------------------------------------------------------- reading

    /** @return array{0: array, 1: string} */
    private static function asked(Request $request): array
    {
        $one = fn (string $key, array $from) => in_array($request->query($key), $from, true) ? $request->query($key) : $from[0];

        return [['show' => $one('show', ProductDesk::SHOWS), 'kind' => $one('kind', ['', 'food', 'grocery', 'pets']) ?: null, 'zone' => self::number($request, 'zone'), 'typed' => self::typed($request)], $one('sort', ProductDesk::SORTS)];
    }

    private static function number(Request $request, string $key): ?int
    {
        $value = $request->input($key);

        return (is_string($value) || is_int($value)) && preg_match('/^\d{1,9}$/', (string) $value) ? (int) $value : null;
    }

    private static function typed(Request $request): string
    {
        return is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';
    }
}
