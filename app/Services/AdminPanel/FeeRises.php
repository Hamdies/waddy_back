<?php

namespace App\Services\AdminPanel;

use App\Models\SurgePrice;
use App\Support\AppClock;
use App\Support\StoreWords;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Times at which delivery costs more in a zone (AD-8). A rise counts every week on some days, or between two dates.
 * Hours are the clock on the wall in the city, and may go past midnight. The table surge_price_dates holds every single
 * day of a rise with dates, because that is where an order looks first; a weekly one is read from the rise itself.
 */
class FeeRises
{
    public const DAYS = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

    public const HOURS = [1, 2, 3, 4];

    /** The longest time between two dates. */
    private const MOST_DAYS = 366;

    /** What counts for an order in this zone, for this kind of store, at this moment on the wall clock. */
    public static function at($zone, $module, Carbon $moment): ?SurgePrice
    {
        [$day, $time] = [$moment->format('Y-m-d'), $moment->format('H:i:s')];
        $dated = DB::table('surge_price_dates')->join('surge_prices', 'surge_prices.id', '=', 'surge_price_dates.surge_price_id')->where('surge_prices.status', 1)
            ->where('surge_price_dates.zone_id', $zone)->where('surge_price_dates.module_id', $module)->where('applicable_date', $day)
            ->where('surge_price_dates.start_time', '<=', $time)->where('surge_price_dates.end_time', '>=', $time)->value('surge_prices.id');
        if ($dated) {
            return SurgePrice::find($dated);
        }

        return SurgePrice::where('status', 1)->where('zone_id', $zone)->where('is_permanent', 1)->where('duration_type', 'weekly')->orderBy('id')->get()
            ->first(fn ($rise) => in_array((int) $module, self::kinds($rise), true) && self::covers($rise, $moment));
    }

    /** All rises of a zone, those that are over last. */
    public static function of(int $zone): Collection
    {
        return SurgePrice::withoutGlobalScope('translate')->with('translations')->where('zone_id', $zone)->orderByDesc('id')->limit(100)->get()->sortBy(fn ($rise) => self::state($rise) === 'over')->values();
    }

    /** now, on, off or over */
    public static function state(SurgePrice $rise): string
    {
        $wall = Carbon::parse(AppClock::now()->format('Y-m-d H:i:s'), 'UTC');
        $ends = array_map(fn ($times) => $times['to'] === null ? null : self::span($times, Carbon::parse($times['to'], 'UTC'))[1], self::times($rise));

        return match (true) {
            $ends && !in_array(null, $ends, true) && max($ends) < $wall => 'over',
            !$rise->status => 'off',
            self::covers($rise, AppClock::now()) => 'now',
            default => 'on',
        };
    }

    /** @return list<int> */
    public static function kinds(SurgePrice $rise): array
    {
        return array_map('intval', (array) $rise->module_ids);
    }

    /** Saves a rise with the days it counts on. Null when done, else the rise that is in the way. */
    public static function save(SurgePrice $rise, array $names, array $notes): ?SurgePrice
    {
        return DB::transaction(function () use ($rise, $names, $notes) {
            DB::table('zones')->where('id', $rise->zone_id)->lockForUpdate()->value('id'); // two people at once
            if ($rise->status && $clash = self::clash($rise)) {
                return $clash;
            }
            $rise->surge_price_name = $names['en'] !== '' ? $names['en'] : $names['ar'];
            $rise->save(); // the texts need its number
            StoreWords::write($rise, 'surge_price_name', $names);
            StoreWords::write($rise, 'customer_note', $notes);
            $rise->save();
            self::spread($rise);

            return null;
        });
    }

    public static function turn(SurgePrice $rise, bool $on): ?SurgePrice
    {
        return DB::transaction(function () use ($rise, $on) {
            DB::table('zones')->where('id', $rise->zone_id)->lockForUpdate()->value('id');
            if ($on && $clash = self::clash($rise)) {
                return $clash;
            }
            $rise->forceFill(['status' => $on ? 1 : 0])->save();

            return null;
        });
    }

