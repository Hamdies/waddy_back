<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Translation;
use App\Support\OfferWords;
use App\Support\StoreOwned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Codes that give the store's customers a discount (RD-5). */
class CouponController extends Controller
{
    private const LANGUAGES = ['en', 'ar'];

    public function add_new(Request $request)
    {
        $ended = $request->query('show') === 'ended';
        $today = now()->toDateString();
        $own = Coupon::withoutGlobalScope('translate')->where('created_by', 'vendor')->where('store_id', Helpers::get_store_id());
        // Never NULL: a coupon without a last day or a limit has to be in one of the two lists.
        $over = fn ($query) => $query->whereRaw("(COALESCE(DATE(expire_date), '1000-01-01') < ? OR (COALESCE(total_limit, 0) > 0 AND COALESCE(total_uses, 0) >= total_limit))", [$today]);
        $search = trim((string) (is_string($request->query('search')) ? $request->query('search') : ''));
        $coupons = (clone $own)->with('translations')
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q->where('code', 'like', '%' . addcslashes($search, '%_\\') . '%')->orWhere('title', 'like', '%' . addcslashes($search, '%_\\') . '%')),
                fn ($query) => $ended ? $query->where($over) : $query->whereNot($over))
            ->latest('id')->paginate(20)->withQueryString();

        return view('vendor-views.grow.coupons', [
            'coupons' => $coupons,
            'sales' => $this->sales($coupons->pluck('code')->filter()->all()),
            'ended' => $ended,
            'search' => $search,
            'count' => ['now' => (clone $own)->whereNot($over)->count(), 'ended' => (clone $own)->where($over)->count()],
        ]);
    }

    /** What the delivered orders with each code came to. */
    private function sales(array $codes): array
    {
        return $codes ? Order::withoutGlobalScopes()->toBase()->where('store_id', Helpers::get_store_id())->whereIn('coupon_code', $codes)->where('order_status', 'delivered')
            ->groupBy('coupon_code')->selectRaw('coupon_code, COUNT(*) AS orders, SUM(order_amount) AS sales, SUM(coupon_discount_amount) AS cost')->get()
            ->keyBy(fn ($row) => mb_strtoupper($row->coupon_code))->all() : [];
    }

    public function store(Request $request): JsonResponse
    {
        $store = Helpers::get_store_data();
        $coupon = new Coupon;
        $coupon->forceFill(['status' => 1, 'created_by' => 'vendor', 'data' => json_encode(''), 'customer_id' => json_encode(['all']), 'store_id' => $store->id, 'module_id' => $store->module_id, 'total_uses' => 0]);

        return $this->save($request, $coupon);
    }

    public function update(Request $request, $id): JsonResponse
    {
        return $this->save($request, StoreOwned::inPanel(Coupon::withoutGlobalScope('translate')->where('created_by', 'vendor'), $id));
    }

    private function save(Request $request, Coupon $coupon): JsonResponse
    {
        $request->merge(['code' => mb_strtoupper(trim((string) (is_string($request->input('code')) ? $request->input('code') : '')))]);
        $kept = $coupon->exists && mb_strtoupper((string) $coupon->code) === $request->input('code');
        $validator = Validator::make($request->all(), [
            'code' => ['required', 'string', 'max:100', ...($kept ? [] : ['min:4', 'regex:/^[A-Z0-9_-]+$/', 'unique:coupons,code' . ($coupon->exists ? ",$coupon->id" : '')])],
            'kind' => 'required|in:percent,amount,free_delivery',
            'discount' => 'exclude_if:kind,free_delivery|required|numeric|min:1',
            'max_discount' => 'nullable|numeric|min:0',
            'min_purchase' => 'nullable|numeric|min:0',
            'start_date' => 'required|date_format:Y-m-d',
            'expire_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'limit' => 'nullable|integer|min:1|max:100000',
            'total_limit' => 'nullable|integer|min:1|max:10000000',
            'title_en' => 'nullable|string|max:191',
            'title_ar' => 'nullable|string|max:191',
        ], [
            'code.required' => __('panel.coupon_wrong_code'), 'code.min' => __('panel.coupon_wrong_code'), 'code.regex' => __('panel.coupon_wrong_code'), 'code.unique' => __('panel.coupon_wrong_taken'),
            'discount.*' => __('panel.offer_wrong_value'), 'expire_date.*' => __('panel.offer_wrong_dates'),
        ]);
        $validator->after(function ($validator) use ($request) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($request->input('kind') === 'percent' && $request->input('discount') > 90) {
                $validator->errors()->add('discount', translate('messages.offer_percent_max'));
            }
            if ($request->input('kind') === 'amount' && (float) $request->input('min_purchase') < (float) $request->input('discount')) {
                $validator->errors()->add('min_purchase', translate('messages.offer_min_order_covers_amount'));
            }
        });
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }
        $data = $validator->validated();
        $value = (float) ($data['discount'] ?? 0);

        // Without a name the customer reads what the code gives, each in their language.
        $names = [];
        foreach (self::LANGUAGES as $language) {
            $names[$language] = trim((string) ($data["title_$language"] ?? '')) ?: str_replace(["\u{2068}", "\u{2069}"], '', OfferWords::title($data['kind'], $value, $language));
        }
        $coupon->forceFill([
            'title' => $names['en'], 'code' => $data['code'], 'coupon_type' => $data['kind'] === 'free_delivery' ? 'free_delivery' : 'default',
            'discount_type' => $data['kind'] === 'free_delivery' ? '' : $data['kind'], 'discount' => $value,
            'max_discount' => $data['kind'] === 'percent' ? (float) ($data['max_discount'] ?? 0) : 0, 'min_purchase' => (float) ($data['min_purchase'] ?? 0),
            'start_date' => $data['start_date'], 'expire_date' => $data['expire_date'], 'limit' => $data['limit'] ?? null, 'total_limit' => $data['total_limit'] ?? null,
        ]);
        DB::transaction(function () use ($coupon, $names) {
            $coupon->save();
            foreach ($names as $language => $name) {
                Translation::updateOrInsert(['translationable_type' => Coupon::class, 'translationable_id' => $coupon->id, 'locale' => $language, 'key' => 'title'], ['value' => $name]);
            }
        });

        return response()->json(['message' => __($coupon->wasRecentlyCreated ? 'panel.coupon_made' : 'panel.coupon_saved', ['code' => $coupon->code]), 'to' => route('vendor.coupon.add-new')]);
    }

    /** A code nobody has. */
    public function code(): JsonResponse
    {
        do {
            // No letters or digits that look alike when read aloud or typed from a photo.
            $code = Str::upper(substr(preg_replace('/[^A-Z]/', '', Str::upper(Str::ascii(Helpers::get_store_data()->name))) ?: 'WADDY', 0, 5)) . collect(range(1, 4))->map(fn () => '23456789ACEFHKMNPRTWXY'[random_int(0, 21)])->implode('');
        } while (Coupon::withoutGlobalScopes()->where('code', $code)->exists());

        return response()->json(['code' => $code]);
    }

    public function status(Request $request, $id): JsonResponse
    {
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        $coupon = StoreOwned::inPanel(Coupon::where('created_by', 'vendor'), $id);
        $coupon->status = $on;
        $coupon->save();

        return response()->json(['message' => __($on ? 'panel.coupon_on' : 'panel.coupon_off', ['code' => $coupon->code])]);
    }

    public function delete($id): JsonResponse
    {
        $coupon = StoreOwned::inPanel(Coupon::where('created_by', 'vendor'), $id);
        $coupon->translations()->delete();
        $coupon->delete();

        return response()->json(['message' => __('panel.coupon_deleted', ['code' => $coupon->code])]);
    }
}
