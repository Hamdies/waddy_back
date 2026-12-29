<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Store;
use App\Models\Zone;
use App\Services\AdminPanel\OfferDesk;
use App\Services\AdminPanel\Scope;
use App\Services\AdminPanel\StoreDesk;
use App\Services\SheetDownload;
use App\Support\OfferWords;
use App\Support\StoreWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Discount codes of Waddy, with the stores' own and the rewards beside them (AD-7). */
class CouponDeskController extends Controller
{
    public function index(Request $request)
    {
        $with = self::asked($request);
        $coupons = OfferDesk::coupons($with)->paginate(OfferDesk::PER_PAGE)->withQueryString();
        $rows = $coupons->getCollection();

        return view('admin-views.grow.coupons', [
            'with' => $with, 'coupons' => $coupons, 'counts' => OfferDesk::counts(), 'names' => OfferDesk::names($rows), 'sales' => OfferDesk::sales($rows->pluck('code')), 'rewards' => OfferDesk::rewards($rows->pluck('id')),
            'zones' => Zone::where('status', 1)->orderBy('name')->get(['id', 'name', 'display_name']), 'kinds' => StoreDesk::kinds(), 'mine' => Scope::adminZone(), 'add' => $request->boolean('add'),
        ]);
    }

    public function file(Request $request)
    {
        $with = self::asked($request);
        $heads = [__('panel.coupon_code'), __('panel.banner_name'), __('panel.coupon_gives'), __('admin.offer_when'), __('admin.offer_for'), __('panel.offer_starts'), __('panel.offer_ends'), __('panel.coupon_used'), __('panel.coupon_total'), __('panel.offer_orders'), __('panel.offer_sales'), __('admin.offer_cost'), __('admin.col_state')];

        return SheetDownload::make(MoneyController::file('coupons', $request), $heads, (function () use ($with) {
            foreach (OfferDesk::coupons($with)->reorder()->lazyByIdDesc(200)->chunk(200) as $rows) {
                [$rows, $names] = [$rows->collect(), OfferDesk::names($rows->collect())];
                $sales = OfferDesk::sales($rows->pluck('code'));
                foreach ($rows as $coupon) {
                    $kind = OfferWords::couponKind($coupon);
                    $sold = $sales[mb_strtoupper((string) $coupon->code)] ?? null;
                    yield [$coupon->code, self::called($coupon), OfferWords::title($kind, (float) $coupon->discount), OfferWords::conditions($kind, (float) $coupon->min_purchase, (float) $coupon->max_discount),
                        str_replace(["\u{2068}", "\u{2069}"], '', OfferDesk::audience($coupon, $names, $coupon->created_by === 'vendor' ? (string) $coupon->store?->name : null)), substr((string) $coupon->start_date, 0, 10), substr((string) $coupon->expire_date, 0, 10),
                        (int) $coupon->total_uses, $coupon->total_limit ?: '', (int) ($sold->orders ?? 0), (float) ($sold->sales ?? 0), self::cost($coupon, $sold), __('panel.offer_state_' . OfferWords::couponState($coupon))];
                }
            }
        })());
    }

    /** @return array{show: string, kind: ?string, typed: string} */
    private static function asked(Request $request): array
    {
        $said = fn (string $name) => is_string($request->query($name)) ? trim($request->query($name)) : '';

        return ['show' => in_array($said('show'), OfferDesk::SHOWS, true) ? $said('show') : 'now', 'kind' => in_array($said('kind'), ['food', 'grocery', 'pets'], true) ? $said('kind') : null, 'typed' => mb_substr($said('q'), 0, 80)];
    }

    /** Its name as this person reads it. */
    public static function called(Coupon $coupon): string
    {
        $names = $coupon->translations->where('key', 'title')->pluck('value', 'locale');

        return (string) ($names[app()->getLocale()] ?? $names->first() ?? $coupon->getRawOriginal('title'));
    }

