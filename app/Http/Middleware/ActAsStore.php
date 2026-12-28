<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Support\ActingStore;
use Closure;
use Illuminate\Http\Request;

/** For admin addresses with {store}: what follows works on that store. People of one zone reach only its stores (ZoneScope). */
class ActAsStore
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(auth('admin')->check(), 403);
        ActingStore::set(Store::with(['module', 'storeConfig'])->findOrFail($request->route('store')));
        // The store dashboard's controllers read their values by place.
        $request->route()->forgetParameter('store');

        return $next($request);
    }
}
