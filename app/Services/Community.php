<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\Models\CommunityIdea;
use App\Models\CommunityInterest;
use App\Models\CommunityPost;
use App\Models\CommunityVote;
use App\Models\User;
use App\Models\Zone;
use App\Support\AppClock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Maadi Community: what customers see of it, and how they answer.
 *
 * - One vote per account and poll. The unique key keeps it, not a check before the insert.
 * - Numbers a person may not see yet are not in the answer at all, so the app cannot show them by mistake.
 * - Ratings, ideas and a choice marked only_us are for the admin only.
 * - Dates go out with their offset: the server may not run on Cairo time (AppClock).
 */
class Community
{
    public const KEY = 'community_settings';

    /** With fewer votes the total is left out: "3 votes" makes a new poll look dead. */
    public const FEW = 20;

    public const MOST_IDEAS = 3;

    public const PICTURES = 'community';

    // -------------------------------------------------------------- where it is on

    /** @return array<int, array{on: bool, en: string, ar: string}> by zone */
    public static function settings(): array
    {
        return Cache::remember(self::KEY, 3600, fn () => json_decode((string) BusinessSetting::where('key', self::KEY)->value('value'), true) ?: []);
    }

    public static function saveSettings(int $zone, bool $on, string $en, string $ar): void
    {
        Helpers::businessUpdateOrInsert(['key' => self::KEY], ['value' => json_encode([$zone => ['on' => $on, 'en' => $en, 'ar' => $ar]] + self::settings(), JSON_UNESCAPED_UNICODE)]);
        Cache::forget(self::KEY);
    }

    /** "Maadi Zone" is called "Maadi Community" until somebody writes another name. */
    public static function usualName(Zone $zone): string
    {
        return trim(preg_replace('/\s*zone\s*$/i', '', $zone->display_name ?: $zone->name)) . ' Community';
    }

    /** The zones of a request header: a JSON list, or one number. @return list<int> */
    public static function zones(?string $header): array
    {
        $said = json_decode((string) $header, true);

        return array_values(array_filter(array_map(fn ($id) => is_numeric($id) ? (int) $id : 0, is_array($said) ? $said : [$said])));
    }

    /** Those of these zones whose community is on. @return list<int> */
    public static function on(array $zones): array
    {
        $settings = self::settings();

        return array_values(array_filter($zones, fn ($zone) => $settings[$zone]['on'] ?? false));
    }

    public static function name(int $zone): string
    {
        $said = self::settings()[$zone] ?? [];

        return app()->getLocale() === 'ar' ? (($said['ar'] ?? '') ?: ($said['en'] ?? '')) : (($said['en'] ?? '') ?: ($said['ar'] ?? ''));
    }

    // ------------------------------------------------------------- what people see

    /** @param  list<int>  $zones  where the community is on */
    private static function posts(array $zones)
    {
        return CommunityPost::query()->out()->where(fn ($query) => $query->whereNull('zone_id')->orWhereIn('zone_id', $zones));
    }

    public static function running(array $zones): Collection
    {
        return self::posts($zones)->where('show_until', '>', now())->orderByDesc('pinned')->orderByDesc('show_from')->orderByDesc('id')->limit(20)->get();
    }

    public static function past(array $zones)
    {
        return self::posts($zones)->where('show_until', '<=', now())->orderByDesc('show_until')->orderByDesc('id');
    }

    /** One post for the person who asks. */
    public static function one(CommunityPost $post, ?User $user): array
    {
        return self::show(collect([$post]), $user)[0];
    }

