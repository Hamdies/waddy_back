<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Vendor\ItemController;
use App\Http\Controllers\Vendor\MenuController;
use App\Models\Allergy;
use App\Models\GenericName;
use App\Models\Item;
use App\Models\Nutrition;
use App\Models\Store;
use App\Models\Tag;
use App\Models\TempProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The full product form (RD-7): what it starts with, and what was typed put
 * into the fields ItemController saves, so its limits and approval rules hold.
 */
class StoreProductForm
{
    public const MAX_PICTURES = 8;
    public const MAX_VARIANTS = 200;

    /** Yes or no, and the kinds of store that have it (config/module.php; prescription is the pharmacy's). */
    private const TICKS = ['organic' => 'organic', 'is_halal' => 'halal', 'is_ramadan_featured' => 'halal', 'basic' => 'basic', 'is_prescription_required' => 'basic'];

    public function __construct(private Store $store)
    {
    }

    public function has(string $what): bool
    {
        return (bool) config("module.{$this->store->module->module_type}.$what");
    }

    /** @return string[] the ticks this kind of store shows */
    public function ticks(): array
    {
        return array_keys(array_filter(self::TICKS, $this->has(...)));
    }

    /** What the form shows for a product, a copy that waits for approval, or a product of the gallery. */
    public function start(Item|TempProduct|null $product, bool $fromGallery = false): array
    {
        $here = app()->getLocale();
        $texts = collect($product?->getRelationValue('translations'))->groupBy('locale')->map(fn ($rows) => $rows->pluck('value', 'key'));
        $raw = fn (string $key) => (string) $product?->getRawOriginal($key);
        $waiting = $product instanceof TempProduct;
        $list = fn (string $column) => json_decode($product?->$column ?? '[]', true) ?: [];
        $words = fn (string $model, string $word, string $ids, string $relation) => match (true) {
            !$product => [],
            $waiting => $model::whereIn('id', $list($ids))->pluck($word)->all(),
            default => $product->$relation->pluck($word)->all(),
        };
        $pharmacy = $product?->pharmacy_item_details;

        return [
            'name' => $texts[$here]['name'] ?? $raw('name'),
            'names' => $texts->map(fn ($text) => $text['name'] ?? '')->except($here)->all(),
            'description' => self::plain($texts[$here]['description'] ?? $raw('description')),
            'descriptions' => $texts->map(fn ($text) => self::plain($text['description'] ?? ''))->except($here)->all(),
            'category_id' => $product?->category_id,
            // Another store's price is not this store's.
            'price' => $product && !$fromGallery ? (float) $product->price : null,
            'discount' => $product && !$fromGallery && $product->discount > 0 ? (float) $product->discount : null,
            'discount_type' => $product?->discount_type === 'amount' && !$fromGallery ? 'amount' : 'percent',
            'stock' => $product && !$fromGallery ? (int) $product->stock : null,
            'max' => $product?->maximum_cart_quantity ?: null,
            'barcode' => $product && !$fromGallery ? DB::table('items')->where('id', $waiting ? $product->item_id : $product->id)->value('barcode') : null,
            'unit_id' => $product?->unit_id,
            'veg' => (int) $product?->veg,
            'from' => substr($product?->available_time_starts ?: '00:00:00', 0, 5),
            'to' => substr($product?->available_time_ends ?: '23:59:59', 0, 5),
            'organic' => (bool) $product?->organic, 'is_halal' => (bool) $product?->is_halal, 'is_ramadan_featured' => (bool) $product?->is_ramadan_featured,
            'basic' => (bool) $pharmacy?->is_basic, 'is_prescription_required' => (bool) $pharmacy?->is_prescription_required,
            'condition_id' => $pharmacy?->common_condition_id,
            'brand_id' => $product?->ecommerce_item_details?->brand_id,
            'tags' => $words(Tag::class, 'tag', 'tag_ids', 'tags'),
            'nutritions' => $words(Nutrition::class, 'nutrition', 'nutrition_ids', 'nutritions'),
            'allergies' => $words(Allergy::class, 'allergy', 'allergy_ids', 'allergies'),
            'generic_name' => $words(GenericName::class, 'generic_name', 'generic_ids', 'generic')[0] ?? null,
            'addons' => $fromGallery ? [] : array_map(intval(...), $list('add_ons')),
            'taxes' => $product ? $product->taxVats()->pluck('tax_id')->map(intval(...))->all() : [],
            // Old food choices had a price of their own and cannot be read any more.
            'options' => array_values(array_filter($list('food_variations'), fn ($option) => isset($option['values'], $option['name']))),
            'choices' => $this->choices($list('attributes'), $list('choice_options'), array_column($list('variations'), 'type')),
            'variants' => array_map(fn ($one) => ['type' => self::key((string) $one['type']), 'price' => $fromGallery ? null : (float) ($one['price'] ?? 0), 'stock' => $fromGallery ? null : (int) ($one['stock'] ?? 0)], $list('variations')),
            'image' => $product && !in_array($raw('image'), StoreMenuService::NO_PHOTO, true) ? $product->image_full_url : null,
            'images' => self::pictures($product),
        ];
    }

