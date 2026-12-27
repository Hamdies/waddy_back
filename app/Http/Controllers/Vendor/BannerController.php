<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Support\StoreOwned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pictures the store shows on its own page in the app (RD-5). */
class BannerController extends Controller
{
    private const PICTURE = 'image|mimes:jpg,jpeg,png,webp|max:2048';

    public function list()
    {
        return view('vendor-views.grow.banners', [
            'banners' => Banner::where('data', Helpers::get_store_id())->where('created_by', 'store')->latest('id')->paginate(24),
        ]);
    }

    /** Only a banner this store made itself. */
    private function ownBanner($id): Banner
    {
        return StoreOwned::inPanel(Banner::where('created_by', 'store'), $id, 'data');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->read($request, 'required');
        $store = Helpers::get_store_data();
        $banner = new Banner;
        $banner->title = $data['title'];
        $banner->type = 'store_wise';
        $banner->zone_id = $store->zone_id;
        $banner->image = Helpers::upload('banner/', 'png', $request->file('image'));
        $banner->data = $store->id;
        $banner->module_id = $store->module_id;
        $banner->default_link = $data['default_link'] ?? null;
        $banner->created_by = 'store';
        $banner->save();

        return response()->json(['message' => __('panel.banner_made')]);
    }

    public function update(Request $request, $banner): JsonResponse
    {
        $banner = $this->ownBanner($banner);
        $data = $this->read($request, 'nullable');
        $banner->title = $data['title'];
        if ($request->hasFile('image')) {
            $banner->image = Helpers::update('banner/', $banner->image, 'png', $request->file('image'));
        }
        $banner->default_link = $data['default_link'] ?? null;
        $banner->save();

        return response()->json(['message' => __('panel.banner_saved')]);
    }

    private function read(Request $request, string $picture): array
    {
        return $request->validate(['title' => 'required|string|max:191', 'image' => "$picture|" . self::PICTURE, 'default_link' => 'nullable|url:http,https|max:255'],
            ['image.*' => __('panel.picture_wrong'), 'default_link.*' => __('panel.link_wrong')]);
    }

    public function status_update(Request $request, $id): JsonResponse
    {
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        $banner = $this->ownBanner($id);
        $banner->status = $on;
        $banner->save();

        return response()->json(['message' => __($on ? 'panel.banner_on' : 'panel.banner_off')]);
    }

    public function delete($banner): JsonResponse
    {
        $banner = $this->ownBanner($banner);
        Helpers::check_and_delete('banner/', $banner['image']);
        $banner->translations()->delete();
        $banner->delete();

        return response()->json(['message' => __('panel.banner_deleted')]);
    }
}