    /** What delivered orders cost Waddy or the store: the discount, or the delivery that was free. */
    public static function cost(Coupon $coupon, ?object $sold): float
    {
        return $sold ? (float) ($coupon->coupon_type === 'free_delivery' ? $sold->delivery : $sold->cut) : 0;
    }

    // ------------------------------------------------------------ adding, changing

    public function save(Request $request, $coupon = null): JsonResponse
    {
        $coupon = $coupon ? Coupon::withoutGlobalScope('translate')->findOrFail($coupon) : new Coupon;
        if ($coupon->exists && !OfferDesk::mayChange($coupon)) {
            return self::wrong(__('admin.offer_not_yours'));
        }
        $zone = Scope::adminZone();
        $request->merge(['code' => mb_strtoupper(trim((string) (is_string($request->input('code')) ? $request->input('code') : ''))), ...($request->input('kind') === 'free_delivery' ? ['where' => 'all'] : [])]);
        $kept = $coupon->exists && mb_strtoupper((string) $coupon->code) === $request->input('code');
        $validator = Validator::make($request->all(), [
            'code' => ['required', 'string', 'max:100', ...($kept ? [] : ['min:4', 'regex:/^[A-Z0-9_-]+$/', 'unique:coupons,code' . ($coupon->exists ? ",$coupon->id" : '')])],
            'kind' => 'required|in:percent,amount,free_delivery',
            'discount' => ['exclude_if:kind,free_delivery', 'required', 'numeric', 'min:1', 'max:' . ($request->input('kind') === 'percent' ? 100 : 100000)],
            'max_discount' => 'nullable|numeric|min:0|max:100000', 'min_purchase' => 'nullable|numeric|min:0|max:1000000',
            'where' => 'required|in:' . ($zone ? 'zones,stores' : 'all,first,zones,stores'),
            'module' => 'nullable|integer|in:' . StoreDesk::kinds()->pluck('id')->implode(','),
            'zones' => 'exclude_unless:where,zones|required|array', 'zones.*' => 'integer|' . ($zone ? "in:$zone" : 'exists:zones,id'),
            'stores' => 'exclude_unless:where,stores|required|array|max:' . OfferDesk::MOST_STORES, 'stores.*' => 'integer',
            'customers' => 'nullable|array|max:' . OfferDesk::MOST_CUSTOMERS, 'customers.*' => 'integer|exists:users,id',
            'start_date' => 'required|date_format:Y-m-d', 'expire_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'limit' => 'nullable|integer|min:1|max:100000', 'total_limit' => 'nullable|integer|min:1|max:10000000',
            'title_en' => 'nullable|string|max:191', 'title_ar' => 'nullable|string|max:191',
        ], [
            'code.unique' => __('panel.coupon_wrong_taken'), 'code.*' => __('panel.coupon_wrong_code'), 'discount.*' => __('admin.offer_wrong_value'), 'where.*' => $zone ? __('admin.offer_zone_only') : __('admin.offer_wrong_where'),
            'zones.*' => __('admin.offer_wrong_zones'), 'zones.*.*' => __('admin.offer_wrong_zones'), 'stores.max' => __('admin.offer_wrong_many', ['max' => OfferDesk::MOST_STORES]), 'stores.*' => __('admin.offer_wrong_stores'), 'customers.max' => __('admin.offer_wrong_many', ['max' => OfferDesk::MOST_CUSTOMERS]), 'customers.*' => __('admin.offer_wrong_customers'),
            'start_date.*' => __('panel.offer_wrong_dates'), 'expire_date.*' => __('panel.offer_wrong_dates'),
        ]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        $value = (float) ($said['discount'] ?? 0);
        // Otherwise an order smaller than the discount would leave Waddy paying for the food.
        if ($said['kind'] === 'amount' && (float) ($said['min_purchase'] ?? 0) < $value) {
            return self::wrong(translate('messages.offer_min_order_covers_amount'), 'min_purchase');
        }
        $stores = $said['where'] === 'stores' ? Store::whereIn('id', $said['stores'])->pluck('module_id', 'id') : collect();
        if ($said['where'] === 'stores' && $stores->count() !== count(array_unique($said['stores']))) {
            return self::wrong(__('admin.offer_wrong_stores'), 'stores');
        }
        $texts = fn (iterable $ids) => json_encode(collect($ids)->map(strval(...))->unique()->values()->all());
        $coupon->exists || $coupon->forceFill(['status' => 1, 'created_by' => 'admin', 'total_uses' => 0]);
        $coupon->forceFill([
            'code' => $said['code'], 'coupon_type' => $said['kind'] === 'free_delivery' ? 'free_delivery' : OfferDesk::WHERE[$said['where']],
            'discount_type' => $said['kind'] === 'free_delivery' ? '' : $said['kind'], 'discount' => $value, 'max_discount' => $said['kind'] === 'percent' ? (float) ($said['max_discount'] ?? 0) : 0, 'min_purchase' => (float) ($said['min_purchase'] ?? 0),
            'data' => match ($said['where']) { 'zones' => $texts($said['zones']), 'stores' => $texts($stores->keys()), default => json_encode('') },
            // Stores of different kinds: the code then works in any kind, but only in these stores.
            'module_id' => $said['where'] === 'stores' ? ($stores->unique()->count() === 1 ? $stores->first() : null) : ($said['module'] ?? null),
            'store_id' => $stores->keys()->first(), 'customer_id' => empty($said['customers']) ? json_encode(['all']) : $texts($said['customers']),
            'start_date' => $said['start_date'], 'expire_date' => $said['expire_date'], 'limit' => $said['where'] === 'first' ? 1 : ($said['limit'] ?? null), 'total_limit' => $said['total_limit'] ?? null,
        ]);
        // Without a name the customer reads what the code gives, each in their language.
        $names = [];
        foreach (['en', 'ar'] as $language) {
            $names[$language] = trim((string) ($said["title_$language"] ?? '')) ?: str_replace(["\u{2068}", "\u{2069}"], '', OfferWords::title($said['kind'], $value, $language));
        }
        $new = !$coupon->exists;
        DB::transaction(function () use ($coupon, $names) {
            $coupon->title = $names['en'];
            $coupon->save();
            StoreWords::write($coupon, 'title', $names);
        });

        return response()->json(['message' => __($new ? 'panel.coupon_made' : 'panel.coupon_saved', ['code' => $coupon->code]), ...($new ? ['to' => route('admin.grow.coupons')] : [])]);
    }

    /** A code nobody has. */
    public function code(): JsonResponse
    {
        do {
            // No letters or digits that look alike when read aloud or typed from a photo.
            $code = 'WADDY' . collect(range(1, 4))->map(fn () => '23456789ACEFHKMNPRTWXY'[random_int(0, 21)])->implode('');
        } while (DB::table('coupons')->where('code', $code)->exists());

        return response()->json(['code' => $code]);
    }

    public function turn(Request $request, $coupon): JsonResponse
    {
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        $coupon = Coupon::withoutGlobalScope('translate')->findOrFail($coupon);
        if (!OfferDesk::mayTurn($coupon)) {
            return self::wrong(__('admin.offer_not_yours'));
        }
        $coupon->update(['status' => $on]);

        return response()->json(['message' => __($on ? 'panel.coupon_on' : 'panel.coupon_off', ['code' => $coupon->code])]);
    }

    public function drop($coupon): JsonResponse
    {
        $coupon = Coupon::withoutGlobalScope('translate')->findOrFail($coupon);
        if (!OfferDesk::mayChange($coupon)) {
            return self::wrong(__('admin.offer_not_yours'));
        }
        DB::transaction(function () use ($coupon) {
            $coupon->translations()->delete();
            $coupon->delete();
        });

        return response()->json(['message' => __('panel.coupon_deleted', ['code' => $coupon->code])]);
    }

    private static function wrong(string $message, ?string $field = null): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field ? explode('.', $field)[0] : null], 422);
    }
}
