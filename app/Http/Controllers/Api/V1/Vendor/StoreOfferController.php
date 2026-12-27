<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\StoreOffer;
use App\Services\StoreOfferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** OF-1: the store app's Offers screen. */
class StoreOfferController extends Controller
{
    /** Offers, newest first, each with its results; `live` says if it applies right now. */
    public function index(Request $request)
    {
        $store = $request['vendor']->stores[0];
        $offers = StoreOffer::where('store_id', $store->id)->latest('id')->limit(30)->get()
            ->map(fn (StoreOffer $o) => array_merge($o->only(['id', 'type', 'value', 'min_order', 'max_discount', 'start_date', 'end_date', 'budget', 'status', 'ended_reason', 'created_at']), [
                'start_time' => substr($o->start_time, 0, 5),
                'end_time' => substr($o->end_time, 0, 5),
                'live' => StoreOfferService::isLive($o),
                'results' => StoreOfferService::results($o),
            ]));
        return response()->json([
            'offers' => $offers,
            'commission' => (float) ($store->comission ?? Helpers::get_business_settings('admin_commission') ?? 0),
            'waddy_discount' => (bool) StoreOfferService::adminDiscount($store),
        ], 200);
    }

    public function store(Request $request)
    {
        $validator = StoreOfferService::validator($request->all());
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        $offer = StoreOfferService::create($request['vendor']->stores[0], StoreOfferService::clean($validator->validated()));
        if (is_string($offer)) {
            return response()->json(['errors' => [['code' => 'offer', 'message' => translate($offer)]]], 403);
        }
        return response()->json(['id' => $offer->id, 'message' => translate('messages.offer_started')], 200);
    }

    public function status(Request $request, $id)
    {
        $validator = Validator::make($request->all(), ['status' => 'required|in:active,paused,ended']);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        $offer = StoreOffer::where('store_id', $request['vendor']->stores[0]->id)->find($id);
        if (!$offer || $offer->status === 'ended') {
            return response()->json(['errors' => [['code' => 'offer', 'message' => translate('messages.not_found')]]], 404);
        }
        StoreOfferService::setStatus($offer, $request['status']);
        return response()->json(['message' => translate('messages.offer_updated')], 200);
    }
}
