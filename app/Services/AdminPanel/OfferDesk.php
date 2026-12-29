<?php

namespace App\Services\AdminPanel;

use App\Models\CashBack;
use App\Models\Coupon;
use App\Models\Store;
use App\Models\Zone;
use App\Scopes\ZoneScope;
use App\Services\Search\SearchQuery;
use App\Support\OfferWords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Coupons and cashback as Waddy works with them (AD-7). A coupon is Waddy's own, a store's, or a reward: one that
 * XP or a scratch card made for a single customer. People of one zone change only what stays inside that zone.
 */
class OfferDesk
{
    public const PER_PAGE = 30;
    public const SHOWS = ['now', 'ended', 'rewards', 'stores'];

    /** Where a coupon works => how the coupon says it. */
    public const WHERE = ['all' => 'default', 'first' => 'first_order', 'zones' => 'zone_wise', 'stores' => 'store_wise'];

    /** What fits in one column, with room to spare. */
    public const MOST_CUSTOMERS = 300;
    public const MOST_STORES = 200;

    // ------------------------------------------------------------------ the list

    /** @param  array{show: string, kind: ?string, typed: string}  $with */
    public static function coupons(array $with): Builder
    {
        return self::shown($with['typed'] === '' ? $with['show'] : null)->with(['translations', 'store'])
            ->when(Scope::ids($with['kind'] ?? ''), fn ($q, $ids) => $q->where(fn ($any) => $any->whereIn('module_id', $ids)->orWhereNull('module_id')))
            ->when($with['typed'] !== '', function ($q) use ($with) {
                $like = SearchQuery::contains($with['typed']);
                $q->where(fn ($any) => $any->where('code', 'like', $like)->orWhere('title', 'like', $like)
                    ->orWhereIn('id', DB::table('translations')->select('translationable_id')->where('translationable_type', Coupon::class)->where('key', 'title')->where('value', 'like', $like)));
            })->latest('id');
    }

    /** @return array<string, int> */
    public static function counts(): array
    {
        return array_combine(self::SHOWS, array_map(fn ($show) => self::shown($show)->count(), self::SHOWS));
    }

    /** One of the lists; null is all of them together. */
    private static function shown(?string $show): Builder
    {
        $query = Coupon::withoutGlobalScope('translate')->where(fn ($q) => $q->whereNull('created_by')->orWhere('created_by', '!=', 'vendor')->orWhereIn('store_id', self::storesHere()));
        // Never NULL: a coupon without a last day or a limit has to be in one of the lists.
        $over = fn ($q) => $q->whereRaw("(COALESCE(DATE(expire_date), '1000-01-01') < ? OR (COALESCE(total_limit, 0) > 0 AND COALESCE(total_uses, 0) >= total_limit))", [now()->toDateString()]);
        $waddy = fn ($q) => $q->where(fn ($own) => $own->whereNull('created_by')->orWhere('created_by', '!=', 'vendor'));
        $reward = fn ($q) => $q->whereExists(fn ($e) => $e->from('user_level_prizes')->whereColumn('user_level_prizes.coupon_id', 'coupons.id'))
            ->orWhereExists(fn ($e) => $e->from('scratch_codes')->whereColumn('scratch_codes.coupon_id', 'coupons.id'));

        return match ($show) {
            'now' => $query->where($waddy)->whereNot($reward)->whereNot($over),
            'ended' => $query->where($waddy)->whereNot($reward)->where($over),
            'rewards' => $query->where($reward),
            'stores' => $query->where('created_by', 'vendor'),
            default => $query,
        };
    }

    private static function storesHere(): Rows
    {
        return DB::table('stores')->select('id')->when(Scope::adminZone(), fn ($q, $zone) => $q->where('zone_id', $zone));
    }

    /** @return Collection<string, object> what the delivered orders with each code came to, by code in capitals */
    public static function sales(Collection $codes): Collection
    {
        return $codes->filter()->isEmpty() ? collect() : DB::table('orders')->whereIn('coupon_code', $codes->filter())->where('order_status', 'delivered')
            ->when(Scope::adminZone(), fn ($q, $zone) => $q->where('zone_id', $zone))->groupBy('coupon_code')
            ->selectRaw('coupon_code, COUNT(*) AS orders, SUM(order_amount) AS sales, SUM(coupon_discount_amount) AS cut, SUM(COALESCE(original_delivery_charge, 0)) AS delivery')->get()
            ->keyBy(fn ($row) => mb_strtoupper($row->coupon_code));
    }

    /** @return list<int> the coupons of these that are rewards */
    public static function rewards(Collection $ids): array
    {
        return DB::table('user_level_prizes')->whereIn('coupon_id', $ids)->pluck('coupon_id')->merge(DB::table('scratch_codes')->whereIn('coupon_id', $ids)->pluck('coupon_id'))->map(intval(...))->unique()->values()->all();
    }

    // ------------------------------------------------------------ whom it is for

    public static function where(Coupon $coupon): string
    {
        return array_search($coupon->coupon_type, self::WHERE, true) ?: 'all';
    }

    /** @return list<int> the zones or stores a coupon is for */
    public static function places(Coupon $coupon): array
    {
        return in_array($coupon->coupon_type, ['zone_wise', 'store_wise'], true) ? self::numbers($coupon->data) : [];
    }

    /** @return list<int> the only customers it is for, or none when it is for everybody */
    public static function customers(Coupon|CashBack $offer): array
    {
        return self::numbers($offer->customer_id);
    }

