<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Models\Advertisement;
use App\Models\Campaign;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Store;
use App\Models\StoreDevice;
use App\Services\StorePushService;
use App\Support\OfferWords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Campaigns, flash sales and ads (AD-7). A campaign or a flash sale counts in every zone, so people of one zone only
 * answer for their own stores and products in it. An ad belongs to one store, so to one zone.
 */
class PromoDesk
{
    /** What a store reads on its phone when Waddy decides => [setting, mail switch, mail]. */
    private const TOLD = [
        'campaign_yes' => ['store_campaign_join_approval', 'campaign_approve_mail_status_store', 'approved'],
        'campaign_no' => ['store_campaign_join_rejaction', 'campaign_deny_mail_status_store', 'denied'],
        'ad_new' => ['store_advertisement_create_by_admin', 'advertisement_create_mail_status_store', 'advertisement_create'],
        'ad_yes' => ['store_advertisement_approval', 'advertisement_approved_mail_status_store', 'advertisement_approved'],
        'ad_no' => ['store_advertisement_deny', 'advertisement_deny_mail_status_store', 'advertisement_deny'],
        'ad_paused' => ['store_advertisement_pause', 'advertisement_pause_mail_status_store', 'advertisement_pause'],
        'ad_resumed' => ['store_advertisement_resume', 'advertisement_resume_mail_status_store', 'advertisement_resume'],
    ];

    /** A text in both languages, from the translations that are loaded already. */
    public static function words(Model $of, string $field): array
    {
        $kept = $of->translations->where('key', $field)->pluck('value', 'locale');
        $first = (string) $of->getRawOriginal($field);
        $language = preg_match('/\p{Arabic}/u', $first) ? 'ar' : 'en';

        return ['en' => (string) ($kept['en'] ?? ($language === 'en' ? $first : '')), 'ar' => (string) ($kept['ar'] ?? ($language === 'ar' ? $first : ''))];
    }

    /** The one of both that this person reads. */
    public static function read(array $words): string
    {
        return app()->getLocale() === 'ar' ? ($words['ar'] ?: $words['en']) : ($words['en'] ?: $words['ar']);
    }

    /** live, soon, paused or over, for anything with a first and a last moment */
    public static function state(bool $on, ?string $first, ?string $last): string
    {
        $now = now()->format('Y-m-d H:i:s');
        // A day without an hour begins with its first minute and ends with its last.
        [$first, $last] = [$first ? str_pad($first, 19, ' 00:00:00') : null, $last ? (strlen($last) === 10 ? "$last 23:59:59" : $last) : null];

        return match (true) {
            $last && $last < $now => 'over', !$on => 'paused', $first && $first > $now => 'soon', default => 'live',
        };
    }

    /** "1 Jan, 10 am to 2 Jan, 10 pm" */
    public static function span(FlashSale $sale): string
    {
        $say = fn ($at) => $at ? OfferWords::day($at->toDateString()) . __('panel.comma') . $at->copy()->locale(app()->getLocale())->translatedFormat($at->minute ? 'g:i a' : 'g a') : '–';

        return __('panel.off_dates', ['from' => "\u{2068}{$say($sale->start_date)}\u{2069}", 'to' => "\u{2068}{$say($sale->end_date)}\u{2069}"]);
    }

    /** 12.5 or 100, without zeros that say nothing */
    public static function number(float $value): string
    {
        return (string) round($value, 2);
    }

    // ----------------------------------------------------------------- campaigns

    public static function campaigns(bool $ended): Builder
    {
        $today = now()->toDateString();

        return Campaign::withoutGlobalScope('translate')
            ->when($ended, fn ($q) => $q->whereDate('end_date', '<', $today), fn ($q) => $q->where(fn ($any) => $any->whereNull('end_date')->orWhereDate('end_date', '>=', $today)));
    }

    /** Stores that ask to take part and have no answer yet, in the person's zone. */
    public static function asked(): int
    {
        return DB::table('campaign_store as cs')->join('stores as s', 's.id', '=', 'cs.store_id')->where('cs.campaign_status', 'pending')->whereIn('cs.campaign_id', self::campaigns(false)->withoutGlobalScopes()->select('campaigns.id'))
            ->when(Scope::adminZone(), fn ($q, $zone) => $q->where('s.zone_id', $zone))->count();
    }

    // ---------------------------------------------------------------- flash sales

    /** Another flash sale that has the product in the same hours, by name. */
    public static function twice(array $items, FlashSale $sale, string $from, string $until): ?object
    {
        return $items === [] ? null : DB::table('flash_sale_items as i')->join('flash_sales as f', 'f.id', '=', 'i.flash_sale_id')->whereIn('i.item_id', $items)->where('f.id', '!=', $sale->id ?? 0)
            ->where('f.start_date', '<', $until)->where('f.end_date', '>', $from)->first(['f.title', 'i.item_id']);
    }

