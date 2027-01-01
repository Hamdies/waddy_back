<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\Models\DataSetting;
use App\Models\PriorityList;
use App\Models\Setting;

/**
 * Reads and writes the settings that are not a line of business_settings of their own:
 * [gateway, type, name, part] and [look, name, part] in addon_settings, [list, key, login_medium, part] in a JSON list,
 * [data, type] in data_settings, [order, list, type] in priority_lists, and [sms]: which SMS service is on.
 */
class SettingPlaces
{
    /** Null: nothing is kept there. */
    public static function read(array $at, string $key): ?string
    {
        $value = match ($at[0]) {
            'gateway' => self::gateway($at[1], $at[2])?->live_values[$at[3]] ?? null,
            'look' => json_decode((string) self::gateway('payment_config', $at[1])?->additional_data, true)[$at[2]] ?? null,
            'list' => collect(self::rows($at[1]))->firstWhere('login_medium', $at[2])[$at[3]] ?? null,
            'data' => DataSetting::withoutGlobalScopes()->where(['key' => $key, 'type' => $at[1]])->value('value'),
            'order' => self::order($at[1], $at[2]),
            'sms' => collect(ConnectionsBook::SMS)->first(fn ($name) => (self::gateway('sms_config', $name)?->live_values['status'] ?? 0) == 1, 'none'),
        };

        return $value === null ? null : (string) $value;
    }

    public static function write(array $at, string $key, string $value): void
    {
        match ($at[0]) {
            'gateway' => self::gatewayParts($at[1], $at[2], [$at[3] => $value]),
            'look' => self::look($at[1], [$at[2] => $value]),
            'list' => self::listPart($at[1], $at[2], $at[3], $value),
            'data' => DataSetting::withoutGlobalScopes()->updateOrInsert(['key' => $key, 'type' => $at[1]], ['value' => $value]),
            'order' => self::setOrder($at[1], $at[2], $value),
            'sms' => self::sms($value),
        };
    }

    /** A list with the usual order ignores everything else that is saved for it. */
    private static function order(string $list, string $type): ?string
    {
        $usual = (BusinessSetting::withoutGlobalScopes()->where('key', "{$list}_default_status")->value('value') ?? '1') == '1';
        if ($usual && ($type === 'general' || !ListsBook::hasOrder($list))) {
            return null;
        }

        return PriorityList::where(['name' => "{$list}_sort_by_$type", 'type' => $type])->value('value');
    }

    private static function setOrder(string $list, string $type, string $value): void
    {
        if (!ListsBook::hasOrder($list) && self::order($list, $type) === null) {
            PriorityList::where('name', 'like', "{$list}_sort_by_%")->delete(); // left from before, and not shown on the page
        }
        if ($value !== 'usual') {
            PriorityList::updateOrCreate(['name' => "{$list}_sort_by_$type", 'type' => $type], ['value' => $value]);
        }
        if ($type === 'general') {
            Helpers::businessUpdateOrInsert(['key' => "{$list}_default_status"], ['value' => $value === 'usual' ? '1' : '0']);
        } elseif (!ListsBook::hasOrder($list)) {
            $others = PriorityList::where('name', 'like', "{$list}_sort_by_%")->where('type', '!=', 'general')->where('value', '!=', 'none');
            Helpers::businessUpdateOrInsert(['key' => "{$list}_default_status"], ['value' => $others->exists() ? '0' : '1']);
        }
    }

    private static function gateway(string $type, string $name): ?Setting
    {
        return Setting::where(['settings_type' => $type, 'key_name' => $name])->first();
    }

    /** Both sets of values hold the same: the keys on the page belong to the mode that is chosen. */
    private static function gatewayParts(string $type, string $name, array $parts): void
    {
        $row = self::gateway($type, $name) ?? new Setting(['settings_type' => $type, 'key_name' => $name, 'mode' => 'test', 'is_active' => 0]);
        $values = $parts + ($row->live_values ?: []) + ['gateway' => $name, 'mode' => $row->mode, 'status' => '0'];
        $row->live_values = $values;
        $row->test_values = $values;
        $row->mode = $values['mode'];
        $row->is_active = (int) $values['status'];
        $row->save();
    }

    private static function look(string $name, array $parts): void
    {
        $row = self::gateway('payment_config', $name) ?? new Setting(['settings_type' => 'payment_config', 'key_name' => $name, 'mode' => 'test', 'is_active' => 0, 'live_values' => [], 'test_values' => []]);
        if (isset($parts['gateway_image'])) {
            $parts['storage'] = Helpers::getDisk();
        }
        $row->additional_data = json_encode($parts + (json_decode((string) $row->additional_data, true) ?: []) + ['gateway_title' => '', 'gateway_image' => '', 'storage' => 'public']);
        $row->save();
    }

    /** One service sends the codes, the others are off. Their keys stay for later. */
    private static function sms(string $chosen): void
    {
        foreach (ConnectionsBook::SMS as $name) {
            if ($name === $chosen || self::gateway('sms_config', $name)) {
                self::gatewayParts('sms_config', $name, ['status' => $name === $chosen ? '1' : '0', 'mode' => 'live']);
            }
        }
    }

    private static function rows(string $key): array
    {
        return array_values(array_filter((array) json_decode((string) BusinessSetting::withoutGlobalScopes()->where('key', $key)->value('value'), true), 'is_array'));
    }

    private static function listPart(string $key, string $who, string $part, string $value): void
    {
        $rows = self::rows($key);
        $place = array_search($who, array_column($rows, 'login_medium'), true);
        $rows[$place === false ? count($rows) : $place] = [$part => $value] + ($place === false ? ['login_medium' => $who] : $rows[$place]);
        Helpers::businessUpdateOrInsert(['key' => $key], ['value' => json_encode($rows)]);
    }
}
