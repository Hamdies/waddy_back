<?php

namespace App\Support;

/** Who sent the request that runs now, for the history of an order (AD-2). */
class WhoActs
{
    /** @return array{0: string, 1: ?int} admin, vendor, deliveryman, customer or system, and their number */
    public static function now(): array
    {
        $request = request();
        $path = (string) $request->path();
        if (!app('router')->current()) {
            return ['system', null]; // the scheduler, the queue
        }
        if (auth('admin')->check() && preg_match('#^(admin|taxvat)#', $path)) {
            return ['admin', (int) auth('admin')->id()];
        }
        if (!str_starts_with($path, 'api/')) {
            return auth('vendor')->check() || auth('vendor_employee')->check() ? ['vendor', auth('vendor')->id()] : ['system', null];
        }
        // The store's and the rider's middleware put the person into the request.
        $rider = $request->input('dm');
        $store = $request->input('vendor');

        return match (true) {
            is_object($rider) => ['deliveryman', (int) $rider->id],
            is_object($store) => ['vendor', (int) $store->id],
            str_contains($path, 'customer/order') => ['customer', auth('api')->id()],
            default => ['system', null],
        };
    }
}
