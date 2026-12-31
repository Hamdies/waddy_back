<?php

namespace App\Services\AdminPanel;

use App\Models\Module;
use App\Models\Zone;
use App\Services\StoreOrderBoard;
use App\Support\StoreWords;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use MatanYadaev\EloquentSpatial\Objects\LineString;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Objects\Polygon;

/** Where Waddy delivers: the border of a zone, what delivery costs in it, how people pay (AD-8). */
class ZoneDesk
{
    /** Kinds that nobody delivers for. */
    public const NO_FEES = ['places', 'parcel', 'rental'];

    public const PAYMENTS = ['cash_on_delivery', 'digital_payment', 'offline_payment'];

    /** How orders are offered when riders are freelancers. */
    public const MODES = ['waves', 'offers', 'auto'];

    public const OPEN_ORDERS = ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'];

    private const MOST_CORNERS = 400;

    /** @return Collection<int, Zone> with what the person may see */
    public static function all(): Collection
    {
        return Zone::with('modules')->orderByDesc('status')->orderBy('name')->get();
    }

    /** @return array<string, Collection> what a zone has: name => zone => how many */
    public static function counts(): array
    {
        $count = fn (string $table) => DB::table($table)->whereNotNull('zone_id')->groupBy('zone_id')->selectRaw('zone_id, count(*) as many');

        return [
            'stores' => $count('stores')->where('status', 1)->pluck('many', 'zone_id'),
            'riders' => $count('delivery_men')->whereNull('store_id')->where('status', 1)->where('application_status', 'approved')->pluck('many', 'zone_id'),
            'orders' => $count('orders')->where('created_at', '>=', now()->subDays(30))->pluck('many', 'zone_id'),
        ];
    }

    /** Kinds of store that can be in a zone: those that are on, and those that are in it already. */
    public static function kinds(?Zone $zone = null): Collection
    {
        $has = $zone?->modules->pluck('id')->all() ?? [];

        return Module::orderBy('id')->get()->filter(fn ($kind) => $kind->status || in_array($kind->id, $has, true))->values();
    }

    /** @return array<int, int> kind => how many stores of it are on in the zone */
    public static function storesOf(Zone $zone): array
    {
        return DB::table('stores')->where('zone_id', $zone->id)->where('status', 1)->groupBy('module_id')->selectRaw('module_id, count(*) as many')->pluck('many', 'module_id')->all();
    }

    /** What a delivery costs, in words. */
    public static function fee(?object $kept): string
    {
        $money = StoreOrderBoard::money(...);
        if (!$kept) {
            return '';
        }
        if ($kept->delivery_charge_type === 'fixed') {
            return __('admin.zn_fee_fixed', ['fee' => $money((float) $kept->fixed_shipping_charge)]);
        }
        $most = (float) $kept->maximum_shipping_charge;

        return __($most > 0 ? 'admin.zn_fee_far_most' : 'admin.zn_fee_far', ['least' => $money((float) $kept->minimum_shipping_charge), 'km' => $money((float) $kept->per_km_shipping_charge), 'most' => $money($most)]);
    }

    public static function name(Zone $zone): string
    {
        return (string) ($zone->display_name ?: $zone->name);
    }

    /** Everything that is written down when a zone changes: part => words */
    public static function told(Zone $zone): array
    {
        $zone->load('modules');
        $names = array_unique(array_filter([...array_values(StoreWords::written($zone, 'name')), ...array_values(StoreWords::written($zone, 'display_name'))]));
        $told = ['name' => implode(' / ', $names), 'area' => __('admin.zn_corners', ['count' => count(self::corners($zone))]) . ' #' . substr(md5(json_encode(self::corners($zone))), 0, 4)];
        $told['pay'] = implode(', ', array_map(fn ($way) => __("admin.zn_$way"), array_filter(self::PAYMENTS, fn ($way) => $zone->$way)));
        $told['mode'] = __('admin.zn_mode_' . (in_array($zone->dispatch_mode, self::MODES, true) ? $zone->dispatch_mode : 'waves'));
        foreach ($zone->modules as $kind) {
            $cash = (float) $kind->pivot->maximum_cod_order_amount;
            $told["kind-$kind->id"] = $kind->module_name . (in_array($kind->module_type, self::NO_FEES, true) ? '' : ': ' . self::fee($kind->pivot) . ($cash > 0 ? ', ' . __('admin.zn_cash_to', ['most' => StoreOrderBoard::money($cash)]) : ''));
        }

        return $told;
    }

