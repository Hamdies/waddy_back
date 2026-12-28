<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreSchedule;
use App\Support\StoreWords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * RD-6: a store's opening hours as a week. The table holds rows that begin and
 * end on one day (0 = Sunday), as the apps and the order checks read them.
 * "18:00 to 02:00" is therefore two rows, shown and saved here as one.
 */
class StoreHours
{
    public const WEEK = [6, 0, 1, 2, 3, 4, 5];
    public const MAX_RANGES = 4;
    public const ALL_DAY = ['from' => '00:00', 'to' => '00:00'];

    /** A `to` that is not after `from` is on the next day; 00:00 to 00:00 is the whole day. @return array<int, array<array{from: string, to: string}>> */
    public static function week(int $storeId): array
    {
        $week = array_fill(0, 7, []);
        foreach (StoreSchedule::where('store_id', $storeId)->orderBy('opening_time')->get(['day', 'opening_time', 'closing_time']) as $row) {
            $to = substr($row->closing_time, 0, 5);
            $week[(int) $row->day % 7][] = ['from' => substr($row->opening_time, 0, 5), 'to' => $to === '23:59' ? '00:00' : $to];
        }

        // What runs into the next morning belongs to the evening it began.
        $joined = $week;
        foreach ($week as $day => $ranges) {
            $next = ($day + 1) % 7;
            $last = end($ranges);
            $morning = $week[$next][0] ?? null;
            if ($last && $morning && $last['to'] === '00:00' && $morning['from'] === '00:00' && $morning['to'] !== '00:00' && $morning['to'] < $last['from']) {
                $joined[$day][count($ranges) - 1]['to'] = $morning['to'];
                unset($joined[$next][0]);
            }
        }

        return array_map('array_values', $joined);
    }

    /** Saves the whole week. @return array{string, int}|null what is wrong (a key of lang/panel.php) and on which day */
    public static function save(int $storeId, array $week): ?array
    {
        $rows = array_fill(0, 7, []);
        foreach ($week as $day => $ranges) {
            if (count($ranges) > self::MAX_RANGES) {
                return ['hours_wrong_many', $day];
            }
            foreach ($ranges as ['from' => $from, 'to' => $to]) {
                if ($from === $to && $from !== '00:00') {
                    return ['hours_wrong_same', $day];
                }
                if ($to > $from || $to === '00:00') {
                    $rows[$day][] = [$from, $to === '00:00' ? '23:59' : $to];
                } else {
                    $rows[$day][] = [$from, '23:59'];
                    // A next day that is open all day has this morning already.
                    if (!in_array(self::ALL_DAY, $week[($day + 1) % 7] ?? [], false)) {
                        $rows[($day + 1) % 7][] = ['00:00', $to];
                    }
                }
            }
        }
        foreach ($rows as $day => &$ranges) {
            sort($ranges);
            foreach ($ranges as $i => [$from]) {
                if ($i && $from < $ranges[$i - 1][1]) {
                    return ['hours_wrong_overlap', $day];
                }
            }
        }
        unset($ranges);

        DB::transaction(function () use ($storeId, $rows) {
            StoreSchedule::where('store_id', $storeId)->delete();
            foreach ($rows as $day => $ranges) {
                foreach ($ranges as [$from, $to]) {
                    StoreSchedule::create(['store_id' => $storeId, 'day' => $day, 'opening_time' => "$from:00", 'closing_time' => $to === '23:59' ? '23:59:59' : "$to:00"]);
                }
            }
        });

        return null;
    }

    /**
     * The form of one day, with the other days that are ticked.
     *
     * @return array{0: string, 1?: array}|null what is wrong (a key of lang/panel.php and its words)
     */
    public static function change(int $storeId, array $form): ?array
    {
        $validator = Validator::make($form, [
            'day' => 'required|integer|between:0,6',
            'kind' => 'required|in:hours,all,closed',
            'from' => 'exclude_unless:kind,hours|required|array|min:1',
            'to' => 'exclude_unless:kind,hours|required|array',
            'from.*' => 'required|date_format:H:i',
            'to.*' => 'required|date_format:H:i',
            'copy' => 'nullable|array',
            'copy.*' => 'integer|between:0,6',
        ]);
        if ($validator->fails() || count($form['from'] ?? []) !== count($form['to'] ?? [])) {
            return ['hours_wrong_time'];
        }
        $data = $validator->validated();
        $ranges = match ($data['kind']) {
            'all' => [self::ALL_DAY],
            'closed' => [],
            default => array_map(fn ($from, $to) => compact('from', 'to'), array_values($data['from']), array_values($data['to'])),
        };
        $week = self::week($storeId);
        foreach ([$data['day'], ...($data['copy'] ?? [])] as $day) {
            $week[(int) $day] = $ranges;
        }
        $wrong = self::save($storeId, $week);

        return $wrong ? [$wrong[0], ['day' => StoreWords::day($wrong[1])]] : null;
    }

    /** Some kinds of stores have no hours: they are always open. */
    public static function has(Store $store): bool
    {
        return !config("module.{$store->module?->module_type}.always_open");
    }
}