    /** @param  Collection<int, CommunityPost>  $posts */
    public static function show(Collection $posts, ?User $user): array
    {
        $ids = $posts->pluck('id')->all();
        $posts = (new \Illuminate\Database\Eloquent\Collection($posts->all()))->load('options');
        $counts = CommunityVote::whereIn('community_post_id', $ids)->whereNotNull('community_option_id')
            ->groupBy('community_post_id', 'community_option_id')->selectRaw('community_post_id, community_option_id, COUNT(*) AS many')->get()->groupBy('community_post_id');
        $mine = $user ? CommunityVote::whereIn('community_post_id', $ids)->where('user_id', $user->id)->get()->keyBy('community_post_id') : collect();
        $wrote = $user ? CommunityIdea::whereIn('community_post_id', $ids)->where('user_id', $user->id)->orderBy('id')->get()->groupBy('community_post_id') : collect();
        $likes = $user ? CommunityInterest::whereIn('community_post_id', $ids)->where('user_id', $user->id)->pluck('community_post_id')->flip() : collect();

        return $posts->map(fn (CommunityPost $post) => [
            'id' => $post->id,
            'kind' => $post->kind,
            'title' => $post->say('title'),
            'text' => $post->say('text'),
            'image' => $post->image ? Helpers::get_full_url(self::PICTURES, $post->image, Helpers::getDisk()) : null,
            'pinned' => $post->pinned,
            'over' => $post->isOver(),
            'published_at' => self::date($post->show_from),
            'interested' => $likes->has($post->id),
            'event' => $post->kind === 'event' ? [
                'starts_at' => self::date($post->starts_at), 'ends_at' => self::date($post->ends_at), 'venue' => $post->say('venue'),
                'address' => $post->address, 'latitude' => $post->latitude, 'longitude' => $post->longitude,
                'reminds' => $post->notify && !$post->told_start_at && (bool) $post->starts_at?->isFuture(), // does who is interested still hear the day before?
            ] : null,
            'ask' => $post->ask === 'none' ? null : self::ask($post, $mine->get($post->id), $counts->get($post->id, collect())->pluck('many', 'community_option_id')->all(), $wrote->get($post->id, collect())),
            'outcome' => $post->outcome === 'none' ? null : ['state' => $post->outcome, 'text' => $post->say('outcome')],
            'button' => $post->button === 'none' ? null : ['opens' => $post->button, 'value' => $post->button_value, 'text' => $post->say('button')],
        ])->values()->all();
    }

    private static function ask(CommunityPost $post, ?CommunityVote $mine, array $counts, Collection $wrote): array
    {
        $open = $post->isOpen();
        $shown = $post->hasPublicResult() && (!$open || ($post->results === 'after_vote' && $mine));

        return [
            'type' => $post->ask,
            'question' => $post->say('question') ?: $post->say('title'),
            'open' => $open,
            'shows' => $post->ask === 'choice' ? $post->results : 'only_us', // when customers see numbers
            'opens_at' => self::date($post->show_from),
            'closes_at' => self::date($post->closes_at ?? $post->show_until),
            'answered' => $post->ask === 'ideas' ? $wrote->isNotEmpty() : (bool) $mine,
            'options' => $post->ask === 'choice' ? $post->options->map(fn ($option) => ['id' => $option->id, 'name' => $option->say()])->all() : [],
            'my_option_id' => $mine?->community_option_id,
            'my_score' => $mine?->score,
            'my_comment' => $mine?->comment,
            'my_ideas' => $wrote->pluck('text')->all(),
            'ideas_left' => $post->ask === 'ideas' ? max(0, self::MOST_IDEAS - $wrote->count()) : 0,
            'results' => $shown ? self::results($post->options->pluck('id')->all(), $counts) : null,
        ];
    }

    /** @param  list<int>  $options  @param  array<int, int>  $counts  by option */
    private static function results(array $options, array $counts): array
    {
        $counts = array_map(fn ($id) => (int) ($counts[$id] ?? 0), $options);
        $total = array_sum($counts);
        $best = $total ? max($counts) : 0;

        return [
            'total' => $total >= self::FEW ? $total : null,
            'early' => $total < self::FEW,
            'options' => array_map(fn ($id, $percent, $count) => ['id' => $id, 'percent' => $percent, 'leads' => $best > 0 && $count === $best], $options, self::percents($counts), $counts),
        ];
    }

