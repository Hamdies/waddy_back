<?php

namespace App\Support;

use App\Models\Store;

/**
 * AD-5: Waddy works on one store's products with the pages of the store's own dashboard.
 * Http\Middleware\ActAsStore names the store, after the admin's sign-in, rights and zone were checked.
 */
class ActingStore
{
    private const KEY = 'acting_store';

    /** Pages that all stores share in the admin. */
    private const SHARED = ['pending_item_list' => 'admin.products.approvals', 'product_gallery' => 'admin.products.index'];

    public static function set(Store $store): void
    {
        request()->attributes->set(self::KEY, $store);
    }

    public static function get(): ?Store
    {
        return request()->attributes->get(self::KEY);
    }

    /** Waddy's own changes need no approval, and the store's limits are not Waddy's. */
    public static function on(): bool
    {
        return self::get() !== null;
    }

    /** The address of a product page: `menu.items` is vendor.item.menu.items or the same page in the admin. */
    public static function route(string $name, mixed $with = []): string
    {
        $with = is_array($with) ? $with : [$with];

        return match (true) {
            !self::on() => route("vendor.item.$name", $with),
            isset(self::SHARED[$name]) => route(self::SHARED[$name], $with),
            default => route("admin.products.store.$name", ['store' => self::get()->id] + $with),
        };
    }

    public static function layout(): string
    {
        return self::on() ? 'layouts.admin.next' : 'layouts.vendor.next';
    }
}
