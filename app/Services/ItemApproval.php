<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Mail\VendorProductMail;
use App\Models\Item;
use App\Models\TempProduct;
use App\Scopes\StoreScope;
use App\Support\ActingStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Which changes to products wait for Waddy's approval, and the copy (temp_products) the admin approves. */
class ItemApproval
{
    /** Approving the copy replaces all of these on the product. */
    public const COLUMNS = ['name', 'description', 'image', 'images', 'store_id', 'module_id', 'unit_id', 'category_id', 'category_ids',
        'slug', 'variations', 'food_variations', 'add_ons', 'attributes', 'choice_options', 'price', 'tax', 'tax_type', 'discount', 'discount_type',
        'veg', 'recommended', 'organic', 'is_halal', 'status', 'stock', 'maximum_cart_quantity', 'available_time_starts', 'available_time_ends'];

    private const LISTS = ['tag_ids' => ['item_tag', 'tag_id'], 'nutrition_ids' => ['item_nutrition', 'nutrition_id'],
        'allergy_ids' => ['allergy_item', 'allergy_id'], 'generic_ids' => ['item_generic_names', 'generic_name_id']];

    /** @return array{new: bool, anything: bool, price: bool, variation: bool} */
    public static function rules(): array
    {
        $rules = json_decode(DB::table('business_settings')->where('key', 'product_approval_datas')->value('value') ?? '', true) ?: [];
        $on = !ActingStore::on() && Helpers::get_mail_status('product_approval');
        $rule = fn (string $key) => $on && (int) ($rules[$key] ?? 0) === 1;

        return ['new' => $rule('Add_new_product'), 'anything' => $rule('Update_anything_in_product_details'),
            'price' => $rule('Update_product_price'), 'variation' => $rule('Update_product_variation')];
    }

    /**
     * Puts the product as the store wants it in the list the admin approves.
     *
     * @param  array  $only  columns that changed, when other changes that already wait must stay
     */
    public static function waitingCopy(object $wanted, array $only = self::COLUMNS): int
    {
        $values = ['is_rejected' => 0, 'updated_at' => now()];
        foreach (self::COLUMNS as $column) {
            $values[$column] = $wanted->$column ?? null;
        }
        foreach (self::LISTS as $column => [$table, $key]) {
            $values[$column] = DB::table($table)->where('item_id', $wanted->id)->pluck($key)->toJson();
        }
        $copy = DB::table('temp_products')->where('item_id', $wanted->id)->where('store_id', $wanted->store_id)->value('id');
        if ($copy) {
            DB::table('temp_products')->where('id', $copy)->update(array_diff_key($values, array_flip(array_diff(self::COLUMNS, $only))));

            return $copy;
        }
        $copy = DB::table('temp_products')->insertGetId($values + ['item_id' => $wanted->id, 'created_at' => now()]);
        $again = function (string $table, array $where, array $as) {
            $rows = DB::table($table)->where($where)->get()->map(fn ($row) => array_merge(array_diff_key((array) $row, ['id' => 1]), $as));
            DB::table($table)->insert($rows->all());
        };
        $again('translations', ['translationable_type' => Item::class, 'translationable_id' => $wanted->id], ['translationable_type' => TempProduct::class, 'translationable_id' => $copy]);
        $again('taxables', ['taxable_type' => Item::class, 'taxable_id' => $wanted->id], ['taxable_type' => TempProduct::class, 'taxable_id' => $copy]);
        $again('pharmacy_item_details', ['item_id' => $wanted->id], ['item_id' => null, 'temp_product_id' => $copy]);
        $again('ecommerce_item_details', ['item_id' => $wanted->id], ['item_id' => null, 'temp_product_id' => $copy]);
        if ($wanted->image) {
            $again('storages', ['data_type' => Item::class, 'data_id' => (string) $wanted->id, 'key' => 'image'], ['data_type' => TempProduct::class, 'data_id' => (string) $copy]);
        }

        return $copy;
    }

    // ------------------------------------------------------------ Waddy's answer

    /** What approving puts on the product, besides its texts, words and taxes. */
    private const APPLIED = ['name', 'description', 'image', 'images', 'store_id', 'module_id', 'unit_id', 'category_id', 'category_ids', 'choice_options', 'food_variations', 'variations',
        'add_ons', 'attributes', 'price', 'discount', 'discount_type', 'available_time_starts', 'available_time_ends', 'maximum_cart_quantity', 'veg', 'organic', 'is_halal', 'stock'];

