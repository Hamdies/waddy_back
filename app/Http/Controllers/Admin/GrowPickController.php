<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminPanel\People;
use App\Services\AdminPanel\ProductDesk;
use App\Services\AdminPanel\StoreDesk;
use App\Services\Search\SearchQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The stores, products or customers an offer is for, looked up while typing (AD-7). */
class GrowPickController extends Controller
{
    private const MOST = 8;

    public function __invoke(Request $request, string $what): JsonResponse
    {
        abort_unless(in_array($what, ['stores', 'products', 'customers'], true), 403);
        // Names and phones of customers are for fewer people than names of stores.
        abort_if($what === 'customers' && !array_filter(['coupon', 'cashback', 'notification', 'customer_management'], Helpers::module_permission_check(...)), 403);
        $typed = mb_substr(trim((string) (is_string($request->query('q')) ? $request->query('q') : '')), 0, 80);

        return response()->json(['rows' => $typed === '' ? [] : $this->$what($typed)->values()]);
    }

    /** Those with the words in their name before those whose owner has them. */
    private function stores(string $typed): Collection
    {
        return StoreDesk::named(StoreDesk::joined()->with('zone'), $typed)->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [SearchQuery::contains($typed)])->orderByDesc('status')->orderBy('name')->limit(self::MOST)->get()
            ->map(fn ($store) => ['id' => $store->id, 'text' => $store->name, 'small' => implode(' · ', array_filter([StoreDesk::kind($store->module_id), $store->zone?->display_name ?: $store->zone?->name]))]);
    }

    private function products(string $typed): Collection
    {
        $ids = ProductDesk::filtered(['show' => 'all', 'kind' => null, 'zone' => null, 'typed' => $typed])->where('i.status', 1)->orderByDesc('i.order_count')->orderByDesc('i.id')->limit(self::MOST)->pluck('i.id');

        return ProductDesk::rows($ids)->map(fn ($item) => ['id' => $item->id, 'text' => $item->name, 'small' => $item->store]);
    }

    private function customers(string $typed): Collection
    {
        return People::named(User::query(), $typed, 'users')->orderByDesc('users.id')->limit(self::MOST)->get(['users.id', 'users.f_name', 'users.l_name', 'users.phone'])
            ->map(fn ($user) => ['id' => $user->id, 'text' => trim("$user->f_name $user->l_name") ?: (string) $user->phone, 'small' => "\u{2066}$user->phone\u{2069}"]);
    }
}
