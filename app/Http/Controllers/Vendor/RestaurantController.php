<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Support\StoreWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** RD-6: the store as customers see it: name, pictures, announcement, and how a shared link looks. */
class RestaurantController extends Controller
{
    private const PICTURE = 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048';

    public function view()
    {
        $store = Helpers::get_store_data();

        return view('vendor-views.store.page', [
            'store' => $store,
            'texts' => collect(['name', 'address', 'meta_title', 'meta_description'])->mapWithKeys(fn ($field) => [$field => StoreWords::written($store, $field)])->all(),
            'commission' => $store->store_business_model === 'commission' ? (float) ($store->comission ?? Helpers::get_business_settings('admin_commission', false)) : null,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $store = $this->store();
        $validator = Validator::make($request->all(), [
            'name_en' => 'required_without:name_ar|nullable|string|max:191',
            'name_ar' => 'nullable|string|max:191',
            'address_en' => 'nullable|string|max:1000',
            'address_ar' => 'nullable|string|max:1000',
            'phone' => ['required', 'regex:/^[0-9\s\-\+\(\)]*$/', 'min:10', 'max:20', "unique:stores,phone,$store->id"],
            'logo' => self::PICTURE,
            'cover_photo' => self::PICTURE,
        ], ['name_en.*' => __('panel.shop_wrong_name'), 'phone.unique' => __('panel.shop_wrong_taken'), 'phone.*' => __('panel.shop_wrong_phone'), 'logo.*' => __('panel.picture_wrong'), 'cover_photo.*' => __('panel.picture_wrong')]);
        if ($validator->fails()) {
            return $this->wrong($validator->errors()->first());
        }

        $store->phone = $request->input('phone');
        foreach (['logo' => 'store/', 'cover_photo' => 'store/cover/'] as $picture => $folder) {
            if ($request->hasFile($picture)) {
                $store->$picture = Helpers::update($folder, $store->getRawOriginal($picture), 'png', $request->file($picture));
            }
        }
        DB::transaction(function () use ($store, $request) {
            foreach (['name', 'address'] as $field) {
                StoreWords::write($store, $field, ['en' => $request->input("{$field}_en"), 'ar' => $request->input("{$field}_ar")]);
            }
            $store->save();
            // Customers see this name and picture in the chat.
            if ($person = $store->vendor?->userinfo) {
                $person->f_name = $store->getAttributes()['name'];
                $person->image = $store->logo;
                $person->save();
            }
        });

        return response()->json(['message' => __('panel.shop_saved')]);
    }

    public function update_message(Request $request): JsonResponse
    {
        $text = trim((string) (is_string($request->input('announcement_message')) ? $request->input('announcement_message') : ''));
        if (mb_strlen($text) > 255) {
            return $this->wrong(__('panel.announcement_wrong_long'));
        }
        $store = $this->store();
        $store->announcement_message = $text === '' ? null : $text;
        // Written to be read: a new one is shown at once, an empty one is not shown.
        $store->announcement = $text === '' ? 0 : ($store->getOriginal('announcement_message') ? $store->announcement : 1);
        $store->save();

        return response()->json(['message' => __($text === '' ? 'panel.announcement_gone' : ($store->announcement ? 'panel.announcement_shown' : 'panel.announcement_kept'))]);
    }

    public function announcement(Request $request): JsonResponse
    {
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        $store = $this->store();
        if ($on && !$store->announcement_message) {
            return $this->wrong(__('panel.announcement_wrong_empty'));
        }
        $store->announcement = $on;
        $store->save();

        return response()->json(['message' => __($on ? 'panel.announcement_shown' : 'panel.announcement_hidden')]);
    }

    /** The title, text and picture of the store's link in search results and chats. */
    public function link(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'meta_title_en' => 'nullable|string|max:100', 'meta_title_ar' => 'nullable|string|max:100',
            'meta_description_en' => 'nullable|string|max:1000', 'meta_description_ar' => 'nullable|string|max:1000',
            'meta_image' => self::PICTURE,
        ], ['meta_image.*' => __('panel.picture_wrong')]);
        if ($validator->fails()) {
            return $this->wrong($validator->errors()->first());
        }
        $store = $this->store();
        if ($request->hasFile('meta_image')) {
            $store->meta_image = Helpers::update('store/', $store->getRawOriginal('meta_image'), 'png', $request->file('meta_image'));
        }
        DB::transaction(function () use ($store, $request) {
            foreach (['meta_title', 'meta_description'] as $field) {
                StoreWords::write($store, $field, ['en' => $request->input("{$field}_en"), 'ar' => $request->input("{$field}_ar")]);
            }
            $store->save();
        });

        return response()->json(['message' => __('panel.set_saved')]);
    }

    private function store(): Store
    {
        return Store::withoutGlobalScope('translate')->findOrFail(Helpers::get_store_id());
    }

    private function wrong(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 422);
    }
}
