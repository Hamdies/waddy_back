<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Support\StoreWords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** A store as customers see it: name, address, pictures, announcement and link. Saved by the store itself (RD-6) and by Waddy (AD-5). */
class StoreProfile
{
    public const PICTURE = 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048';
    public const PHONE = ['required', 'regex:/^[0-9\s\-\+\(\)]*$/', 'min:10', 'max:20'];

    /** What the form shows. */
    public static function texts(Store $store): array
    {
        return collect(['name', 'address', 'meta_title', 'meta_description'])->mapWithKeys(fn ($field) => [$field => StoreWords::written($store, $field)])->all();
    }

    /** Percent, or null for a store on a plan. */
    public static function commission(Store $store): ?float
    {
        return $store->store_business_model === 'commission' ? (float) ($store->comission ?? Helpers::get_business_settings('admin_commission', false)) : null;
    }

    /** @return string|null what is wrong, in words */
    public static function savePage(Store $store, Request $request): ?string
    {
        $validator = Validator::make($request->all(), [
            'name_en' => 'required_without:name_ar|nullable|string|max:191',
            'name_ar' => 'nullable|string|max:191',
            'address_en' => 'nullable|string|max:1000',
            'address_ar' => 'nullable|string|max:1000',
            'phone' => [...self::PHONE, "unique:stores,phone,$store->id"],
            'logo' => self::PICTURE,
            'cover_photo' => self::PICTURE,
        ], self::messages());
        if ($validator->fails()) {
            return $validator->errors()->first();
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

        return null;
    }

    public static function messages(): array
    {
        return ['name_en.*' => __('panel.shop_wrong_name'), 'phone.unique' => __('panel.shop_wrong_taken'), 'phone.*' => __('panel.shop_wrong_phone'), 'logo.*' => __('panel.picture_wrong'), 'cover_photo.*' => __('panel.picture_wrong')];
    }

    /** The title, text and picture of the store's link in search results and chats. */
    public static function saveLink(Store $store, Request $request): ?string
    {
        $validator = Validator::make($request->all(), [
            'meta_title_en' => 'nullable|string|max:100', 'meta_title_ar' => 'nullable|string|max:100',
            'meta_description_en' => 'nullable|string|max:1000', 'meta_description_ar' => 'nullable|string|max:1000',
            'meta_image' => self::PICTURE,
        ], ['meta_image.*' => __('panel.picture_wrong')]);
        if ($validator->fails()) {
            return $validator->errors()->first();
        }
        if ($request->hasFile('meta_image')) {
            $store->meta_image = Helpers::update('store/', $store->getRawOriginal('meta_image'), 'png', $request->file('meta_image'));
        }
        DB::transaction(function () use ($store, $request) {
            foreach (['meta_title', 'meta_description'] as $field) {
                StoreWords::write($store, $field, ['en' => $request->input("{$field}_en"), 'ar' => $request->input("{$field}_ar")]);
            }
            $store->save();
        });

        return null;
    }
}
