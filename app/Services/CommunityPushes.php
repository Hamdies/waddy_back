<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\CommunityPost;
use App\Models\User;
use App\Models\Zone;
use App\Support\AppClock;
use Illuminate\Support\Carbon;

/**
 * What Maadi Community tells people on their phones: a new post, a result, and the day
 * before an event (only who is interested). Each goes out once per post: told_*_at is
 * taken before sending, so two runs at once cannot both send it.
 *
 * New posts and results go to a topic per area and language. The app joins the topic and
 * the bell on the community page leaves it, so guests get them too and older versions of
 * the app, which do not know the type, never see one.
 */
class CommunityPushes
{
    public const TYPE = 'community';
    private const HOURS = [9, 22]; // Cairo
    private const LATE = 2;        // days after which old news is not sent any more

    public static function topic(int $zone, string $locale): string
    {
        return "community_{$zone}_$locale";
    }

    /** @return int how many posts were told about */
    public static function run(): int
    {
        $hour = AppClock::now()->hour;
        if ($hour < self::HOURS[0] || $hour >= self::HOURS[1]) {
            return 0;
        }

        return self::fresh() + self::results() + self::starting();
    }

    private static function posts()
    {
        return CommunityPost::query()->out()->where('notify', true);
    }

    private static function fresh(): int
    {
        return self::posts()->whereNull('told_new_at')->where('show_from', '>', now()->subDays(self::LATE))->where('show_until', '>', now())
            ->orderBy('id')->limit(5)->get()
            ->filter(fn (CommunityPost $post) => self::tell($post, 'told_new_at', 'new', fn () => [$post->say('title'), self::line($post)]))->count();
    }

    /** No votes, no result. A poll without a last day closes when the post does. */
    private static function results(): int
    {
        return self::posts()->whereNull('told_result_at')->where('ask', 'choice')->where('results', '!=', 'only_us')->whereHas('votes')
            ->whereRaw('COALESCE(closes_at, show_until) <= ?', [now()])->whereRaw('COALESCE(closes_at, show_until) > ?', [now()->subDays(self::LATE)])
            ->orderBy('id')->limit(5)->get()
            ->filter(fn (CommunityPost $post) => self::tell($post, 'told_result_at', 'result', fn () => [__('community.push_result'), $post->say('question') ?: $post->say('title')]))->count();
    }

    private static function starting(): int
    {
        $told = 0;
        foreach (self::posts()->whereNull('told_start_at')->where('kind', 'event')->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDay())->get() as $post) {
            if (!self::zones($post) || !self::take($post, 'told_start_at')) {
                continue;
            }
            $told++;
            User::whereIn('id', $post->interests()->select('user_id'))->where('status', 1)->whereNotNull('cm_firebase_token')->where('cm_firebase_token', '!=', '@')
                ->select(['id', 'cm_firebase_token', 'current_language_key'])->chunkById(200, function ($users) use ($post) {
                    foreach ($users as $user) {
                        [$title, $text] = self::in($user->current_language_key === 'ar' ? 'ar' : 'en', fn () => [$post->say('title'), self::line($post)]);
                        Helpers::send_push_notif_to_device($user->cm_firebase_token, ['title' => $title, 'description' => $text, 'image' => '', 'type' => self::TYPE, 'data_id' => $post->id, 'status' => 'start']);
                    }
                });
        }

        return $told;
    }

    /** The second line: until when to vote, when and where an event is, or how the news begins. */
    private static function line(CommunityPost $post): string
    {
        if ($post->kind === 'event') {
            return __('community.push_soon', ['day' => self::day($post->starts_at)]) . ($post->say('venue') ? (app()->getLocale() === 'ar' ? '، ' : ', ') . $post->say('venue') : '');
        }
        if ($post->ask !== 'none') {
            $question = $post->say('question');

            return trim(($question && $question !== $post->say('title') ? "$question " : '') . __($post->ask === 'ideas' ? 'community.push_write' : 'community.push_until', ['day' => self::day($post->closes_at ?? $post->show_until)]));
        }

        return mb_strimwidth(trim((string) $post->say('text')), 0, 140, '…');
    }

    private static function day(Carbon $at): string
    {
        $at = $at->copy()->timezone(AppClock::timezone())->locale(app()->getLocale());

        return $at->translatedFormat($at->minute ? 'l j F, g:i A' : 'l j F, g A');
    }

    private static function zones(CommunityPost $post): array
    {
        return Community::on($post->zone_id ? [$post->zone_id] : Zone::where('status', 1)->pluck('id')->all());
    }

    private static function take(CommunityPost $post, string $mark): bool
    {
        return CommunityPost::whereKey($post->id)->whereNull($mark)->update([$mark => now()]) === 1;
    }

    /** @param  callable(): array{0: ?string, 1: string}  $words  title and text, in the language that is set */
    private static function tell(CommunityPost $post, string $mark, string $what, callable $words): bool
    {
        if (!($zones = self::zones($post)) || !self::take($post, $mark)) {
            return false;
        }
        $image = $what === 'new' && $post->image ? Helpers::get_full_url(Community::PICTURES, $post->image, Helpers::getDisk()) : '';
        foreach (['en', 'ar'] as $locale) {
            [$title, $text] = self::in($locale, $words);
            foreach ($zones as $zone) {
                self::toTopic(self::topic($zone, $locale), (string) $title, $text, ['type' => self::TYPE, 'data_id' => (string) $post->id, 'status' => $what], (string) $image);
            }
        }

        return true;
    }

    /** Somebody pressed "Tell me" on the Spots card, and Spots has opened. */
    public static function spotsOpened(): void
    {
        foreach (['en', 'ar'] as $locale) {
            [$title, $text] = self::in($locale, fn () => [__('community.push_spots'), __('community.push_spots_text')]);
            self::toTopic("spots_open_$locale", $title, $text, ['type' => 'general']);
        }
    }

    private static function in(string $locale, callable $words): array
    {
        $before = app()->getLocale();
        app()->setLocale($locale);
        try {
            return $words();
        } finally {
            app()->setLocale($before);
        }
    }

    /** Not the shared topic helper: that one leaves data_id and status out. */
    private static function toTopic(string $topic, string $title, string $text, array $data, string $image = ''): void
    {
        Helpers::sendNotificationToHttp(['message' => [
            'topic' => $topic,
            'data' => $data + ['title' => $title, 'body' => $text, 'image' => $image, 'body_loc_key' => $data['type'], 'sound' => 'notification.wav'],
            'notification' => ['title' => $title, 'body' => $text] + ($image ? ['image' => $image] : []),
            'android' => ['priority' => 'HIGH'],
            'apns' => ['payload' => ['aps' => ['sound' => 'notification.wav']]],
        ]]);
    }
}