    /** What a product costs in the sale. */
    public static function price(FlashSaleItem $row, float $price): float
    {
        return round($price - ($row->discount_type === 'percent' ? $price * $row->discount / 100 : $row->discount), 2);
    }

    // ------------------------------------------------------------------------ ads

    public static function ads(?string $show = null): Builder
    {
        $today = now()->toDateString();

        return Advertisement::withoutGlobalScope('translate')->whereIn('store_id', Store::withoutGlobalScopes(['translate', 'storage'])->select('stores.id')) // within the person's zone
            ->when($show === 'waiting', fn ($q) => $q->where('status', 'pending'))
            ->when($show === 'running', fn ($q) => $q->whereIn('status', ['approved', 'running', 'paused'])->whereDate('end_date', '>=', $today))
            ->when($show === 'ended', fn ($q) => $q->where(fn ($any) => $any->whereIn('status', ['denied', 'expired'])->orWhere(fn ($old) => $old->where('status', '!=', 'pending')->whereDate('end_date', '<', $today))));
    }

    /** waiting, refused, over, paused, soon or live */
    public static function adState(Advertisement $ad): string
    {
        return match ($ad->status) {
            'pending' => 'waiting', 'denied' => 'refused', 'expired' => 'over', default => self::state($ad->status !== 'paused', substr($ad->start_date, 0, 10), substr($ad->end_date, 0, 10)),
        };
    }

    /** Puts an ad at a place among those of its kind of store; the others move up or down. Without a place it comes after them. */
    public static function place(Advertisement $ad, ?int $place): void
    {
        $others = DB::table('advertisements')->where('module_id', $ad->module_id)->whereNotNull('priority')->where('id', '!=', $ad->id)->orderBy('priority')->orderBy('id')->pluck('id')->all();
        if ($place) {
            array_splice($others, $place - 1, 0, [$ad->id]);
        } else {
            DB::table('advertisements')->where('id', $ad->id)->update(['priority' => null]);
        }
        foreach ($others as $at => $id) {
            DB::table('advertisements')->where('id', $id)->update(['priority' => $at + 1]);
        }
    }

    // --------------------------------------------------------- telling the store

    /** On every phone of the store and in its list of notifications, and by mail when that is switched on. */
    public static function tell(?Store $store, string $what, string $name, array $data): void
    {
        if (!$store) {
            return;
        }
        [$setting, $switch, $mail] = self::TOLD[$what];
        rescue(function () use ($store, $what, $name, $data, $setting) {
            if (!Helpers::getNotificationStatusData('store', $setting, 'push_notification_status', $store->id)) {
                return;
            }
            $build = fn (string $lang) => ['title' => __("admin.told_$what", [], $lang), 'description' => __("admin.told_{$what}_about", ['name' => $name], $lang), 'order_id' => '', 'image' => '', 'order_status' => ''] + $data;
            StorePushService::sendLocalized($store, $build);
            $language = StoreDevice::where('store_id', $store->id)->whereNotNull('language')->latest('last_seen_at')->value('language') ?? 'en';
            DB::table('user_notifications')->insert(['data' => json_encode($build($language)), 'vendor_id' => $store->vendor_id, 'created_at' => now(), 'updated_at' => now()]);
        });
        rescue(function () use ($store, $setting, $switch, $mail, $data) {
            if (config('mail.status') && $store->email && Helpers::get_mail_status($switch) == '1' && Helpers::getNotificationStatusData('store', $setting, 'mail_status', $store->id)) {
                Mail::to($store->email)->send(isset($data['advertisement_id']) ? new \App\Mail\AdversitementStatusMail($store->name, $mail, $data['advertisement_id']) : new \App\Mail\VendorCampaignRequestMail($store->name, $mail));
            }
        });
    }

    // --------------------------------------------------------------- notifications

    /** About how many phones a notification reaches: [who => ['all' => phones, zone => phones]]. Guests are not counted, they have no account. */
    public static function phones(): array
    {
        $zone = Scope::adminZone();
        $by = fn ($query, string $column) => $query->when($zone, fn ($q) => $q->where($column, $zone))->groupBy($column)->selectRaw("$column AS zone, COUNT(*) AS many")->pluck('many', 'zone')->all();
        $said = [
            'customer' => $by(DB::table('users')->whereNotNull('cm_firebase_token')->where('cm_firebase_token', '!=', ''), 'zone_id'),
            'store' => $by(DB::table('store_devices as d')->join('stores as s', 's.id', '=', 'd.store_id'), 's.zone_id'),
            'deliveryman' => $by(DB::table('delivery_men')->whereNotNull('fcm_token')->where('fcm_token', '!=', ''), 'zone_id'),
        ];

        return array_map(fn ($zones) => ['all' => (int) array_sum($zones)] + array_map(intval(...), $zones), $said);
    }
}
