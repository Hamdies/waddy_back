<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Models\StoreConfig;

/** RD-6: the settings of "Orders and delivery": which ones this store has, and the rules for changing them. */
class StoreSettings
{
    /** Switch => column of the store's extra settings instead of the store itself. */
    private const IN_CONFIG = ['halal_tag_status', 'extra_packaging_status'];

    /** On/off settings by group, only those this store has. */
    public static function switches(Store $store): array
    {
        $type = $store->module?->module_type;
        $has = fn (string $key) => (bool) config("module.$type.$key");
        $on = fn (string $key) => (string) Helpers::get_business_settings($key, false) === '1';

        return array_filter(array_map(fn ($group) => array_keys(array_filter($group)), [
            'ways' => [
                'delivery' => true,
                'take_away' => true,
                'schedule_order' => Helpers::schedule_order(),
                'prescription_order' => $type === 'pharmacy' && $on('prescription_order_status'),
            ],
            'food' => [
                'veg' => $has('veg_non_veg') && $on('toggle_veg_non_veg'),
                'non_veg' => $has('veg_non_veg') && $on('toggle_veg_non_veg'),
                'cutlery' => $has('cutlery'),
                'halal_tag_status' => $has('halal'),
            ],
            'charges' => ['free_delivery' => (bool) $store->sub_self_delivery],
            'packaging' => ['extra_packaging_status' => self::packaging($store)],
        ]));
    }

    /** The settings that are saved together, each a small form of its own. */
    public static function shown(Store $store): array
    {
        return array_keys(array_filter([
            'min_order' => true,
            'delivery_time' => true,
            'prepare_first' => (bool) config("module.{$store->module?->module_type}.order_place_to_schedule_interval"),
            'charges' => (bool) $store->sub_self_delivery,
            'packaging' => self::packaging($store),
            'low_stock' => $store->module?->module_type !== 'food',
            'tax_number' => true,
        ]));
    }

    private static function packaging(Store $store): bool
    {
        $offered = Helpers::get_business_settings('extra_packaging_data');
        $offered = is_string($offered) ? json_decode($offered, true) : $offered;

        return (string) ($offered[$store->module?->module_type] ?? '') === '1';
    }

    /** @return string|null why not (a key of lang/panel.php) */
    public static function turn(Store $store, string $switch, bool $on): ?string
    {
        $other = ['delivery' => 'take_away', 'take_away' => 'delivery', 'veg' => 'non_veg', 'non_veg' => 'veg'][$switch] ?? null;
        if (!$on && $other && !$store->getRawOriginal($other)) {
            return in_array($switch, ['veg', 'non_veg'], true) ? 'set_wrong_food' : 'set_wrong_ways';
        }
        if ($switch === 'free_delivery' && $on && ($store->store_business_model === 'unsubscribed' || ($store->store_business_model === 'subscription' && !$store->store_sub?->self_delivery))) {
            return 'set_wrong_plan';
        }
        if (in_array($switch, self::IN_CONFIG, true)) {
            self::config($store, [$switch => (int) $on]);
        } else {
            $store->forceFill([$switch => (int) $on])->save();
        }

        return null;
    }

    public static function rules(string $part): array
    {
        $money = 'numeric|min:0|max:999999';

        return [
            'min_order' => ['minimum_order' => "nullable|$money"],
            'delivery_time' => ['from' => 'required|integer|min:1|max:999', 'to' => 'required|integer|gte:from|max:999', 'unit' => 'required|in:min,hours,days'],
            'prepare_first' => ['order_place_to_schedule_interval' => 'nullable|integer|min:0|max:10000'],
            'charges' => ['minimum_shipping_charge' => "nullable|$money", 'per_km_shipping_charge' => "nullable|$money", 'maximum_shipping_charge' => "nullable|$money"],
            'packaging' => ['extra_packaging_amount' => "nullable|$money"],
            'low_stock' => ['minimum_stock_for_warning' => 'nullable|integer|min:0|max:1000000'],
            'tax_number' => ['gst_on' => 'nullable|boolean', 'gst' => 'required_if:gst_on,1|nullable|string|max:100'],
        ][$part];
    }

    /** @return string|null why not */
    public static function save(Store $store, string $part, array $data): ?string
    {
        if ($part === 'charges' && ($data['maximum_shipping_charge'] ?? 0) > 0 && $data['maximum_shipping_charge'] < ($data['minimum_shipping_charge'] ?? 0)) {
            return 'set_wrong_charges';
        }
        match ($part) {
            'delivery_time' => $store->forceFill(['delivery_time' => "{$data['from']}-{$data['to']} {$data['unit']}"])->save(),
            'tax_number' => $store->forceFill(['gst' => json_encode(['status' => ($data['gst_on'] ?? 0) ? '1' : null, 'code' => $data['gst'] ?? null])])->save(),
            'packaging', 'low_stock' => self::config($store, array_map(fn ($value) => $value ?? 0, $data)),
            default => $store->forceFill(array_map(fn ($value) => $value ?? 0, $data))->save(),
        };

        return null;
    }

    private static function config(Store $store, array $values): void
    {
        StoreConfig::firstOrNew(['store_id' => $store->id])->forceFill($values)->save();
    }

    /** "30-40 min" as its parts. @return array{string, string, string} */
    public static function deliveryTime(Store $store): array
    {
        return preg_match('/^\s*(\d+)\s*-\s*(\d+)\s*([a-z]*)/i', (string) $store->delivery_time, $part)
            ? [$part[1], $part[2], in_array($part[3], ['hours', 'days'], true) ? $part[3] : 'min'] : ['', '', 'min'];
    }
}
