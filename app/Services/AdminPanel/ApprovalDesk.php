<?php

namespace App\Services\AdminPanel;

use App\Models\AddOn;
use App\Models\Category;
use App\Models\Item;
use App\Models\TempProduct;
use App\Models\Unit;
use App\Scopes\StoreScope;
use App\Services\ItemApproval;
use App\Services\StoreOrderBoard;
use App\Services\StoreProductForm;
use App\Support\StoreWords;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

/** New products and changes that wait for Waddy (AD-5): what it is now beside what the store wants. */
class ApprovalDesk
{
    public const PER_PAGE = 30;
    public const REASONS = ['photo', 'text', 'price', 'category', 'forbidden'];

    /** People of one zone see that zone (ZoneScope). */
    public static function waiting(string $show = 'waiting'): Builder
    {
        return TempProduct::withoutGlobalScope(StoreScope::class)->where('is_rejected', $show === 'refused' ? 1 : 0)->whereHas('store')->whereHas('item');
    }

    public static function page(string $show, string $typed, ?int $store): LengthAwarePaginator
    {
        $like = '%' . addcslashes($typed, '%_\\') . '%';

        return self::waiting($show)->with(['store', 'item'])->when($store, fn ($q) => $q->where('store_id', $store))
            ->when($typed !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhereHas('translations', fn ($q) => $q->withoutGlobalScopes()->where('key', 'name')->where('value', 'like', $like))->orWhereHas('store', fn ($q) => $q->where('name', 'like', $like))))
            ->orderBy('updated_at', $show === 'refused' ? 'desc' : 'asc')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * What to show of one: for a new product all it has, for a change only what differs.
     *
     * @return array{new: bool, rows: list<array{0: string, 1: ?string, 2: ?string}>, photos: array{0: string[], 1: string[]}, photosDiffer: bool}
     */
    public static function detail(TempProduct $copy): array
    {
        $full = fn (string $model, int $id) => $model::withoutGlobalScope(StoreScope::class)->withoutGlobalScope('translate')->with('translations')->findOrFail($id);
        $item = $full(Item::class, $copy->item_id);
        $form = new StoreProductForm($copy->store);
        [$now, $wanted] = [$form->start($item), $form->start($full(TempProduct::class, $copy->id))];
        $new = !$item->is_approved;
        [$before, $after] = [self::words($form, $now), self::words($form, $wanted)];
        $rows = [];
        foreach ($after as $label => $value) {
            $was = $before[$label] ?? '';
            if ($new ? $value !== '' : $value !== $was) {
                $rows[] = [$label, $new ? null : $was, $value];
            }
        }
        $photos = array_map(fn ($of) => array_values(array_filter([$of['image'], ...array_column($of['images'], 'url')])), [$now, $wanted]);

        return ['new' => $new, 'rows' => $rows, 'photos' => $photos, 'photosDiffer' => $new ? (bool) $photos[1] : $photos[0] !== $photos[1]];
    }

    /** @return array<string, string> every field of the product form in words */
    private static function words(StoreProductForm $form, array $of): array
    {
        $comma = __('panel.comma');
        $money = StoreOrderBoard::exact(...);
        $language = fn (string $code) => Lang::has("panel.language_$code") ? __("panel.language_$code") : $code;
        $category = $of['category_id'] ? Category::with('parent')->find($of['category_id']) : null;
        $words = [__('panel.add_name') => $of['name']];
        foreach ($of['names'] as $code => $name) {
            $words[__('panel.add_name_in', ['language' => $language($code)])] = $name;
        }
        $words[__('panel.add_category')] = $category ? collect([$category->parent?->name, $category->name])->filter()->join(' › ') : '';
        $words[__('panel.product_price')] = $money($of['price']);
        $words[__('panel.form_discount')] = $of['discount'] ? ($of['discount_type'] === 'amount' ? $money($of['discount']) : "$of[discount]%") : '';
        if ($form->has('stock')) {
            $words[__('panel.add_stock')] = number_format($of['stock']);
        }
        $words[__('panel.form_choices')] = implode($comma, array_map(fn ($one) => "$one[type] " . $money($one['price']) . ($form->has('stock') ? ' (' . __('panel.product_left', ['count' => $one['stock']]) . ')' : ''), $of['variants']));
        foreach ($of['options'] as $option) {
            $words[$option['name']] = implode($comma, array_map(fn ($value) => ($value['label'] ?? '') . ((float) ($value['optionPrice'] ?? 0) ? ' + ' . $money((float) $value['optionPrice']) : ''), $option['values']))
                . ' · ' . __(($option['type'] ?? '') === 'multi' ? 'panel.form_option_many' : 'panel.form_option_one') . (($option['required'] ?? '') === 'on' ? ' · ' . __('panel.form_option_must') : '');
        }
        $words[__('panel.form_addons')] = $of['addons'] ? AddOn::withoutGlobalScope(StoreScope::class)->whereIn('id', $of['addons'])->get()->pluck('name')->join($comma) : '';
        $words[__('panel.add_description')] = $of['description'];
        foreach ($of['descriptions'] as $code => $text) {
            $words[__('panel.form_description_in', ['language' => $language($code)])] = $text;
        }
        $words[__('panel.add_unit')] = $of['unit_id'] ? (string) Unit::find($of['unit_id'])?->unit : '';
        $words[__('panel.add_max')] = (string) $of['max'];
        $words[__('panel.form_hours')] = "$of[from]-$of[to]" === '00:00-23:59' ? '' : StoreWords::hours(['from' => $of['from'], 'to' => $of['to']]);
        $words[__('panel.form_generic')] = (string) $of['generic_name'];
        foreach (['nutritions', 'allergies', 'tags'] as $list) {
            $words[__("panel.form_$list")] = implode($comma, $of[$list]);
        }
        $words[__('panel.add_taxes')] = $of['taxes'] ? DB::table('taxes')->whereIn('id', $of['taxes'])->orderBy('id')->pluck('name')->join($comma) : '';
        $ticks = array_filter($form->ticks(), fn ($tick) => $of[$tick]);
        $words[__('panel.form_also')] = implode($comma, [...($of['veg'] && $form->has('veg_non_veg') ? [__('panel.add_veg')] : []), ...array_map(fn ($tick) => __("panel.form_$tick"), $ticks)]);

        return array_map(fn ($value) => trim((string) $value), $words);
    }

    /**
     * Answers those that still wait and are in the person's zone; each store hears of its own once.
     *
     * @param  int[]  $ids
     * @return array{0: int, 1: ?string} how many, and the name of the last
     */
    public static function decide(array $ids, bool $yes, string $why): array
    {
        $done = [];
        foreach (self::waiting()->whereIntegerInRaw('id', $ids)->pluck('id') as $id) {
            if (!$yes) {
                $copy = TempProduct::withoutGlobalScope(StoreScope::class)->find($id);
                ItemApproval::refuse($id, $why) && $done[$copy->store_id][] = $copy;
            } elseif ($item = ItemApproval::approve($id, count($ids) === 1)) {
                $done[$item->store_id][] = $item;
            }
        }
        if ($yes && count($ids) > 1) {
            foreach ($done as $items) {
                $item = Item::withoutGlobalScope(StoreScope::class)->find(end($items)->id);
                ItemApproval::tell($item, true, $item->id, count($items));
            }
        }
        $all = array_merge(...array_values($done));

        return [count($all), $all ? end($all)->name : null];
    }
}