    /** Whole percents that come to 100 together. @param  list<int>  $counts  @return list<int> */
    public static function percents(array $counts): array
    {
        if (!$total = array_sum($counts)) {
            return array_map(fn () => 0, $counts);
        }
        $whole = array_map(fn ($count) => intdiv($count * 100, $total), $counts);
        $rest = array_map(fn ($count) => $count * 100 % $total, $counts);
        arsort($rest); // stable: with the same rest the first option gets it
        foreach (array_slice(array_keys($rest), 0, 100 - array_sum($whole)) as $i) {
            $whole[$i]++;
        }

        return $whole;
    }

    private static function date(?Carbon $date): ?string
    {
        return $date?->copy()->timezone(AppClock::timezone())->toIso8601String();
    }

    // ---------------------------------------------------------------- what people do

    /**
     * Null when it is done, otherwise why not: closed, wrong_option, or already_voted.
     * The last one is for somebody who voted before on this account, perhaps on another
     * phone: the app asks first and sends the same again with $change.
     */
    public static function vote(CommunityPost $post, User $user, int $option, bool $change, ?int $zone): ?string
    {
        if ($post->ask !== 'choice' || !$post->isOpen()) {
            return 'closed';
        }
        if (!$post->options()->whereKey($option)->exists()) {
            return 'wrong_option';
        }
        $before = CommunityVote::where('community_post_id', $post->id)->where('user_id', $user->id)->value('community_option_id');
        if ($before && (int) $before !== $option && !$change) {
            return 'already_voted';
        }
        self::keep($post, $user, ['community_option_id' => $option, 'zone_id' => $zone]);

        return null;
    }

    public static function rate(CommunityPost $post, User $user, int $score, ?string $comment, ?int $zone): ?string
    {
        if ($post->ask !== 'rating' || !$post->isOpen()) {
            return 'closed';
        }
        self::keep($post, $user, ['score' => $score, 'comment' => trim((string) $comment) ?: null, 'zone_id' => $zone]);

        return null;
    }

    /** One statement on the unique key: two taps at once leave one row. */
    private static function keep(CommunityPost $post, User $user, array $answer): void
    {
        $now = now();
        CommunityVote::upsert([$answer + ['community_post_id' => $post->id, 'user_id' => $user->id, 'created_at' => $now, 'updated_at' => $now]], ['community_post_id', 'user_id'], [...array_keys($answer), 'updated_at']);
    }

    /** closed, empty or too_many. The same words again change nothing and are fine. */
    public static function suggest(CommunityPost $post, User $user, string $text, ?int $zone): ?string
    {
        if ($post->ask !== 'ideas' || !$post->isOpen()) {
            return 'closed';
        }
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        $words = self::words($text);
        if ($words === '') {
            return 'empty';
        }

        return DB::transaction(function () use ($post, $user, $text, $words, $zone) {
            User::withoutGlobalScopes()->whereKey($user->id)->lockForUpdate()->first(['id']); // one at a time, or the limit could be passed
            $mine = CommunityIdea::where('community_post_id', $post->id)->where('user_id', $user->id)->pluck('words');
            if ($mine->contains($words)) {
                return null;
            }
            if ($mine->count() >= self::MOST_IDEAS) {
                return 'too_many';
            }
            CommunityIdea::create(['community_post_id' => $post->id, 'user_id' => $user->id, 'text' => $text, 'words' => $words, 'zone_id' => $zone]);

            return null;
        });
    }

    /** "  KFC Maadi!" and "kfc maadi" are the same, and so are أحمد and احمد. */
    public static function words(string $text): string
    {
        $text = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', mb_strtolower($text));
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
    }

    public static function interest(CommunityPost $post, User $user, bool $on): ?string
    {
        if ($on && $post->isOver()) {
            return 'closed';
        }
        $row = ['community_post_id' => $post->id, 'user_id' => $user->id];
        $on ? CommunityInterest::insertOrIgnore($row + ['created_at' => now(), 'updated_at' => now()]) : CommunityInterest::where($row)->delete();

        return null;
    }
}
