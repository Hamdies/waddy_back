<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Models\TempProduct;
use Illuminate\Support\Facades\DB;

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
        $on = (bool) Helpers::get_mail_status('product_approval');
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
}
