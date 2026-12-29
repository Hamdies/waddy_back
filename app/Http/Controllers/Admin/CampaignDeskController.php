<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\BannerLogic;
use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\ItemCampaign;
use App\Models\Store;
use App\Services\AdminPanel\OfferDesk;
use App\Services\AdminPanel\PromoDesk;
use App\Services\AdminPanel\Scope;
use App\Services\AdminPanel\StoreDesk;
use App\Support\StoreWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** One picture at the top of the app that opens a list of stores, which ask to be in it or are put there (AD-7). */
class CampaignDeskController extends Controller
{
    public function index(Request $request)
    {
        $ended = $request->query('show') === 'ended';
        $campaigns = PromoDesk::campaigns($ended)->with(['translations', 'stores' => fn ($q) => $q->with('zone')->orderByRaw("CASE campaign_store.campaign_status WHEN 'pending' THEN 0 WHEN 'confirmed' THEN 1 ELSE 2 END")->orderBy('stores.name')])->withCount(['stores as asking' => fn ($q) => $q->where('campaign_store.campaign_status', 'pending')])->orderByDesc('asking')->latest('id')->paginate(12)->withQueryString();

        return view('admin-views.grow.campaigns', ['ended' => $ended, 'campaigns' => $campaigns, 'counts' => ['now' => PromoDesk::campaigns(false)->count(), 'ended' => PromoDesk::campaigns(true)->count()], 'kinds' => StoreDesk::kinds(),
            'may' => !Scope::adminZone(), 'add' => $request->boolean('add'), 'products' => ItemCampaign::with('store')->latest('id')->limit(100)->get()]);
    }