    // ------------------------------------------------------------------ border

    /** @return list<array{float, float}> latitude and longitude of each corner, without the last one that closes it */
    public static function corners(Zone $zone): array
    {
        $corners = rescue(fn () => $zone->coordinates ? array_map(fn ($point) => [(float) $point->latitude, (float) $point->longitude], $zone->coordinates->getGeometries()[0]->getGeometries()->all()) : [], [], false);
        if (count($corners) > 1 && $corners[0] === end($corners)) {
            array_pop($corners);
        }

        return $corners;
    }

    /** Reads a drawn border. Null when it is not an area: too few corners, or lines that cross. */
    public static function read($said): ?array
    {
        $points = is_string($said) ? json_decode($said, true) : null;
        if (!is_array($points) || count($points) > self::MOST_CORNERS) {
            return null;
        }
        $corners = [];
        foreach ($points as $point) {
            if (!is_array($point) || !is_numeric($point[0] ?? null) || !is_numeric($point[1] ?? null) || abs($point[0]) > 90 || abs($point[1]) > 180) {
                return null;
            }
            $corner = [round((float) $point[0], 7), round((float) $point[1], 7)];
            if ($corner !== end($corners)) {
                $corners[] = $corner;
            }
        }
        if (count($corners) > 1 && $corners[0] === end($corners)) {
            array_pop($corners);
        }

        return count($corners) < 3 || self::crosses($corners) ? null : $corners;
    }

    public static function polygon(array $corners): Polygon
    {
        return new Polygon([new LineString(array_map(fn ($corner) => new Point($corner[0], $corner[1]), [...$corners, $corners[0]]))]);
    }

    public static function inside(array $corners, float $latitude, float $longitude): bool
    {
        $in = false;
        for ($i = 0, $j = count($corners) - 1; $i < count($corners); $j = $i++) {
            [[$y1, $x1], [$y2, $x2]] = [$corners[$i], $corners[$j]];
            if (($y1 > $latitude) !== ($y2 > $latitude) && $longitude < ($x2 - $x1) * ($latitude - $y1) / ($y2 - $y1) + $x1) {
                $in = !$in;
            }
        }

        return $in;
    }

    /** Stores that belong to the zone but are not in its border. */
    public static function outside(Zone $zone): int
    {
        $corners = self::corners($zone);

        return !$corners ? 0 : DB::table('stores')->where('zone_id', $zone->id)->where('status', 1)->get(['latitude', 'longitude'])
            ->reject(fn ($store) => !is_numeric($store->latitude) || !is_numeric($store->longitude) || self::inside($corners, (float) $store->latitude, (float) $store->longitude))->count();
    }

    private static function crosses(array $corners): bool
    {
        $many = count($corners);
        $side = fn ($a, $b, $c) => ($b[1] - $a[1]) * ($c[0] - $a[0]) <=> ($b[0] - $a[0]) * ($c[1] - $a[1]);
        for ($i = 0; $i < $many; $i++) {
            [$a, $b] = [$corners[$i], $corners[($i + 1) % $many]];
            for ($j = $i + 1; $j < $many; $j++) {
                if ($j === $i + 1 || ($i === 0 && $j === $many - 1)) {
                    continue; // lines next to each other share a corner
                }
                [$c, $d] = [$corners[$j], $corners[($j + 1) % $many]];
                if ($side($a, $b, $c) !== $side($a, $b, $d) && $side($c, $d, $a) !== $side($c, $d, $b)) {
                    return true;
                }
            }
        }

        return $many === 3 && $side(...$corners) === 0; // on one line
    }
}
