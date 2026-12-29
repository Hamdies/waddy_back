<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashBack;
use App\Services\AdminPanel\OfferDesk;
use App\Services\AdminPanel\Scope;
use App\Support\StoreWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Money that comes back to the customer's wallet after an order (AD-7). It counts in every zone, so people of one zone only read it. */
class CashbackDeskController extends Controller
{
    public function index(Request $request)
    {
        $offers = CashBack::withoutGlobalScope('translate')->with('translations')->where('is_rental', 0)->orderByRaw('CASE WHEN end_date IS NULL OR end_date >= ? THEN 0 ELSE 1 END', [now()->toDateString()])->orderByDesc('id')->paginate(OfferDesk::PER_PAGE);

        return view('admin-views.grow.cashback', ['offers' => $offers, 'given' => OfferDesk::given($offers->pluck('id')), 'names' => OfferDesk::names($offers->getCollection()), 'may' => !Scope::adminZone(),
            'on' => (bool) DB::table('business_settings')->where('key', 'wallet_status')->value('value'), 'add' => $request->boolean('add')]);
    }

    public function save(Request $request, $offer = null): JsonResponse
    {
        self::everywhere();
        $offer = $offer ? CashBack::findOrFail($offer) : new CashBack(['status' => 1, 'total_used' => 0]);
        $validator = Validator::make($request->all(), [
            'title_en' => 'required_without:title_ar|nullable|string|max:191', 'title_ar' => 'nullable|string|max:191',
            'kind' => 'required|in:percentage,amount', 'value' => ['required', 'numeric', 'min:0.01', 'max:' . ($request->input('kind') === 'percentage' ? 100 : 100000)],
            'most' => 'exclude_unless:kind,percentage|required|numeric|min:0.01|max:100000', 'least' => 'nullable|numeric|min:0|max:1000000', 'each' => 'required|integer|min:1|max:100000',
            'customers' => 'nullable|array|max:' . OfferDesk::MOST_CUSTOMERS, 'customers.*' => 'integer|exists:users,id',
            'start_date' => 'required|date_format:Y-m-d', 'expire_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
        ], [
            'title_en.*' => __('admin.bonus_wrong_name'), 'title_ar.*' => __('admin.bonus_wrong_name'), 'value.*' => __('admin.cash_wrong_value'), 'most.*' => __('admin.bonus_wrong_most'), 'least.*' => __('admin.cash_wrong_least'), 'each.*' => __('admin.cash_wrong_each'),
            'customers.max' => __('admin.offer_wrong_many', ['max' => OfferDesk::MOST_CUSTOMERS]), 'customers.*' => __('admin.offer_wrong_customers'), 'start_date.*' => __('panel.offer_wrong_dates'), 'expire_date.*' => __('panel.offer_wrong_dates'),
        ]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        if ($said['kind'] === 'amount' && (float) $said['value'] > (float) ($said['least'] ?? 0)) {
            return self::wrong(__('admin.cash_wrong_more'), 'least');
        }
        $new = !$offer->exists;
        DB::transaction(function () use ($offer, $said) {
            // The apps look for the customer's number as text.
            $offer->fill(['customer_id' => empty($said['customers']) ? json_encode(['all']) : json_encode(collect($said['customers'])->map(strval(...))->unique()->values()->all()),
                'cashback_type' => $said['kind'], 'cashback_amount' => $said['value'], 'max_discount' => $said['most'] ?? 0, 'min_purchase' => $said['least'] ?? 0, 'same_user_limit' => $said['each'], 'start_date' => $said['start_date'], 'end_date' => $said['expire_date']]);
            $offer->title = ($said['title_en'] ?? '') ?: $said['title_ar'];
            $offer->save();
            StoreWords::write($offer, 'title', ['en' => $said['title_en'] ?? '', 'ar' => $said['title_ar'] ?? '']);
            $offer->save();
        });

        return response()->json(['message' => __('admin.cash_saved'), ...($new ? ['to' => route('admin.grow.cashback')] : [])]);
    }

    public function turn(Request $request, $offer): JsonResponse
    {
        self::everywhere();
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        CashBack::findOrFail($offer)->update(['status' => (int) $on]);

        return response()->json(['message' => __($on ? 'admin.cash_on' : 'admin.cash_off')]);
    }

    public function drop($offer): JsonResponse
    {
        self::everywhere();
        $offer = CashBack::findOrFail($offer);
        // Orders on their way still bring what they promised: that is kept with the order.
        DB::transaction(function () use ($offer) {
            $offer->translations()->delete();
            $offer->delete();
        });

        return response()->json(['message' => __('admin.cash_gone')]);
    }

    private static function everywhere(): void
    {
        abort_if((bool) Scope::adminZone(), 403);
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => explode('.', $field)[0]], 422);
    }
}