    /**
     * Files can bring sizes whose kinds are missing or do not fit them. Those are shown as one list,
     * because the form would drop every size it cannot build from the kinds.
     *
     * @return array<array{id: int, options: string[]}>
     */
    private function choices(array $attributes, array $choices, array $types): array
    {
        $names = DB::table('attributes')->orderBy('id')->pluck('name', 'id');
        $known = $names->map(fn () => true);

        $found = array_values(array_filter(array_map(fn ($choice, $at) => [
            'id' => (int) ($attributes[$at] ?? str_replace('choice_', '', $choice['name'] ?? '')),
            'options' => array_values(array_filter(array_map(trim(...), $choice['options'] ?? []), fn ($option) => $option !== '')),
        ], $choices, array_keys($choices)), fn ($choice) => isset($known[$choice['id']]) && $choice['options']));
        $types = array_map(fn ($type) => self::key((string) $type), $types);
        if (!$types || $names->isEmpty() || $found && !array_diff($types, self::types($found))) {
            return $found;
        }

        return [['id' => $found[0]['id'] ?? $names->search(fn ($name) => strcasecmp($name, 'size') === 0) ?: $names->keys()->first(), 'options' => array_values(array_unique($types))]];
    }

    /** @return array<array{name: string, url: string}> */
    public static function pictures(Item|TempProduct|null $product): array
    {
        return array_values(array_map(function ($picture) {
            $picture = is_array($picture) ? $picture : ['img' => $picture];

            return ['name' => $picture['img'], 'url' => Helpers::get_full_url('product', $picture['img'], $picture['storage'] ?? 'public')];
        }, is_array($product?->images) ? $product->images : []));
    }

