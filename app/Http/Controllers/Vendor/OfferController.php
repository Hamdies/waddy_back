<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\StoreOffer;
use App\Services\StoreIdeas;
use App\Services\StoreOfferService;
use App\Services\StoreOrderBoard;
use App\Support\AppClock;
use App\Support\OfferWords;
use App\Support\StoreOwned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Offers the store runs and pays for (RD-5). The rules are the store app's. */
class OfferController extends Controller
{
    private const PAST_SHOWN = 10;

    public function index()
    {
        $store = Helpers::get_store_data();
        [$past, $current] = StoreOffer::where('store_id', $store->id)->latest('id')->limit(30)->get()
            ->map(fn (StoreOffer $offer) => ['offer' => $offer, 'state' => OfferWords::offerState($offer)])
            ->partition(fn ($row) => $row['state'] === 'over');
        $results = fn ($row) => $row + ['results' => StoreOfferService::results($row['offer'])];

        return view('vendor-views.grow.offers', [
            'current' => $current->map($results)->values(),
            'past' => $past->take(self::PAST_SHOWN)->map($results)->values(),
            'ideas' => $this->ideas(new StoreIdeas($store), $current),
            'waddyDiscount' => (bool) StoreOfferService::adminDiscount($store),
            'commission' => (float) ($store->comission ?? Helpers::get_business_settings('admin_commission') ?? 0),
            'today' => AppClock::now()->startOfDay(),
        ]);
    }

    /**
     * Each with why, and what its button fills in or opens.
     *
     * @return list<array{icon: string, title: string, about: string, button: string, fill?: array, url?: string}>
     */
    private function ideas(StoreIdeas $ideas, $current): array
    {
        $can = fn (string $module) => (bool) Helpers::employee_module_permission_check($module);
        $discount = $current->contains(fn ($row) => $row['offer']->kind() === 'discount');
        $lines = [];

        // An idea for what already runs would only replace it.
        if (!$discount && $quiet = $ideas->quietHours()) {
            $lines[] = ['icon' => 'clock', 'title' => __('panel.idea_hours', ['from' => StoreIdeas::hour($quiet['from']), 'to' => StoreIdeas::hour($quiet['to'])]),
                'about' => __('panel.idea_hours_about', ['count' => $quiet['orders']]), 'button' => __('panel.idea_hours_do'),
                'fill' => ['type' => 'percent', 'value' => 15, 'days' => 14, 'start_time' => sprintf('%02d:00', $quiet['from']), 'end_time' => sprintf('%02d:00', $quiet['to'])]];
        }
        if (!$discount && $day = $ideas->quietDay()) {
            $lines[] = ['icon' => 'calendar', 'title' => __('panel.idea_day', ['day' => StoreIdeas::dayName($day['day'])]),
                'about' => __('panel.idea_day_about', ['count' => $day['orders'], 'usual' => $day['others']]), 'button' => __('panel.idea_day_do', ['date' => OfferWords::day($day['date'])]),
                'fill' => ['type' => 'percent', 'value' => 15, 'start_date' => $day['date'], 'end_date' => $day['date']]];
        }
        if (!$discount && $basket = $ideas->biggerBasket()) {
            $lines[] = ['icon' => 'bag', 'title' => __('panel.idea_basket', ['amount' => StoreOrderBoard::money(round($basket['average']))]),
                'about' => __('panel.idea_basket_about', ['off' => StoreOrderBoard::money($basket['off']), 'min' => StoreOrderBoard::money($basket['min'])]), 'button' => __('panel.idea_basket_do'),
                'fill' => ['type' => 'amount', 'value' => $basket['off'], 'min_order' => $basket['min'], 'days' => 14]];
        }
        if ($can('coupon') && $away = $ideas->away()) {
            $lines[] = ['icon' => 'grow', 'title' => __($away === 1 ? 'panel.idea_away_one' : 'panel.idea_away', ['count' => number_format($away)]), 'about' => __('panel.idea_away_about', ['days' => StoreIdeas::AWAY]),
                'button' => __('panel.idea_away_do'), 'url' => route('vendor.coupon.add-new', ['add' => 'back'])];
        }
        if ($can('item') && $unsold = $ideas->unsold()) {
            $lines[] = ['icon' => 'products', 'title' => __($unsold === 1 ? 'panel.idea_unsold_one' : 'panel.idea_unsold', ['count' => number_format($unsold)]), 'about' => __('panel.idea_unsold_about'),
                'button' => __('panel.idea_unsold_do'), 'url' => route('vendor.item.list', ['filter' => 'unsold'])];
        }

        return $lines;
    }

