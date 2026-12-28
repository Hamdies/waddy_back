<?php

namespace App\Services;

use App\Models\Store;
use App\Support\AppClock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * News for the store's open dashboards: what its phones get as a push, kept
 * for a short while so that a page can ask for it. New orders are not news:
 * they ring from the order board itself.
 */
class StoreNews
{
    /** Who may see it, and its icon. */
    private const KINDS = [
        'cancel' => ['order', 'close'],
        'rider' => ['order', 'rider'],
        'order' => ['order', 'orders'],
        'message' => ['chat', 'chat'],
        'review' => ['reviews', 'star'],
        'payout' => ['wallet', 'money'],
        'document' => ['my_shop', 'doc'],
        'approved' => ['item', 'check'],
        'refused' => ['item', 'warn'],
    ];

    /** Older than this is not news any more; Home shows what is still open. */
    private const SHOWN_HOURS = 2;

    private const KEPT_DAYS = 2;

    private const MOST = 8;

    /** @param  array{en: array{title: string, text: string}, ar: array{title: string, text: string}}  $words */
    public static function add(Store $store, string $kind, array $words, ?int $about = null): void
    {
        rescue(function () use ($store, $kind, $words, $about) {
            DB::table('store_news')->insert([
                'store_id' => $store->id, 'kind' => $kind, 'about_id' => $about ?: null, 'created_at' => now(),
                'words' => json_encode(array_map(fn ($one) => ['title' => self::short($one['title'], 100), 'text' => self::short($one['text'], 180)], $words), JSON_UNESCAPED_UNICODE),
            ]);
            StoreRealtime::news((int) $store->id);
        });
    }

    /** The same with words of panel.php: news_{name} and news_{name}_about. */
    public static function say(?Store $store, string $kind, string $name, array $with = [], ?int $about = null): void
    {
        if (!$store) {
            return;
        }
        $in = fn (string $lang) => ['title' => __("panel.news_$name", $with, $lang), 'text' => __("panel.news_{$name}_about", $with, $lang)];
        self::add($store, $kind, ['en' => $in('en'), 'ar' => $in('ar')], $about);
    }

    /** A push that is written in both languages is news as it is. */
    public static function fromPush(Store $store, callable $build, ?string $category): void
    {
        [$en, $ar] = [$build('en'), $build('ar')];
        $kind = match (true) {
            in_array($category, ['cancel', 'rider'], true) => $category,
            $category === 'reviews' => 'review',
            ($en['type'] ?? '') === 'document' => 'document',
            !empty($en['order_id']) && ($en['type'] ?? '') === 'order_status' => 'order',
            default => null,
        };
        if ($kind) {
            $words = fn (array $push) => ['title' => $push['title'], 'text' => $push['description']];
            self::add($store, $kind, ['en' => $words($en), 'ar' => $words($ar)], (int) $en['order_id']);
        }
    }

    /**
     * What an open page needs to know: which new orders wait (these ring), and
     * the news after the last one that its browser is done with. A browser
     * that is new here sends an empty $after and starts with what comes next.
     *
     * @param  callable(string): bool  $can
     */
    public static function answer(Store $store, iterable $waiting, ?string $after, callable $can): array
    {
        $answer = ['waiting' => $can('order') ? collect($waiting)->values() : []];
        if ($after === null) {
            return $answer;
        }

        // Without the news, the page still has to hear about new orders.
        return $answer + rescue(fn () => [
            'at' => (int) DB::table('store_news')->where('store_id', $store->id)->max('id'),
            'news' => is_numeric($after) ? self::after($store, (int) $after, $can) : [],
        ], ['at' => 0, 'news' => []], false);
    }

    private static function after(Store $store, int $after, callable $can): array
    {
        $kinds = array_keys(array_filter(self::KINDS, fn ($kind) => $can($kind[0])));

        return DB::table('store_news')->where('store_id', $store->id)->where('id', '>', $after)->whereIn('kind', $kinds)
            ->where('created_at', '>=', now()->subHours(self::SHOWN_HOURS))->orderByDesc('id')->limit(self::MOST)->get()->reverse()
            ->map(function ($row) {
                $words = json_decode($row->words, true);

                return [
                    'id' => $row->id, 'kind' => $row->kind, 'icon' => self::KINDS[$row->kind][1], 'url' => self::url($row->kind, $row->about_id),
                    'time' => Carbon::parse($row->created_at)->setTimezone(AppClock::timezone())->locale(app()->getLocale())->translatedFormat('g:i a'),
                ] + ($words[app()->getLocale()] ?? $words['en']);
            })->values()->all();
    }

    private static function url(string $kind, ?int $about): string
    {
        return match ($kind) {
            'cancel', 'order' => route('vendor.order.details', $about),
            'rider' => route('vendor.order.board') . "#$about",
            'message' => route('vendor.message.list'),
            'review' => route('vendor.reviews'),
            'payout' => route('vendor.wallet.index'),
            'approved' => $about ? route('vendor.item.edit', $about) : route('vendor.item.list'),
            'refused' => route('vendor.item.pending_item_list'),
            default => route('vendor.dashboard'), // papers are uploaded on Home
        };
    }

    public static function forgetOld(): void
    {
        DB::table('store_news')->where('created_at', '<', now()->subDays(self::KEPT_DAYS))->delete();
    }

    private static function short(string $words, int $most): string
    {
        return mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $words)), 0, $most, '…');
    }
}
