<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\ItemAvailabilityService;
use App\Services\StoreMenuService;
use App\Support\ActingStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** LC-3: the store app's Menu tab and Stock count. See StoreMenuService. The dashboard's product list extends it. */
class MenuController extends Controller
{
    /** Most products in one change; an undo of "select all" sends its ids back. */
    private const MAX_IDS = 100000;
    private const MAX_COUNTS = 200;

    /** Which lists there are; the dashboard has more. */
    protected const FILTERS = StoreMenuService::FILTERS;

    protected const RULE = [
        'category_id' => 'nullable|integer|min:0',
        'search' => 'nullable|string|max:255',
        'countable' => 'nullable|boolean',
        'sub_category_id' => 'nullable|integer|min:0',
        'type' => 'nullable|in:all,veg,non_veg',
    ];

    public function summary(Request $request): JsonResponse
    {
        if ($refused = $this->invalid($request->all(), self::RULE)) {
            return $refused;
        }
        return response()->json($this->menu($request)->summary($request->search, $request->boolean('countable')));
    }

    public function items(Request $request): JsonResponse
    {
        if ($refused = $this->invalid($request->all(), self::RULE + [
            'filter' => ['nullable', Rule::in(static::FILTERS)],
            'page' => 'nullable|integer|min:1',
            'ids' => 'nullable|string|max:1000',
        ])) {
            return $refused;
        }
        $menu = $this->menu($request);
        // A few products again, e.g. after editing one.
        if ($request->filled('ids')) {
            return response()->json(['items' => $menu->rows(array_slice($this->ids(explode(',', $request->ids)), 0, StoreMenuService::PER_PAGE))]);
        }
        return response()->json($menu->page($this->rule($request->all()), (int) ($request->page ?: 1)));
    }

    /**
     * {status, for, ids: [...]} or, for "select all",
     * {status, for, all: {category_id, filter, search}, except: [...], expected: 1240},
     * where `expected` is the number of products the store confirmed.
     */
    public function status(Request $request): JsonResponse
    {
        if ($refused = $this->invalid($request->only(['status', 'for']), [
            'status' => 'required|boolean',
            'for' => ['nullable', Rule::in(ItemAvailabilityService::FOR_OPTIONS)],
        ])) {
            return $refused;
        }
        $store = $this->store($request);
        if (!ActingStore::on() && !$store->item_section && $store->product_uploaad_check === 'commission') {
            return $this->refuse('unauthorized', 'messages.permission_denied');
        }
        $menu = $this->menu($request);
        $ids = $this->chosen($request, $menu);
        if ($ids instanceof JsonResponse) {
            return $ids;
        }
        $done = $menu->setStatus($ids, $request->boolean('status'), $request->input('for') ?: 'manual');
        if ($done === null) {
            return $this->refuse('unauthorized', 'messages.Your_current_package_doesnot_allow_to_activate_more_then_allocated_items_in_your_package');
        }
        return response()->json([
            'changed_ids' => $done['ids'],
            'available_again_at' => $done['available_again_at']?->toIso8601String(),
        ]);
    }

    /** The ids in `ids`, or those that `all`, `except` and `expected` stand for; an answer when they are not right. */
    protected function chosen(Request $request, StoreMenuService $menu): array|JsonResponse
    {
        $all = $request->input('all');
        if ($refused = $this->invalid($request->only(['expected', 'all']) + ['ids_sent' => is_array($request->input('ids'))], [
            'all' => 'nullable|array',
            'all.category_id' => self::RULE['category_id'],
            'all.search' => self::RULE['search'],
            'all.countable' => self::RULE['countable'],
            'all.sub_category_id' => self::RULE['sub_category_id'],
            'all.type' => self::RULE['type'],
            'all.filter' => ['nullable', Rule::in(static::FILTERS)],
            'expected' => 'required_with:all|integer|min:0',
            'ids_sent' => $all === null ? 'accepted' : 'declined',
        ])) {
            return $refused;
        }
        if ($all !== null) {
            $ids = $menu->idsMatching($this->rule($all), $this->ids($request->input('except', [])));

            return count($ids) === (int) $request->expected ? $ids : $this->refuse('changed', 'messages.menu_changed_since', 409, ['matching' => count($ids)]);
        }
        $ids = $this->ids($request->input('ids'));

        return count($ids) > self::MAX_IDS ? $this->refuse('ids', 'messages.not_found') : $ids;
    }

    /** {counts: [{id, stock}, ...]}, at most 200 in one call. */
    public function stock(Request $request): JsonResponse
    {
        if ($refused = $this->invalid($request->all(), [
            'counts' => 'required|array|max:' . self::MAX_COUNTS,
            'counts.*.id' => 'required|integer|distinct',
            'counts.*.stock' => 'required|integer|min:0|max:1000000000',
        ])) {
            return $refused;
        }
        $counts = [];
        foreach ($request->input('counts') as $count) {
            $counts[(int) $count['id']] = (int) $count['stock'];
        }
        return response()->json($this->menu($request)->saveStock($counts));
    }

    protected function store(Request $request): Store
    {
        return $request['vendor']->stores[0];
    }

    protected function menu(Request $request): StoreMenuService
    {
        return new StoreMenuService($this->store($request));
    }

    private function rule(array $input): array
    {
        return [
            'category_id' => isset($input['category_id']) ? (int) $input['category_id'] : null,
            'filter' => $input['filter'] ?? 'all',
            'search' => $input['search'] ?? null,
            'sub_category_id' => isset($input['sub_category_id']) ? (int) $input['sub_category_id'] : null,
            'type' => $input['type'] ?? null,
            'countable' => filter_var($input['countable'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /** Whole numbers only. By hand: Laravel's `ids.*` rules take seconds on tens of thousands of ids. */
    private function ids($values): array
    {
        $values = is_array($values) ? $values : [];
        return array_values(array_unique(array_map('intval', array_filter($values, fn ($v) => is_int($v) || (is_string($v) && ctype_digit($v))))));
    }

    protected function invalid(array $input, array $rules): ?JsonResponse
    {
        $validator = Validator::make($input, $rules);
        return $validator->fails() ? response()->json(['errors' => Helpers::error_processor($validator)], 403) : null;
    }

    protected function refuse(string $code, string $message, int $status = 403, array $extra = []): JsonResponse
    {
        return response()->json(['errors' => [['code' => $code, 'message' => translate($message)]]] + $extra, $status);
    }
}
