<?php

namespace App\Http\Controllers\Vendor;

use App\Support\StoreOwned;
use App\Models\Admin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Advertisement;
use App\CentralLogics\Helpers;
use Illuminate\Support\Carbon;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\Admin\AdvertisementStoreRequest;
use App\Http\Requests\Admin\AdvertisementUpdateRequest;

class AdvertisementController extends Controller
{
    /** Which ads: all, running now or later, waiting for Waddy, or finished and refused. */
    private const SHOW = ['all', 'running', 'pending', 'ended'];

    public function index(Request $request)
    {
        $show = in_array($request->query('show'), self::SHOW, true) ? $request->query('show') : 'all';
        $own = fn () => Advertisement::where('store_id', Helpers::get_store_id());
        $only = fn ($query, string $show) => match ($show) {
            'running' => $query->whereIn('status', ['approved', 'running', 'paused'])->whereDate('end_date', '>=', date('Y-m-d')),
            'pending' => $query->where('status', 'pending'),
            'ended' => $query->where(fn ($q) => $q->whereIn('status', ['denied', 'expired'])->orWhere(fn ($q) => $q->whereNot('status', 'pending')->whereDate('end_date', '<', date('Y-m-d')))),
            default => $query,
        };

        return view('vendor-views.grow.ads', [
            // Every language, for the form; the page shows the reader's.
            'ads' => $only($own()->withoutGlobalScope('translate')->with(['translations', 'storage']), $show)->latest('id')->paginate(12)->withQueryString(),
            'show' => $show,
            'count' => array_map(fn ($show) => $only($own(), $show)->count(), array_combine(self::SHOW, self::SHOW)),
            'canAdd' => (bool) Helpers::employee_module_permission_check('advertisement'),
        ]);
    }

    /** Mails and old bookmarks lead to one ad. */
    public function show($advertisement)
    {
        $ad = StoreOwned::inPanel(Advertisement::class, $advertisement);

        return redirect(route('vendor.advertisement.index') . "#ad-$ad->id");
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(AdvertisementStoreRequest $request)
    {
        $dateRange = $request->dates;
        list($startDate, $endDate) = explode(' - ', $dateRange);
        $startDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($startDate));
        $endDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($endDate));
        $startDate = $startDate->startOfDay();
        $endDate = $endDate->endOfDay();


        if (auth('vendor_employee')->check()) {
            $loable_type = 'App\Models\VendorEmployee';
            $logable_id = auth('vendor_employee')->id();
        } elseif (auth('vendor')->check() || request('vendor')) {
            $loable_type = 'App\Models\Vendor';
            $logable_id = auth('vendor')->id();

            if(request('vendor')){
                $logable_id =request('vendor')->id;
            }
        }


        $advertisement = New Advertisement();
        $advertisement->store_id = Helpers::get_store_id();
        $advertisement->add_type = $request->advertisement_type;
        $advertisement->title = $request->title[array_search('default', $request->lang)];
        $advertisement->description = $request->description[array_search('default', $request->lang)];
        $advertisement->start_date = $startDate;
        $advertisement->end_date = $endDate;
        $advertisement->priority = null;
        $advertisement->is_rating_active = $request->advertisement_type == 'store_promotion' ?  $request?->rating ?? 0 : 0;
        $advertisement->is_review_active = $request->advertisement_type == 'store_promotion' ?  $request?->review ?? 0 : 0;
        $advertisement->is_paid =  0 ;
        $advertisement->created_by_id = $logable_id;
        $advertisement->created_by_type = $loable_type;
        $advertisement->status = 'pending';

        $advertisement->cover_image = $request->has('cover_image') &&  $request->advertisement_type == 'store_promotion' ?  Helpers::upload(dir: 'advertisement/', format:$request->file('cover_image')->getClientOriginalExtension(), image:$request->file('cover_image')) : null;
        $advertisement->profile_image = $request->has('profile_image') &&  $request->advertisement_type == 'store_promotion' ?  Helpers::upload(dir: 'advertisement/', format:$request->file('profile_image')->getClientOriginalExtension(), image:$request->file('profile_image')) : null;
        $advertisement->video_attachment = $request->has('video_attachment') &&  $request->advertisement_type == 'video_promotion' ?  Helpers::upload(dir: 'advertisement/', format:$request->file('video_attachment')->getClientOriginalExtension(), image:$request->file('video_attachment')) : null;
        $advertisement->save();
        $advertisement->module_id= $advertisement->store?->module?->id;
        $advertisement->module_type= $advertisement->store?->module?->module_type;
        $advertisement->save();
        Helpers::add_or_update_translations(request: $request, key_data:'title' , name_field:'title' , model_name: 'Advertisement' ,data_id: $advertisement->id,data_value: $advertisement->title);