    private static function numbers(?string $kept): array
    {
        return array_values(array_map(intval(...), array_filter((array) json_decode((string) $kept, true), is_numeric(...))));
    }

    /** @return array{zones: Collection, stores: Collection, customers: Collection} the names of everything these offers are for */
    public static function names(Collection $offers): array
    {
        $coupons = $offers->filter(fn ($offer) => $offer instanceof Coupon);
        $of = fn (string $type) => $coupons->where('coupon_type', $type)->flatMap(self::places(...))->unique()->values();

        return [
            'zones' => self::zoneNames($of('zone_wise')),
            'stores' => Store::withoutGlobalScopes([ZoneScope::class])->whereIn('id', $of('store_wise'))->get()->pluck('name', 'id'),
            'customers' => DB::table('users')->whereIn('id', $offers->flatMap(self::customers(...))->unique()->values())->get(['id', 'f_name', 'l_name', 'phone'])
                ->mapWithKeys(fn ($user) => [$user->id => trim("$user->f_name $user->l_name") ?: (string) $user->phone]),
        ];
    }

    private static function zoneNames(Collection $ids): Collection
    {
        return Zone::withoutGlobalScope(ZoneScope::class)->whereIn('id', $ids)->get(['id', 'name', 'display_name'])->mapWithKeys(fn ($zone) => [$zone->id => $zone->display_name ?: $zone->name]);
    }

    /** "Food · in Maadi, Zamalek · 3 customers" */
    public static function audience(Coupon $coupon, array $names, ?string $store = null): string
    {
        $where = self::where($coupon);
        $list = fn (string $of) => self::few(collect(self::places($coupon))->map(fn ($id) => $names[$of][$id] ?? null)->filter());
        $customers = self::customers($coupon);

        return implode(' · ', array_filter([
            $store ?? match ($where) {
                'zones' => __('admin.offer_in', ['names' => $list('zones')]), 'stores' => __('admin.offer_at', ['names' => $list('stores')]), 'first' => __('admin.offer_first'), default => null,
            },
            $store !== null || $where === 'stores' ? null : ($coupon->module_id ? StoreDesk::kind($coupon->module_id) : ($where === 'zones' ? null : __('admin.offer_every_store'))),
            self::whom($customers, $names['customers']),
        ]));
    }

    /** One name, or how many. */
    public static function whom(array $customers, Collection $names): ?string
    {
        return match (count($customers)) {
            0 => null, 1 => __('admin.offer_only', ['name' => "\u{2068}" . ($names[$customers[0]] ?? '#' . $customers[0]) . "\u{2069}"]), default => trans_choice('admin.offer_customers', count($customers), ['count' => count($customers)]),
        };
    }

    private static function few(Collection $names): string
    {
        $text = $names->take(2)->map(fn ($name) => "\u{2068}$name\u{2069}")->implode(__('admin.role_and'));

        return $names->count() > 2 ? __('admin.offer_more', ['names' => $text, 'count' => $names->count() - 2]) : $text;
    }

    // ---------------------------------------------------------------- who may change

    /** Waddy's own coupon. Of a zone: only when nothing outside the zone can use it. */
    public static function mayChange(Coupon $coupon, ?bool $reward = null): bool
    {
        if ($coupon->created_by === 'vendor' || ($reward ?? self::rewards(collect([$coupon->id])) !== [])) {
            return false;
        }
        if (!$zone = Scope::adminZone()) {
            return true;
        }
        $places = self::places($coupon);

        return $places && match ($coupon->coupon_type) {
            'zone_wise' => $places === [$zone],
            'store_wise' => DB::table('stores')->whereIn('id', $places)->where('zone_id', $zone)->count() === count($places),
            default => false,
        };
    }

    /** Pausing also counts for a store's own code and for a reward. */
    public static function mayTurn(Coupon $coupon, ?bool $reward = null): bool
    {
        $zone = Scope::adminZone();

        return match (true) {
            $coupon->created_by === 'vendor' => !$zone || DB::table('stores')->where('id', $coupon->store_id)->where('zone_id', $zone)->exists(),
            $reward ?? self::rewards(collect([$coupon->id])) !== [] => !$zone,
            default => self::mayChange($coupon, false),
        };
    }

    // ------------------------------------------------------------------ cashback

    /** live, soon, paused or over */
    public static function cashbackState(CashBack $cashback): string
    {
        $today = now()->toDateString();

        return match (true) {
            $cashback->end_date && substr($cashback->end_date, 0, 10) < $today => 'over',
            !$cashback->status => 'paused',
            $cashback->start_date && substr($cashback->start_date, 0, 10) > $today => 'soon',
            default => 'live',
        };
    }

    /** @return Collection<int, float> what each brought customers in delivered orders */
    public static function given(Collection $ids): Collection
    {
        return DB::table('cash_back_histories as h')->join('orders as o', 'o.id', '=', 'h.order_id')->whereIn('h.cash_back_id', $ids)->where('o.order_status', 'delivered')
            ->groupBy('h.cash_back_id')->selectRaw('h.cash_back_id AS id, SUM(h.calculated_amount) AS given')->pluck('given', 'id')->map(floatval(...));
    }

    public static function plain(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    public static function days(?string $first, ?string $last): string
    {
        return __('admin.bonus_dates', ['first' => $first ? OfferWords::day($first) : '–', 'last' => $last ? OfferWords::day($last) : '–']);
    }
}