    public function save(Request $request, $campaign = null): JsonResponse
    {
        self::everywhere();
        $campaign = $campaign ? Campaign::withoutGlobalScope('translate')->findOrFail($campaign) : new Campaign;
        $validator = Validator::make($request->all(), [
            'image' => [$campaign->exists ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'title_en' => 'required_without:title_ar|nullable|string|max:191', 'title_ar' => 'nullable|string|max:191', 'text_en' => 'nullable|string|max:1000', 'text_ar' => 'nullable|string|max:1000',
            'module' => 'required|integer|in:' . StoreDesk::kinds()->pluck('id')->implode(','), 'start_date' => 'required|date_format:Y-m-d', 'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'hours' => 'nullable|boolean', 'start_time' => 'exclude_unless:hours,1|required|date_format:H:i', 'end_time' => 'exclude_unless:hours,1|required|date_format:H:i|after:start_time',
        ], ['image.*' => __('panel.picture_wrong'), 'title_en.*' => __('admin.bonus_wrong_name'), 'title_ar.*' => __('admin.bonus_wrong_name'), 'text_en.*' => __('admin.camp_wrong_text'), 'text_ar.*' => __('admin.camp_wrong_text'), 'module.*' => __('admin.word_kind_missing'),
            'start_date.*' => __('panel.offer_wrong_dates'), 'end_date.*' => __('panel.offer_wrong_dates'), 'start_time.*' => __('admin.camp_wrong_hours'), 'end_time.*' => __('admin.camp_wrong_hours')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        if ($campaign->exists && $campaign->module_id != $said['module'] && $campaign->stores()->withoutGlobalScopes()->exists()) {
            return self::wrong(__('admin.camp_kind_stays'), 'module');
        }
        $new = !$campaign->exists;
        DB::transaction(function () use ($request, $campaign, $said, $new) {
            $campaign->forceFill(['module_id' => $said['module'], 'start_date' => $said['start_date'], 'end_date' => $said['end_date'], 'start_time' => $said['start_time'] ?? null, 'end_time' => $said['end_time'] ?? null, ...($new ? ['status' => 1, 'admin_id' => auth('admin')->id()] : [])]);
            if ($request->hasFile('image')) {
                $campaign->image = $campaign->image ? Helpers::update('campaign/', $campaign->image, 'png', $request->file('image')) : Helpers::upload('campaign/', 'png', $request->file('image'));
            }
            $campaign->title = ($said['title_en'] ?? '') ?: $said['title_ar'];
            $campaign->save();
            StoreWords::write($campaign, 'title', ['en' => $said['title_en'] ?? '', 'ar' => $said['title_ar'] ?? '']);
            StoreWords::write($campaign, 'description', ['en' => $said['text_en'] ?? '', 'ar' => $said['text_ar'] ?? '']);
            $campaign->save();
        });
        BannerLogic::changed();

        return response()->json(['message' => __('admin.camp_saved'), ...($new ? ['to' => route('admin.grow.campaigns')] : [])]);
    }

    public function turn(Request $request, $campaign): JsonResponse
    {
        self::everywhere();
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        Campaign::findOrFail($campaign)->forceFill(['status' => $on])->save();
        BannerLogic::changed();

        return response()->json(['message' => __($on ? 'admin.camp_on' : 'admin.camp_off')]);
    }

    public function drop($campaign): JsonResponse
    {
        self::everywhere();
        $campaign = Campaign::findOrFail($campaign);
        DB::transaction(function () use ($campaign) {
            DB::table('campaign_store')->where('campaign_id', $campaign->id)->delete();
            $campaign->translations()->delete();
            $campaign->delete();
        });
        Helpers::check_and_delete('campaign/', $campaign->image);
        BannerLogic::changed();

        return response()->json(['message' => __('admin.camp_gone')]);
    }

    /** Puts stores in without their asking. */
    public function join(Request $request, $campaign): JsonResponse
    {
        $campaign = Campaign::findOrFail($campaign);
        $asked = array_values(array_unique(array_map(intval(...), array_filter((array) $request->input('stores'), is_numeric(...)))));
        if (!$asked || count($asked) > OfferDesk::MOST_STORES) {
            return self::wrong($asked ? __('admin.offer_wrong_many', ['max' => OfferDesk::MOST_STORES]) : __('admin.offer_wrong_stores'), 'stores');
        }
        $stores = Store::whereIn('id', $asked)->get(); // of the person's zone only
        if ($stores->count() !== count($asked)) {
            return self::wrong(__('admin.offer_wrong_stores'), 'stores');
        }
        if ($other = $stores->first(fn ($store) => $store->module_id != $campaign->module_id)) {
            return self::wrong(__('admin.camp_other_kind', ['name' => $other->name, 'kind' => StoreDesk::kind($campaign->module_id)]), 'stores');
        }
        $campaign->stores()->withoutGlobalScopes()->syncWithoutDetaching($stores->mapWithKeys(fn ($store) => [$store->id => ['campaign_status' => 'confirmed']])->all());
        BannerLogic::changed();

        return response()->json(['message' => __('admin.camp_joined')]);
    }

    /** Yes or no to a store that asks, or out with one that is in. */
    public function answer(Request $request, $campaign, $store): JsonResponse
    {
        $say = $request->validate(['say' => 'required|in:confirmed,rejected,out'])['say'];
        $campaign = Campaign::findOrFail($campaign);
        $store = $campaign->stores()->findOrFail($store); // of the person's zone only
        $before = $store->pivot->campaign_status;
        $say === 'out' ? $campaign->stores()->detach($store->id) : $campaign->stores()->updateExistingPivot($store->id, ['campaign_status' => $say]);
        BannerLogic::changed();
        if ($say !== 'out' && $say !== $before) {
            PromoDesk::tell($store, $say === 'confirmed' ? 'campaign_yes' : 'campaign_no', (string) $campaign->title, ['type' => 'campaign', 'data_id' => $campaign->id]);
        }

        return response()->json(['message' => __("admin.camp_said_$say", ['name' => $store->name])]);
    }

    // ------------------------------------------- products in campaigns of before

    public function turnProduct(Request $request, $product): JsonResponse
    {
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        ItemCampaign::findOrFail($product)->forceFill(['status' => $on])->save();

        return response()->json(['message' => __($on ? 'admin.camp_on' : 'admin.camp_off')]);
    }

    public function dropProduct($product): JsonResponse
    {
        $product = ItemCampaign::findOrFail($product);
        DB::transaction(function () use ($product) {
            $product->translations()->delete();
            $product->taxVats()->delete();
            $product->carts()->delete();
            $product->delete();
        });
        Helpers::check_and_delete('campaign/', $product->image);

        return response()->json(['message' => __('admin.camp_gone')]);
    }

    /** A campaign counts in every zone. */
    private static function everywhere(): void
    {
        abort_if((bool) Scope::adminZone(), 403);
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