        Helpers::add_or_update_translations(request: $request, key_data:'description' , name_field:'description' , model_name: 'Advertisement' ,data_id: $advertisement->id,data_value: $advertisement->description);
        try {
            if(Helpers::getNotificationStatusData('admin','advertisement_add','mail_status' ) && config('mail.status') && Helpers::get_mail_status('new_advertisement_mail_status_admin') == '1'){
                Mail::to(Admin::where('role_id', 1)->first()?->email)->send(new \App\Mail\AdminAdversitementMail($advertisement?->store?->name,'new_advertisement' ,$advertisement->id));
        }
        } catch (\Throwable $th) {
            //throw $th;
        }

        return response()->json(['message' => __('panel.ad_sent')]);

    }


    /** A store can pause a running ad and resume a paused one; only the admin approves a new one. */
    public function status(Request $request, $id): JsonResponse
    {
        $status = $request->validate(['status' => 'required|in:paused,approved', 'pause_note' => ['nullable', 'string', 'max:500']])['status'];
        $advertisement = StoreOwned::inPanel(Advertisement::class, $id);
        if ($advertisement->status !== ['paused' => 'approved', 'approved' => 'paused'][$status]) {
            return response()->json(['message' => translate('messages.ad_status_can_not_be_changed')], 422);
        }
        $advertisement->status = $status;
        $advertisement->pause_note = $status === 'paused' ? $request->input('pause_note') : null;
        $advertisement->save();

        return response()->json(['message' => __($status === 'paused' ? 'panel.ad_now_paused' : 'panel.ad_now_running')]);
    }


    /**
     * Update the specified resource in storage.
     */
    public function update(AdvertisementUpdateRequest $request, $advertisement)
    {
        $advertisement = StoreOwned::inPanel(Advertisement::class, $advertisement);
        $dateRange = $request->dates;
        list($startDate, $endDate) = explode(' - ', $dateRange);
        $startDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($startDate));
        $endDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($endDate));
        $startDate = $startDate->startOfDay();
        $endDate = $endDate->endOfDay();



        $advertisement->title = $request->title[array_search('default', $request->lang)];
        $advertisement->description = $request->description[array_search('default', $request->lang)];
        $advertisement->start_date = $startDate;
        $advertisement->end_date = $endDate;
        $advertisement->is_rating_active = $request->advertisement_type == 'store_promotion' ?  $request?->rating ?? 0 : 0;
        $advertisement->is_review_active = $request->advertisement_type == 'store_promotion' ?  $request?->review ?? 0 : 0;

        $advertisement->is_updated = $advertisement->status == 'pending' ? 0 : 1;
        $advertisement->status = 'pending';

        if( $advertisement->add_type != $request->advertisement_type){
            if($request->advertisement_type == 'video_promotion' &&  !$request->has('video_attachment')){
                return response()->json(['message' => __('panel.ad_wrong_video')], 422);
            }

            if($request->advertisement_type == 'store_promotion' &&  (!$request->has('cover_image') || !$request->has('profile_image'))  ){
                return response()->json(['message' => __('panel.ad_wrong_pictures')], 422);
            }

            if($advertisement->cover_image && $request->advertisement_type == 'video_promotion')
            {
                Helpers::check_and_delete('advertisement/' , $advertisement->cover_image);
            }
            if($advertisement->profile_image && $request->advertisement_type == 'video_promotion')
            {
                Helpers::check_and_delete('advertisement/' , $advertisement->profile_image);
            }
            if($advertisement->video_attachment && $request->advertisement_type == 'store_promotion')
            {
                Helpers::check_and_delete('advertisement/' , $advertisement->video_attachment);
            }
        }

        $advertisement->add_type = $request->advertisement_type;
        $advertisement->cover_image = $request->has('cover_image') &&  $request->advertisement_type == 'store_promotion' ? Helpers::update(dir:'advertisement/', old_image: $advertisement->cover_image, format:$request->file('cover_image')->getClientOriginalExtension(), image: $request->file('cover_image')) : $advertisement->cover_image;
        $advertisement->profile_image = $request->has('profile_image') &&  $request->advertisement_type == 'store_promotion' ? Helpers::update(dir:'advertisement/', old_image: $advertisement->profile_image, format:$request->file('profile_image')->getClientOriginalExtension(), image: $request->file('profile_image')) : $advertisement->profile_image;
        $advertisement->video_attachment = $request->has('video_attachment') &&  $request->advertisement_type == 'video_promotion' ? Helpers::update(dir:'advertisement/', old_image: $advertisement->video_attachment, format:$request->file('video_attachment')->getClientOriginalExtension(), image: $request->file('video_attachment')) : $advertisement->video_attachment;


        $advertisement->save();
        Helpers::add_or_update_translations(request: $request, key_data:'title' , name_field:'title' , model_name: 'Advertisement' ,data_id: $advertisement->id,data_value: $advertisement->title);
        Helpers::add_or_update_translations(request: $request, key_data:'description' , name_field:'description' , model_name: 'Advertisement' ,data_id: $advertisement->id,data_value: $advertisement->description);

        try {
            if(Helpers::getNotificationStatusData('admin','advertisement_update','mail_status' ) && config('mail.status') && Helpers::get_mail_status('update_advertisement_mail_status_admin') == '1'){
                    Mail::to(Admin::where('role_id', 1)->first()?->email)->send(new \App\Mail\AdminAdversitementMail($advertisement?->store?->name,'update_advertisement' ,$advertisement->id));
            }
        } catch (\Throwable $th) {
            //throw $th;
        }
        return response()->json(['message' => __('panel.ad_sent')]);
    }





    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $advertisement = StoreOwned::inPanel(Advertisement::class, $id);

        if($advertisement?->cover_image)
        {
            Helpers::check_and_delete('advertisement/' , $advertisement->cover_image);
        }
        if($advertisement?->profile_image)
        {
            Helpers::check_and_delete('advertisement/' , $advertisement->profile_image);
        }
        if($advertisement?->video_attachment)
        {
            Helpers::check_and_delete('advertisement/' , $advertisement->video_attachment);
        }
        $advertisement?->translations()?->delete();
        $module_id =$advertisement?->module_id;

        $advertisement?->delete();

        $adds=Advertisement::whereNotNull('priority')->where('module_id',$module_id)
        ->orderByRaw('ISNULL(priority), priority ASC')->get();

        $newPriority = 1;
        foreach ($adds as $advertisement) {
            $advertisement->priority = $newPriority++;
            $advertisement->save();
        }

        return response()->json(['message' => __('panel.ad_deleted')]);
    }



    public function copyAddPost($advertisement , AdvertisementUpdateRequest $request)
    {
        $advertisement = StoreOwned::inPanel(Advertisement::class, $advertisement);

        if (auth('vendor_employee')->check()) {
            $loable_type = 'App\Models\VendorEmployee';
            $logable_id = auth('vendor_employee')->id();
        } elseif (auth('vendor')->check() || request('vendor')) {
            $loable_type = 'App\Models\Vendor';
            $logable_id = auth('vendor')->id();

            if(request('vendor')){
                $logable_id =request('vendor')->id;
            }
        }

            $dateRange = $request->dates;
            list($startDate, $endDate) = explode(' - ', $dateRange);
            $startDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($startDate));
            $endDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($endDate));
            $startDate = $startDate->startOfDay();
            $endDate = $endDate->endOfDay();


            $newAdvertisement = New Advertisement();


            $newAdvertisement->store_id = Helpers::get_store_id();
            $newAdvertisement->add_type = $request->advertisement_type;
            $newAdvertisement->title = $request->title[array_search('default', $request->lang)];
            $newAdvertisement->description = $request->description[array_search('default', $request->lang)];
            $newAdvertisement->start_date = $startDate;
            $newAdvertisement->end_date = $endDate;
            $newAdvertisement->priority = null;
            $newAdvertisement->is_rating_active = $request->advertisement_type == 'store_promotion' ?  $request?->rating ?? 0 : 0;
            $newAdvertisement->is_review_active = $request->advertisement_type == 'store_promotion' ?  $request?->review ?? 0 : 0;
            $newAdvertisement->is_paid =  0 ;
            $newAdvertisement->created_by_id = $logable_id;
            $newAdvertisement->created_by_type = $loable_type;
            $newAdvertisement->status = 'pending';





        if($request->advertisement_type == 'store_promotion' ){
            if($request->has('cover_image')){
                $newAdvertisement->cover_image =  Helpers::upload(dir: 'advertisement/', format:$request->file('cover_image')->getClientOriginalExtension(), image:$request->file('cover_image'));
            } else{
                $newAdvertisement->cover_image =$this->copyAttachment($advertisement ,'cover_image');
            }
            if($request->has('profile_image')){
                $newAdvertisement->profile_image =  Helpers::upload(dir: 'advertisement/', format:$request->file('profile_image')->getClientOriginalExtension(), image:$request->file('profile_image'));
            } else{
                $newAdvertisement->profile_image =$this->copyAttachment($advertisement ,'profile_image');
            }

        }

        if($request->advertisement_type == 'video_promotion' ){
            if($request->has('video_attachment')){
                $newAdvertisement->video_attachment =  Helpers::upload(dir: 'advertisement/', format:$request->file('video_attachment')->getClientOriginalExtension(), image:$request->file('video_attachment'));
            } else{
                $newAdvertisement->video_attachment =$this->copyAttachment($advertisement ,'video_attachment');
            }
        }

            $newAdvertisement->save();
            $newAdvertisement->module_id= $newAdvertisement->store?->module?->id;
            $newAdvertisement->module_type= $newAdvertisement->store?->module?->module_type;
            $newAdvertisement->save();

            Helpers::add_or_update_translations(request: $request, key_data:'title' , name_field:'title' , model_name: 'Advertisement' ,data_id: $newAdvertisement->id,data_value: $newAdvertisement->title);
            Helpers::add_or_update_translations(request: $request, key_data:'description' , name_field:'description' , model_name: 'Advertisement' ,data_id: $newAdvertisement->id,data_value: $newAdvertisement->description);

            try {
                if(Helpers::getNotificationStatusData('admin','advertisement_add','mail_status') && config('mail.status') && Helpers::get_mail_status('new_advertisement_mail_status_admin') == '1'){
                    Mail::to(Admin::where('role_id', 1)->first()?->email)->send(new \App\Mail\AdminAdversitementMail($advertisement?->store?->name,'new_advertisement' ,$advertisement->id));
            }
            } catch (\Throwable $th) {
                //throw $th;
            }


            return response()->json(['message' => __('panel.ad_sent')]);

    }



    private function copyAttachment($attachment , $fileKeyName)
    {

        $oldDisk = 'public';
            if ($attachment->storage && count($attachment->storage) > 0) {
                foreach ($attachment->storage as $value) {
                    if ($value['key'] == $fileKeyName) {
                        $oldDisk = $value['value'];
                        }
                }
            }
                    $oldPath = "advertisement/{$attachment->{$fileKeyName}}";
                    $newFileName =Carbon::now()->toDateString() . "-" . uniqid() . '.'.explode('.',$attachment->{$fileKeyName})[1];
                    $newPath = "advertisement/{$newFileName}";
                    $dir = 'advertisement/';
                    $newDisk = Helpers::getDisk();

            try{
                if (Storage::disk($oldDisk)->exists($oldPath)) {
                    if (!Storage::disk($newDisk)->exists($dir)) {
                        Storage::disk($newDisk)->makeDirectory($dir);
                    }
                    $fileContents = Storage::disk($oldDisk)->get($oldPath);
                    Storage::disk($newDisk)->put($newPath, $fileContents);
                }
            } catch (\Exception $e) {
            }

            return $newFileName ?? null;

    }
}
