<?php

namespace App\Support;

use App\Models\Coupon;
use App\Models\StoreOffer;
use App\Services\StoreOfferService;
use App\Services\StoreOrderBoard;
use Illuminate\Support\Carbon;

/** Offers and coupons in words, as the store reads them and as customers see them. */
class OfferWords
{
    /** "20% off", "E£ 50 off", "Free delivery" */
    public static function title(string $type, float $value, ?string $locale = null): string
    {
        return match ($type) {
            'percent' => __('panel.off_percent', ['value' => self::number($value)], $locale),
            'amount' => __('panel.off_amount', ['amount' => StoreOrderBoard::money($value)], $locale),
            default => __('panel.off_delivery', [], $locale),
        };
    }

    /** "on orders from E£ 200 · up to E£ 60" */
    public static function conditions(string $type, float $min, ?float $max): string
    {
        return implode(' · ', array_filter([
            $min > 0 ? __('panel.off_from', ['amount' => StoreOrderBoard::money($min)]) : __('panel.off_any'),
            $type === 'percent' && $max > 0 ? __('panel.off_max', ['amount' => StoreOrderBoard::money($max)]) : null,
        ]));
    }

    /** "3 Jan to 9 Jan · 3 pm to 6 pm" */
    public static function when(string $from, string $to, ?string $fromTime = null, ?string $toTime = null): string
    {
        [$from, $to] = [substr($from, 0, 10), substr($to, 0, 10)];
        $dates = $from === $to ? self::day($from) : __('panel.off_dates', ['from' => self::day($from), 'to' => self::day($to)]);
        [$fromTime, $toTime] = [substr($fromTime ?: '00:00', 0, 5), substr($toTime ?: '23:59', 0, 5)];

        return $dates . ' · ' . ($fromTime === '00:00' && $toTime === '23:59' ? __('panel.off_all_day') : __('panel.off_dates', ['from' => self::time($fromTime), 'to' => self::time($toTime)]));
    }

    public static function day(string $date): string
    {
        $date = Carbon::parse($date)->locale(app()->getLocale());

        return $date->translatedFormat($date->isSameYear(AppClock::now()) ? 'j M' : 'j M Y');
    }

    private static function time(string $time): string
    {
        return Carbon::parse($time)->locale(app()->getLocale())->translatedFormat(str_ends_with($time, ':00') ? 'g a' : 'g:i a');
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /** live, waiting (outside its hours), soon, paused, over */
    public static function offerState(StoreOffer $offer): string
    {
        $today = AppClock::now()->toDateString();

        return match (true) {
            $offer->status === 'ended' || substr($offer->end_date, 0, 10) < $today => 'over',
            $offer->status === 'paused' => 'paused',
            substr($offer->start_date, 0, 10) > $today => 'soon',
            default => StoreOfferService::isLive($offer) ? 'live' : ($offer->budget !== null && StoreOfferService::budgetLeft($offer) <= 0 ? 'over' : 'waiting'),
        };
    }

    /** live, soon, paused, full (used up), over */
    public static function couponState(Coupon $coupon): string
    {
        // Codes are checked against the server's day when an order is placed.
        $today = now()->toDateString();

        return match (true) {
            substr((string) $coupon->expire_date, 0, 10) < $today => 'over',
            $coupon->total_limit && $coupon->total_uses >= $coupon->total_limit => 'full',
            !$coupon->status => 'paused',
            substr((string) $coupon->start_date, 0, 10) > $today => 'soon',
            default => 'live',
        };
    }

    /** The kind of a coupon as an offer names it. */
    public static function couponKind(Coupon $coupon): string
    {
        return $coupon->coupon_type === 'free_delivery' ? 'free_delivery' : ($coupon->discount_type === 'percent' ? 'percent' : 'amount');
    }
}