    public static function drop(SurgePrice $rise): void
    {
        DB::transaction(function () use ($rise) {
            DB::table('surge_price_dates')->where('surge_price_id', $rise->id)->delete();
            $rise->translations()->delete();
            $rise->delete();
        });
    }

    /** Days between the dates, for a limit on them. */
    public static function tooLong(string $from, string $to): bool
    {
        return Carbon::parse($from)->diffInDays(Carbon::parse($to)) >= self::MOST_DAYS;
    }

    public static function covers(SurgePrice $rise, Carbon $moment): bool
    {
        $wall = Carbon::parse($moment->format('Y-m-d H:i:s'), 'UTC');
        foreach (self::times($rise) as $times) {
            foreach ([0, 1] as $before) { // it may have begun yesterday
                [$from, $to] = self::span($times, $day = $wall->copy()->startOfDay()->subDays($before));
                if (self::on($times, $day) && $wall->betweenIncluded($from, $to)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Another rise that is on and counts at the same time for the same kind of store. */
    private static function clash(SurgePrice $rise): ?SurgePrice
    {
        $kinds = self::kinds($rise);

        return SurgePrice::where('zone_id', $rise->zone_id)->where('status', 1)->when($rise->id, fn ($q) => $q->where('id', '!=', $rise->id))->get()
            ->first(fn ($other) => self::state($other) !== 'over' && array_intersect($kinds, self::kinds($other)) && self::meet($rise, $other));
    }

    private static function meet(SurgePrice $one, SurgePrice $two): bool
    {
        foreach (self::times($one) as $a) {
            foreach (self::times($two) as $b) {
                $begin = max($a['from'] ?? '', $b['from'] ? Carbon::parse($b['from'], 'UTC')->subDay()->format('Y-m-d') : '') ?: '2026-01-01';
                // The week repeats, so two weeks show every way they can meet.
                for ($i = 0, $day = Carbon::parse($begin, 'UTC'); $i < 15; $i++, $day->addDay()) {
                    if (!self::on($a, $day)) {
                        continue;
                    }
                    [$from, $to] = self::span($a, $day);
                    foreach ([-1, 0, 1] as $step) {
                        $next = $day->copy()->addDays($step);
                        [$start, $end] = self::span($b, $next);
                        if (self::on($b, $next) && $from < $end && $start < $to) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    /** @return list<array{from: ?string, to: ?string, days: list<string>, start: string, end: string}> */
    private static function times(SurgePrice $rise): array
    {
        $date = fn ($value) => $value ? substr((string) $value, 0, 10) : null;
        $clock = fn ($value) => Carbon::parse($value ?: '00:00')->format('H:i:s');
        if ($rise->duration_type === 'custom') { // made on the old page: single days, each with its own hours
            return array_values(array_filter(array_map(function ($day, $hours) use ($clock) {
                [$start, $end] = array_pad(explode(' - ', (string) $hours), 2, '');

                return rescue(fn () => ['from' => $day = Carbon::parse(trim($day))->format('Y-m-d'), 'to' => $day, 'days' => self::DAYS, 'start' => $clock($start), 'end' => $clock($end)], null, false);
            }, (array) $rise->custom_days, array_slice(array_pad((array) $rise->custom_times, count((array) $rise->custom_days), ''), 0, count((array) $rise->custom_days)))));
        }

        return [[
            'from' => $rise->is_permanent ? null : $date($rise->start_date), 'to' => $rise->is_permanent ? null : $date($rise->end_date),
            'days' => $rise->duration_type === 'daily' ? self::DAYS : (array) $rise->weekly_days, 'start' => $clock($rise->start_time), 'end' => $clock($rise->end_time),
        ]];
    }

    private static function on(array $times, Carbon $day): bool
    {
        $date = $day->format('Y-m-d');

        return in_array($day->format('l'), $times['days'], true) && ($times['from'] === null || $date >= $times['from']) && ($times['to'] === null || $date <= $times['to']);
    }

    /** @return array{Carbon, Carbon} when it begins and ends if it begins on this day */
    private static function span(array $times, Carbon $day): array
    {
        $from = $day->copy()->setTimeFromTimeString($times['start']);
        $to = $day->copy()->setTimeFromTimeString($times['end']);

        return [$from, $to <= $from ? $to->addDay() : $to];
    }

    /** One row for each day and kind; past midnight it is a row on both days. */
    private static function spread(SurgePrice $rise): void
    {
        DB::table('surge_price_dates')->where('surge_price_id', $rise->id)->delete();
        if ($rise->is_permanent) {
            return;
        }
        $rows = [];
        foreach (self::times($rise) as $times) {
            for ($day = Carbon::parse($times['from'], 'UTC'); $day->format('Y-m-d') <= $times['to']; $day->addDay()) {
                if (!self::on($times, $day)) {
                    continue;
                }
                $parts = $times['end'] > $times['start'] ? [[$day->copy(), $times['start'], $times['end']]]
                    : [[$day->copy(), $times['start'], '23:59:59'], [$day->copy()->addDay(), '00:00:00', $times['end']]];
                foreach (self::kinds($rise) as $kind) {
                    foreach ($parts as [$on, $start, $end]) {
                        $rows[] = ['surge_price_id' => $rise->id, 'zone_id' => $rise->zone_id, 'module_id' => $kind, 'applicable_date' => $on->format('Y-m-d'), 'start_time' => $start, 'end_time' => $end, 'created_at' => now(), 'updated_at' => now()];
                    }
                }
            }
        }
        foreach (array_chunk($rows, 500) as $some) {
            DB::table('surge_price_dates')->insert($some);
        }
    }

    // ---------------------------------------------------------------- in words

    /** Its name in the language of the page. */
    public static function name(SurgePrice $rise): string
    {
        $names = StoreWords::written($rise, 'surge_price_name');

        return (string) (($names[app()->getLocale()] ?? '') ?: $names['en'] ?: $names['ar']);
    }

    /** What the window for changing it starts with. */
    public static function fill(SurgePrice $rise): array
    {
        [$names, $notes] = [StoreWords::written($rise, 'surge_price_name'), $rise->customer_note_status ? StoreWords::written($rise, 'customer_note') : ['en' => '', 'ar' => '']];
        $times = self::times($rise)[0];

        return [
            'title_en' => $names['en'], 'title_ar' => $names['ar'], 'note_en' => $notes['en'], 'note_ar' => $notes['ar'], 'type' => $rise->price_type, 'price' => (string) (float) $rise->price,
            'when' => $rise->is_permanent ? 'weekly' : 'dates', 'from' => $times['from'], 'until' => $times['to'], 'days' => array_values($times['days']), 'start' => substr($times['start'], 0, 5), 'end' => substr($times['end'], 0, 5), 'kinds' => self::kinds($rise),
        ];
    }

    /** "+10%" or "+ 5 EGP" */
    public static function price(SurgePrice $rise): string
    {
        return $rise->price_type === 'percent' ? '+' . (float) $rise->price . '%' : '+ ' . \App\Services\StoreOrderBoard::money((float) $rise->price);
    }

    public static function when(SurgePrice $rise): string
    {
        $locale = app()->getLocale();
        $date = fn ($value) => Carbon::parse($value)->locale($locale)->translatedFormat('j M');
        $said = [];
        foreach (array_slice(self::times($rise), 0, 4) as $times) {
            $days = count($times['days']) === 7 ? null : implode($locale === 'ar' ? '، ' : ', ', array_map(fn ($day) => __('panel.day_' . strtolower($day)), $times['days']));
            $dates = $times['from'] === null ? ($days ?? __('admin.zn_every_day')) : ($times['from'] === $times['to'] ? $date($times['from']) : $date($times['from']) . ' – ' . $date($times['to']) . ($days ? " ($days)" : ''));
            $said[] = $dates . ' · ' . StoreWords::hours(['from' => $times['start'], 'to' => $times['end']]);
        }

        return implode(' / ', $said);
    }
}
