<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The old panel's page registry and badges. */
class Panel
{
    public const RESOURCES = [
        'orders' => Resources\OrdersResource::class,
        'zones' => Resources\ZonesResource::class,
    ];

    public static function resource(string $key): ?Resource
    {
        $class = self::RESOURCES[$key] ?? null;
        return $class ? app($class) : null;
    }

    public static function allowed(string $key): bool
    {
        if ($key === 'settings') {
            return Helpers::module_permission_check('settings') || Helpers::module_permission_check('business_settings');
        }
        $resource = self::resource($key);
        return $resource && ($resource->permission === null || Helpers::module_permission_check($resource->permission));
    }

    /** Config for every page this admin may open. */
    public static function config(): array
    {
        $out = [];
        foreach (array_keys(self::RESOURCES) as $key) {
            if (self::allowed($key)) {
                $out[$key] = self::resource($key)->config();
            }
        }
        return $out;
    }

    // ------------------------------------------------------------- badges

    public static function counts(string $mod): array
    {
        $c = [];
        $count = fn ($key, $code, $m = null) => self::allowed($key) ? self::resource($key)->statusCount($m ?? $mod, $code) : 0;

        if ($mod !== 'spots') {
            $c['orders'] = $count('orders', 'new') + $count('orders', 'preparing') + $count('orders', 'onway');
            $c['newOrders'] = $count('orders', 'new');
            $c['refunds'] = $count('orders', 'refundreq');
            $c['latestOrder'] = (int) self::orders($mod)->max('o.id');
        }
        return $c;
    }

    /** Orders in a module, within the admin's zone. */
    private static function orders(string $mod): Builder
    {
        $q = DB::table('orders as o')->join('stores as s', 's.id', '=', 'o.store_id');
        if ($zone = Scope::adminZone()) {
            $q->where('s.zone_id', $zone);
        }
        $ids = Scope::ids($mod);
        return $ids === null ? $q : $q->whereIn('o.module_id', $ids ?: [0]);
    }
}
