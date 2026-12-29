<?php

namespace App\Http\Controllers\Vendor;

use App\Models\Campaign;
use App\Models\ItemCampaign;
use Illuminate\Http\JsonResponse;
use App\CentralLogics\BannerLogic;
use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Store;
use Illuminate\Support\Facades\Mail;


class CampaignController extends Controller
{
    /** Waddy's campaigns the store can take part in, and its products in Waddy's product campaigns. */
    public function list()
    {
        $id = Helpers::get_store_id();
        $campaigns = Campaign::with(['stores' => fn ($query) => $query->withoutGlobalScopes()->where('stores.id', $id)])->running()->active()
            ->module(Helpers::get_store_data()->module_id)->latest('id')->paginate(12);

        return view('vendor-views.grow.campaigns', [
            'campaigns' => $campaigns,
            'items' => ItemCampaign::where('store_id', $id)->latest('id')->limit(50)->get(),
        ]);
    }

    private function running($id): Campaign
    {
        return Campaign::running()->active()->module(Helpers::get_store_data()->module_id)->findOrFail($id);
    }

    public function leave($id): JsonResponse
    {
        // A refused store cannot leave to ask again.
        $this->running($id)->stores()->wherePivotIn('campaign_status', ['pending', 'confirmed'])->detach(Helpers::get_store_id());
        BannerLogic::changed();

        return response()->json(['message' => __('panel.campaign_left')]);
    }

    public function join($id): JsonResponse
    {
        $campaign = $this->running($id);
        $store_id = Helpers::get_store_id();
        // A refused store stays refused, and pressing twice asks once.
        if ($campaign->stores()->withoutGlobalScopes()->where('stores.id', $store_id)->exists()) {
            return response()->json(['message' => __('panel.campaign_asked')]);
        }
        $campaign->stores()->attach($store_id, ['campaign_status' => 'pending']);
        $store = Store::find($store_id);
        try
        {
            $admin= Admin::where('role_id', 1)->first();
            $mail_status = Helpers::get_mail_status('campaign_request_mail_status_admin');
            if(config('mail.status') && $mail_status == '1' &&  Helpers::getNotificationStatusData('admin','campaign_join_request','mail_status' )) {
                Mail::to($admin->email)->send(new \App\Mail\CampaignRequestMail($store->name));
            }
            $mail_status = Helpers::get_mail_status('campaign_request_mail_status_store');
            if(config('mail.status') && $mail_status == '1' &&  Helpers::getNotificationStatusData('store','store_campaign_join_request','mail_status',$store->id )) {
                Mail::to($store->vendor->email)->send(new \App\Mail\VendorCampaignRequestMail($store->name,'pending'));
            }
        }
        catch(\Exception $e)
        {
            info($e->getMessage());
        }

        return response()->json(['message' => __('panel.campaign_asked')]);
    }
}