    /**
     * @param  bool  $tell  false when one message for many follows
     * @return ?Item the product as it is now; null when somebody answered before
     */
    public static function approve(int $id, bool $tell = true): ?Item
    {
        $old = [];
        $item = DB::transaction(function () use ($id, &$old) {
            $copy = self::waiting($id);
            if (!$copy) {
                return null;
            }
            $item = Item::withoutGlobalScope(StoreScope::class)->withoutGlobalScope('translate')->lockForUpdate()->findOrFail($copy->item_id);
            $old = self::files($item);
            foreach (self::APPLIED as $column) {
                // The texts as they are saved: the models answer in the language of whoever approves.
                $item->$column = in_array($column, ['name', 'description', 'image'], true) ? $copy->getRawOriginal($column) : $copy->$column;
            }
            $item->is_ramadan_featured = $copy->is_ramadan_featured ?? $item->is_ramadan_featured;
            $item->is_approved = 1;
            $item->save();
            foreach (['tags' => 'tag_ids', 'nutritions' => 'nutrition_ids', 'allergies' => 'allergy_ids', 'generic' => 'generic_ids'] as $words => $column) {
                $item->$words()->sync(json_decode($copy->$column ?? '[]', true) ?: []);
            }
            foreach (['pharmacy', 'ecommerce'] as $type) {
                if ($item->module->module_type === $type && DB::table("{$type}_item_details")->where('temp_product_id', $copy->id)->exists()) {
                    DB::table("{$type}_item_details")->where('item_id', $item->id)->delete();
                    DB::table("{$type}_item_details")->where('temp_product_id', $copy->id)->update(['item_id' => $item->id, 'temp_product_id' => null]);
                }
            }
            if (Helpers::getTaxSystemType(false)['productWiseTax']) {
                DB::table('taxables')->where(['taxable_type' => Item::class, 'taxable_id' => $item->id])->delete();
                DB::table('taxables')->where(['taxable_type' => TempProduct::class, 'taxable_id' => $copy->id])->update(['taxable_type' => Item::class, 'taxable_id' => $item->id]);
            }
            DB::table('translations')->where(['translationable_type' => Item::class, 'translationable_id' => $item->id])->delete();
            DB::table('translations')->where(['translationable_type' => TempProduct::class, 'translationable_id' => $copy->id])->update(['translationable_type' => Item::class, 'translationable_id' => $item->id]);
            $copy->delete();
            // A linked product takes the store's price and stock; its texts and photos stay the catalogue's.
            app(CatalogService::class)->reassertContent($item->id);

            return $item;
        });
        if ($item) {
            foreach (array_diff($old, self::files($item->fresh())) as $file) {
                Helpers::deleteProductImageIfUnreferenced($file);
            }
            $tell && self::tell($item, true, $item->id);
        }

        return $item;
    }

    /** The store reads why. @return bool false when somebody answered before */
    public static function refuse(int $id, string $why): bool
    {
        $copy = DB::transaction(function () use ($id, $why) {
            $copy = self::waiting($id);
            $copy?->forceFill(['is_rejected' => 1, 'note' => $why])->save();

            return $copy;
        });
        if ($copy) {
            self::tell($copy, false);
        }

        return (bool) $copy;
    }

    private static function waiting(int $id): ?TempProduct
    {
        return TempProduct::withoutGlobalScope(StoreScope::class)->withoutGlobalScope('translate')->where('is_rejected', 0)->lockForUpdate()->find($id);
    }

    /** @return string[] */
    private static function files(?Item $item): array
    {
        $names = array_map(fn ($picture) => is_array($picture) ? ($picture['img'] ?? null) : $picture, is_array($item?->images) ? $item->images : []);

        return array_values(array_filter([$item?->getRawOriginal('image'), ...$names]));
    }

    /** @param  int  $many  how many products of the store this is about */
    public static function tell(Item|TempProduct $about, bool $yes, ?int $item = null, int $many = 1): void
    {
        $store = $about->store;
        [$setting, $word] = $yes ? ['store_product_approve', 'approved'] : ['store_product_reject', 'refused'];
        rescue(function () use ($store, $about, $yes, $item, $many, $setting, $word) {
            if (!$store) {
                return;
            }
            if (Helpers::getNotificationStatusData('store', $setting, 'push_notification_status', $store->id)) {
                $many > 1 ? StoreNews::say($store, $word, "{$word}_many", ['count' => $many]) : StoreNews::say($store, $word, $word, ['name' => $about->name], $item);
                if ($token = $store->vendor?->firebase_token) {
                    $data = ['title' => translate($yes ? 'product_approved' : 'product_rejected'),
                        'description' => translate($yes ? 'Product_Request_Has_Been_Approved_By_Admin' : 'Product_Request_Has_Been_Rejected_By_Admin'),
                        'order_id' => '', 'image' => '', 'type' => $yes ? 'product_approve' : 'product_rejected', 'order_status' => ''];
                    Helpers::send_push_notif_to_device($token, $data);
                    DB::table('user_notifications')->insert(['data' => json_encode($data), 'vendor_id' => $store->vendor_id, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            if (config('mail.status') && Helpers::get_mail_status($yes ? 'product_approve_mail_status_store' : 'product_deny_mail_status_store') == '1'
                && Helpers::getNotificationStatusData('store', $setting, 'mail_status', $store->id)) {
                Mail::to($store->vendor?->email)->send(new VendorProductMail($store->name, $yes ? 'approved' : 'denied'));
            }
        });
    }
}