    /** Older descriptions were written with a text editor and hold HTML. */
    public static function plain(?string $text): string
    {
        $text = preg_replace(['/\s*<br\s*\/?>\s*/i', '/\s*<\/(p|div|li|h\d)>\s*/i'], "\n", (string) $text);

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * What is wrong with the sizes or the options, as a text key; null when all is well.
     *
     * @param  array  $in  the form's fields
     */
    public static function refusal(array $in): ?array
    {
        $off = (float) ($in['discount'] ?? 0);
        $amount = ($in['discount_type'] ?? '') === 'amount';
        if (!$amount && $off >= 100) {
            return ['discount', 'add_discount_wrong'];
        }
        $prices = [];
        if ($in['choices']) {
            $wanted = 1;
            foreach ($in['choices'] as $choice) {
                $keys = array_map(self::key(...), $choice['options']);
                if (!$keys || in_array('', $keys, true) || preg_match('/[,|]/u', implode('', $keys))) {
                    return ['choices', 'form_choice_empty'];
                }
                if (count(array_unique($keys)) < count($keys)) {
                    return ['choices', 'form_choice_twice'];
                }
                $wanted *= count($keys);
            }
            if (count(array_unique(array_column($in['choices'], 'id'))) < count($in['choices'])) {
                return ['choices', 'form_choice_twice'];
            }
            if ($wanted > self::MAX_VARIANTS) {
                return ['choices', 'form_choice_many'];
            }
            $prices = self::byType($in['variants']);
            if (count($prices) !== $wanted || array_diff(self::types($in['choices']), array_keys($prices))) {
                return ['choices', 'form_choice_prices'];
            }
            $prices = array_column($prices, 'price');
        }
        $lowest = $prices ? min($prices) : (float) ($in['price'] ?? 0);
        if ($lowest <= 0) {
            return [$prices ? 'choices' : 'price', $prices ? 'form_choice_prices' : 'add_price_wrong'];
        }
        if ($amount && $off > 0 && $off >= $lowest) {
            return ['discount', 'form_discount_big'];
        }
        foreach ($in['options'] as $option) {
            $count = count($option['values']);
            if (count(array_unique(array_map(fn ($value) => mb_strtolower(trim($value['label'])), $option['values']))) < $count) {
                return ['options', 'form_option_twice'];
            }
            if ($option['type'] === 'multi' && ((int) ($option['max'] ?? 0) > $count || ($option['max'] ?? null) && ($option['min'] ?? 0) > $option['max'] || (int) ($option['min'] ?? 0) > $count)) {
                return ['options', 'form_option_counts'];
            }
        }

        return null;
    }

    private static function key(string $option): string
    {
        return preg_replace('/\s+/u', '', $option);
    }

    /** Every combination, named as ItemController names it. */
    private static function types(array $choices): array
    {
        return array_map(fn ($one) => implode('-', $one), Helpers::combinations(array_map(fn ($choice) => array_map(self::key(...), $choice['options']), $choices)));
    }

    private static function byType(array $variants): array
    {
        return array_column(array_map(fn ($one) => ['type' => self::key($one['type'])] + $one, $variants), null, 'type');
    }

    /**
     * @param  array  $in  the checked fields
     * @param  Item|null  $item  the product that changes; null for a new one
     * @param  Item|TempProduct|null  $was  what the form started with
     * @return array{id: int, waiting: bool, managed: bool}|array{errors: array}
     */
    public function save(array $in, Request $request, ?Item $item, Item|TempProduct|null $was, bool $fromGallery = false): array
    {
        $before = $was ? $this->start($was, $fromGallery) : null;
        $managed = $item?->catalog_product_id && !$fromGallery;
        $data = $this->old($in, $before, $was, (bool) $managed, $item);
        if ($fromGallery) {
            $data += ['product_gellary' => 1, 'item_id' => $was->id];
        } elseif ($was instanceof TempProduct) {
            $data['temp_product'] = 1;
        }
        $files = $managed ? [] : array_filter(['image' => $request->file('image'), 'item_images' => $request->file('item_images')]);
        $answer = $this->send($data, $files, $request, $item);
        if (isset($answer['errors'])) {
            return $answer;
        }

        $id = $item?->id ?? (int) $answer['id'];
        $waiting = isset($answer['product_approval']);
        DB::table('items')->where('id', $id)->update(['barcode' => StoreMenuService::barcodes($in['barcode'] ?? null)[0] ?? null]);
        if ($was instanceof TempProduct && !$waiting) {
            $was->delete(); // saved without a check, so nothing waits any more
        }
        if (!$managed) {
            $copy = $waiting ? DB::table('temp_products')->where('item_id', $id)->value('id') : null;
            $this->forgetEmptied($in, $waiting ? TempProduct::class : Item::class, $waiting ? $copy : $id);
        }

        return ['id' => $id, 'waiting' => $waiting, 'managed' => (bool) ($answer['content_managed'] ?? false)];
    }

    private function send(array $data, array $files, Request $request, ?Item $item): array
    {
        $old = Request::create($request->url(), 'POST', $data, [], $files);
        $old->setUserResolver($request->getUserResolver());
        $old->setLaravelSession($request->session());
        $controller = app(ItemController::class);

        return ($item ? $controller->update($old, $item->id) : $controller->store($old))->getData(true);
    }

    /** The fields as the long form had them. What this kind of store does not show stays as it was. */
    private function old(array $in, ?array $before, Item|TempProduct|null $was, bool $managed, ?Item $item): array
    {
        $here = app()->getLocale();
        $languages = [$here, ...MenuController::otherLanguages()];
        $kept = fn (string $field) => $before[$field] ?? null;

        $write = function (string $key, string $many) use ($in, $before, $was, $here, $languages, $managed) {
            $saved = collect($was?->getRelationValue('translations'))->where('key', $key)->pluck('value', 'locale');
            $raw = (string) $was?->getRawOriginal($key);
            $values = [];
            foreach ($languages as $code) {
                $typed = (string) ($code === $here ? $in[$key] ?? '' : $in[$many][$code] ?? '');
                $had = (string) ($code === $here ? $before[$key] ?? '' : $before[$many][$code] ?? '');
                // Untouched text keeps the layout it was saved with.
                $values[$code] = $managed || ($before && trim($typed) === trim($had)) ? (string) ($saved[$code] ?? ($code === $here ? $raw : '')) : trim($typed);
            }
            // The text without a language, for all others: it follows the language it was the same as.
            $like = $raw === '' || !isset($saved[$here]) ? $here : $saved->search($raw, true);
            $plain = $like === false ? $raw : ($values[$like] ?? $raw);

            return [$plain === '' && $key === 'name' ? $values[$here] : $plain, ...array_values($values)];
        };

        $data = ['lang' => ['default', ...$languages], 'name' => $write('name', 'names'), 'description' => $write('description', 'descriptions')];

        $category = $managed ? $was->category_id : (int) $in['category_id'];
        $path = $was ? json_decode($was->category_ids ?? '[]', true) ?: [] : [];
        if ($path && $category === (int) $was->category_id && $category === (int) (end($path)['id'] ?? 0)) {
            [$data['category_id'], $data['sub_category_id'], $data['sub_sub_category_id']] = array_pad(array_column($path, 'id'), 3, null);
        } else {
            $parent = (int) DB::table('categories')->where('id', $category)->value('parent_id');
            [$data['category_id'], $data['sub_category_id']] = $parent ? [(string) $parent, (string) $category] : [(string) $category, null];
        }

        $prices = self::byType($in['variants']);
        $data += [
            'price' => $in['choices'] ? min(array_filter(array_column($prices, 'price'), fn ($price) => $price > 0)) : $in['price'],
            'discount' => $in['discount'] ?? 0,
            'discount_type' => $in['discount_type'] ?? 'percent',
            'current_stock' => $in['choices'] ? array_sum(array_column($prices, 'stock')) : ($this->has('stock') ? (int) ($in['stock'] ?? 0) : (int) $item?->stock),
            'maximum_cart_quantity' => $in['max'] ?? null,
            'unit' => $this->has('unit') ? ($in['unit_id'] ?? null) : $kept('unit_id'),
            'veg' => $this->has('veg_non_veg') && config('toggle_veg_non_veg') ? (int) ($in['veg'] ?? 0) : (int) $kept('veg'),
            'available_time_starts' => ($this->has('item_available_time') ? $in['from'] ?? '00:00' : $kept('from') ?? '00:00') . ':00',
            'available_time_ends' => (($end = $this->has('item_available_time') ? $in['to'] ?? '23:59' : $kept('to') ?? '23:59') === '23:59') ? '23:59:59' : "$end:00",
            'tags' => implode(',', $in['tags']),
            'nutritions' => $this->has('nutrition') ? $in['nutritions'] : $kept('nutritions'),
            'allergies' => $this->has('allergy') ? $in['allergies'] : $kept('allergies'),
            'generic_name' => $this->has('generic_name') ? ($in['generic_name'] ?? null) : $kept('generic_name'),
            'condition_id' => $in['condition_id'] ?? null,
            'brand_id' => $in['brand_id'] ?? null,
            'tax_ids' => $in['taxes'] ?? $kept('taxes') ?? [],
            'removedImageKeys' => $managed ? '' : implode(',', $in['removed']),
        ];
        foreach (array_keys(self::TICKS) as $tick) {
            $data[$tick] = (int) (in_array($tick, $this->ticks(), true) ? $in[$tick] ?? 0 : $kept($tick) ?? 0);
        }
        if ($addons = $this->has('add_on') ? $in['addons'] : ($kept('addons') ?? [])) {
            $data['addon_ids'] = array_map(strval(...), $addons);
        }

        $names = DB::table('attributes')->pluck('name', 'id');
        foreach ($in['choices'] as $choice) {
            $data['attribute_id'][] = $data['choice_no'][] = (string) $choice['id'];
            $data['choice'][] = $names[$choice['id']];
            $data["choice_options_{$choice['id']}"] = [implode(',', array_map(trim(...), $choice['options']))];
        }
        foreach ($in['choices'] ? $prices : [] as $type => $one) {
            $field = str_replace('.', '_', $type);
            $data["price_$field"] = $one['price'];
            $data["stock_$field"] = (int) ($one['stock'] ?? 0);
        }
        foreach ($in['options'] as $option) {
            $many = $option['type'] === 'multi';
            $least = $many ? (int) ($option['min'] ?? 0) : 0;
            $data['options'][] = [
                'name' => trim($option['name']), 'type' => $many ? 'multi' : 'single', 'required' => $option['required'] ? 'on' : 'off',
                // Empty means as many as there are.
                'min' => $many && $option['required'] ? max(1, $least) : $least, 'max' => $many ? (int) (($option['max'] ?? 0) ?: count($option['values'])) : 0,
                'values' => array_map(fn ($value) => ['label' => trim($value['label']), 'optionPrice' => (string) ($value['price'] ?? 0)], $option['values']),
            ];
        }

        return $data;
    }

    /** A name or description that was cleared in another language. ItemController only writes. */
    private function forgetEmptied(array $in, string $model, ?int $id): void
    {
        foreach (MenuController::otherLanguages() as $code) {
            $empty = array_keys(array_filter(['name' => $in['names'][$code] ?? '', 'description' => $in['descriptions'][$code] ?? ''], fn ($text) => trim((string) $text) === ''));
            if ($id && $empty) {
                DB::table('translations')->where(['translationable_type' => $model, 'translationable_id' => $id, 'locale' => $code])->whereIn('key', $empty)->delete();
            }
        }
        if ($id && trim((string) ($in['description'] ?? '')) === '') {
            DB::table('translations')->where(['translationable_type' => $model, 'translationable_id' => $id, 'locale' => app()->getLocale(), 'key' => 'description'])->delete();
        }
    }
}