    public function store(Request $request): JsonResponse
    {
        [$data, $wrong] = $this->read($request);
        if ($wrong) {
            return response()->json(['message' => $wrong], 422);
        }
        $offer = StoreOfferService::create(Helpers::get_store_data(), $data);
        if (is_string($offer)) {
            return response()->json(['message' => translate($offer)], 422);
        }

        return response()->json(['message' => __(['live' => 'panel.offer_live', 'soon' => 'panel.offer_soon'][OfferWords::offerState($offer)] ?? 'panel.offer_waiting'), 'to' => route('vendor.offer.index')]);
    }

    /** What customers will see, what it may cost and what it replaces, while the form is filled in. */
    public function preview(Request $request): JsonResponse
    {
        [$data, $wrong] = $this->read($request);
        if ($wrong) {
            return response()->json(['wrong' => $wrong]);
        }
        $store = Helpers::get_store_data();
        $guess = StoreOfferService::guess($store, $data);
        $types = $data['type'] === 'free_delivery' ? ['free_delivery'] : ['percent', 'amount'];
        $old = StoreOffer::where('store_id', $store->id)->whereIn('type', $types)->whereIn('status', ['active', 'paused'])->latest('id')->get()
            ->first(fn (StoreOffer $offer) => OfferWords::offerState($offer) !== 'over');

        return response()->json([
            'title' => OfferWords::title($data['type'], (float) ($data['value'] ?? 0)),
            'about' => OfferWords::conditions($data['type'], (float) ($data['min_order'] ?? 0), (float) ($data['max_discount'] ?? 0)),
            'when' => OfferWords::when($data['start_date'], $data['end_date'], $data['start_time'] ?? null, $data['end_time'] ?? null),
            'cost' => $guess === null ? null : ($guess['orders'] ? __('panel.offer_guess', ['orders' => $guess['orders'], 'cost' => StoreOrderBoard::money(round($guess['cost']))]) : __('panel.offer_guess_none')),
            'replaces' => $old ? __('panel.offer_replaces', ['name' => OfferWords::title($old->type, $old->value)]) : null,
        ]);
    }

    /** @return array{0: array, 1: ?string} the offer, or what is wrong with it */
    private function read(Request $request): array
    {
        $input = array_filter($request->only(['type', 'value', 'min_order', 'max_discount', 'start_date', 'end_date', 'start_time', 'end_time', 'budget']), fn ($value) => $value !== null && $value !== '');
        if (!$request->boolean('hours')) {
            unset($input['start_time'], $input['end_time']);
        } elseif (empty($input['start_time']) || empty($input['end_time']) || $input['start_time'] === $input['end_time']) {
            return [[], __('panel.offer_wrong_hours')];
        }
        if (($input['type'] ?? null) !== 'free_delivery' && !is_numeric($input['value'] ?? null)) {
            return [[], __('panel.offer_wrong_value')];
        }
        $validator = StoreOfferService::validator($input);
        if ($validator->fails()) {
            return [[], $validator->errors()->first()];
        }
        $data = StoreOfferService::clean($validator->validated());
        if ($data['end_date'] < AppClock::now()->toDateString()) {
            return [[], __('panel.offer_wrong_dates')];
        }
        if ($data['type'] !== 'percent') {
            unset($data['max_discount']);
        }

        return [$data, null];
    }

    public function status(Request $request, $id): JsonResponse
    {
        $status = $request->validate(['status' => 'required|in:active,paused,ended'])['status'];
        $offer = StoreOwned::inPanel(StoreOffer::class, $id);
        if (OfferWords::offerState($offer) === 'over') {
            return response()->json(['message' => __('panel.offer_is_over')], 422);
        }
        StoreOfferService::setStatus($offer, $status);

        return response()->json(['message' => __("panel.offer_now_$status")]);
    }
}
