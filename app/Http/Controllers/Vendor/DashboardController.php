<?php

namespace App\Http\Controllers\Vendor;

use App\Models\Vendor;
use Illuminate\Http\Request;
use App\CentralLogics\Helpers;
use App\Services\StoreDocumentService;
use App\Services\StoreHome;
use App\Services\StoreNews;
use App\Services\StoreOrderBoard;
use App\Services\StoreTips;
use Modules\Rental\Entities\Trips;
use App\Http\Controllers\Controller;

class DashboardController extends Controller
{
    public function dashboard()
    {
        return Helpers::get_store_data()->module_type === 'rental' ? to_route('vendor.providerDashboard') : view('vendor-views.home', $this->home());
    }

    /** What is on Home now; the page asks for it again while it is open. */
    public function fresh()
    {
        return view('vendor-views.partials._home', $this->home());
    }

    private function home(): array
    {
        $can = fn (string $module) => (bool) Helpers::employee_module_permission_check($module);
        $home = new StoreHome(Helpers::get_store_data(), $can);

        return [
            'needs' => $home->needs(),
            // Money and numbers only for those who may see them.
            'today' => $can('dashboard') ? $home->today() : null,
            'next' => $home->next(),
            'sold' => $can('dashboard') && $can('item') ? $home->sold()->take(5) : collect(),
        ];
    }

    /** "Not for us": a tip that does not come back for three months. */
    public function skip(Request $request)
    {
        $input = $request->validate(['tip' => ['required', 'string', 'max:120', 'regex:/^(search|alert):/']]);
        StoreTips::skip(Helpers::get_store_id(), $input['tip']);

        return response()->json(['message' => __('panel.need_skip_done')]);
    }

    /** A new paper for Waddy to check, in place of one that ends or was refused. */
    public function document(Request $request)
    {
        $input = $request->validate([
            'type' => 'required|in:' . implode(',', StoreDocumentService::FILE_TYPES),
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,heic,pdf|max:10240',
        ], ['file.*' => __('panel.need_paper_rules')]);
        StoreDocumentService::upload(Helpers::get_store_data(), $input['type'], $request->file('file'));

        return response()->json(['message' => __('panel.need_paper_done')]);
    }

    public function store_data(Request $request)
    {
        $store= Helpers::get_store_data();
        if($store->module_type == 'rental'){
            $type='trip';
            $new_pending_order=Trips::where(['checked' => 0])->where('provider_id', $store->id)->count();

        } else{
            $unseen = StoreOrderBoard::unseen($store);
            $new_pending_order = $unseen->count();
            $type= 'store_order';
        }

        return response()->json([
            'success' => 1,
            'data' => ['new_pending_order' => $new_pending_order, 'new_confirmed_order' => $new_confirmed_order?? 0, 'order_type' =>$type]
        ] + StoreNews::answer($store, $unseen ?? [], $request->has('news') ? (string) $request->query('news') : null, fn (string $module) => (bool) Helpers::employee_module_permission_check($module)));
    }

    public function updateDeviceToken(Request $request)
    {
        $vendor = Vendor::find(Helpers::get_vendor_id());
        $vendor->firebase_token =  $request->token;

        $vendor->save();

        return response()->json(['Token successfully stored.']);
    }
}
