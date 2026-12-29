<?php

namespace App\Support;

use App\Models\StoreHoliday;
use App\Models\StoreNotificationSetting;
use App\Models\Translation;
use App\Services\StoreHolidayService;
use App\Services\StoreHours;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;

/** Words of the Store pages (RD-6): days, hours, and the store's own texts in both languages. */
class StoreWords
{
    private const LANGUAGES = ['en', 'ar'];

    public static function day(int $day): string
    {
        return Carbon::parse('2026-11-01')->addDays($day)->locale(app()->getLocale())->translatedFormat('l'); // a Sunday
    }

    /** "10:00 am – 2:00 am", one per range. */
    public static function hours(array $range): string
    {
        if ($range === StoreHours::ALL_DAY) {
            return __('panel.hours_all');
        }
        $time = fn (string $time) => Carbon::parse("2026-11-01 $time")->locale(app()->getLocale())->translatedFormat('g:i a');

        return "\u{2068}{$time($range['from'])}\u{2069} – \u{2068}{$time($range['to'])}\u{2069}";
    }

    public static function holiday(StoreHoliday $holiday): string
    {
        [$first, $last] = array_map(fn ($day) => Carbon::parse(StoreHolidayService::day($day))->locale(app()->getLocale()), [$holiday->first_day, $holiday->last_day]);

        return $first->isSameDay($last) ? $first->translatedFormat('l j F') : $first->translatedFormat('j F') . ' – ' . $last->translatedFormat('j F');
    }

    public static function notice(StoreNotificationSetting $row): string
    {
        $key = 'panel.notice_' . str_replace('store_', '', $row->key);

        return Lang::has($key) ? __($key) : translate($row->title);
    }

    /** What the store wrote, per language. A text without a translation counts for the language it is written in. */
    public static function written(Model $store, string $field): array
    {
        $kept = Translation::where('translationable_type', $store::class)->where('translationable_id', $store->id)->where('key', $field)->pluck('value', 'locale');
        $first = (string) $store->getRawOriginal($field);
        $language = preg_match('/\p{Arabic}/u', $first) ? 'ar' : 'en';

        return array_combine(self::LANGUAGES, array_map(fn ($l) => (string) ($kept[$l] ?? ($l === $language ? $first : '')), self::LANGUAGES));
    }

    /** Sets the text of a store, or of a word the stores choose from; an empty language falls back to the other one. Does not save the model itself. */
    public static function write(Model $store, string $field, array $texts): void
    {
        $texts = array_map(fn ($text) => trim((string) $text), $texts);
        $store->$field = $texts['en'] !== '' ? $texts['en'] : ($texts['ar'] !== '' ? $texts['ar'] : null);
        foreach (self::LANGUAGES as $language) {
            $row = ['translationable_type' => $store::class, 'translationable_id' => $store->id, 'locale' => $language, 'key' => $field];
            $texts[$language] !== '' ? Translation::updateOrInsert($row, ['value' => $texts[$language]]) : Translation::where($row)->delete();
        }
    }
}
