<?php

namespace App\CentralLogics;

use App\Models\Banner;
use App\Models\Item;
use App\Models\Store;
use App\CentralLogics\Helpers;
use Illuminate\Support\Facades\Cache;

class BannerLogic
{
    private const VERSION = 'banners_version';

    /** Banners are kept for a while; a change to any of them starts a new set, whichever cache the server uses. */
    public static function cacheKey(...$parts): string
    {
        return 'banners_' . Cache::get(self::VERSION, 0) . '_' . md5(implode('_', $parts));
    }

    public static function changed(): void
    {
        Cache::forever(self::VERSION, uniqid());
    }

    public static function get_banners($zone_id, $featured = false)
    {
        $module = config('module.current_module_data');
        $zones = json_decode($zone_id, true) ?: [];

        $banners = Cache::remember(self::cacheKey($zone_id, $featured ? 'featured' : 'non_featured', $module['id'] ?? 'default'), now()->addMinutes(20), function () use ($zones, $featured, $module) {
            return Banner::active()
                ->when($featured, fn ($query) => $query->featured())
                ->when($module, fn ($query) => $query->module($module['id'])
                    ->where(fn ($any) => $any->whereNull('zone_id')->orWhereHas('zone.modules', fn ($q) => $q->where('modules.id', $module['id']))))
                // What a tap opens is in one zone; a web page may be for one zone or, without one, for all.
                ->where(fn ($any) => $any->whereIn('zone_id', $zones)->orWhere(fn ($link) => $link->where('type', 'default')->whereNull('zone_id')))
                ->whereHas('module', fn ($query) => $query->active())
                ->where('created_by', 'admin')
                ->get();
        });

        $data = [];
        foreach($banners as $banner)
        {
            if($banner->type=='store_wise')
            {
                $store = Store::active()
                ->when(config('module.current_module_data'), function($query){
                    $query->whereHas('zone.modules', function($query){
                        $query->where('modules.id', config('module.current_module_data')['id']);
                    });
                })
                ->find($banner->data);
                if($store){
                    $data[]=[
                        'id'=>$banner->id,
                        'title'=>$banner->title,
                        'type'=>$banner->type,
                        'image'=>$banner->image,
                        'link'=> null,
                        'store'=> $store?Helpers::store_data_formatting($store, false):null,
                        'item'=>null,
                        'image_full_url' => $banner->image_full_url
                    ];
                }
            }
            if($banner->type=='item_wise')
            {
                $item = Item::active()
                ->when(config('module.current_module_data'), function($query)use($zone_id) {
                    $query->whereHas('module.zones',function($query)use($zone_id){
                        $query->whereIn('zones.id', json_decode($zone_id, true));
                    });
                })
                ->find($banner->data);
                if (!$item) {
                    continue; // The app has nothing to open.
                }
                $data[]=[
                    'id'=>$banner->id,
                    'title'=>$banner->title,
                    'type'=>$banner->type,
                    'image'=>$banner->image,
                    'link'=> null,
                    'store'=> null,
                    'item'=> $item?Helpers::product_data_formatting($item, false, false, app()->getLocale()):null,
                    'image_full_url' => $banner->image_full_url
                ];
            }
            if($banner->type=='default')
            {
                $data[]=[
                    'id'=>$banner->id,
                    'title'=>$banner->title,
                    'type'=>$banner->type,
                    'image'=>$banner->image,
                    'link'=>$banner->default_link,
                    'store'=> null,
                    'item'=> null,
                    'image_full_url' => $banner->image_full_url
                ];
            }
            if($banner->type == null)
            {
                $data[]=[
                    'id'=>$banner->id,
                    'title'=>$banner->title,
                    'type'=>$banner->type,
                    'image'=>$banner->image,
                    'link'=> null,
                    'store'=> null,
                    'item'=> null,
                    'image_full_url' => $banner->image_full_url
                ];
            }
        }
        return $data;
    }
}
