<?php

namespace App\Services\AdminPanel;

use App\Models\CommunityIdea;
use App\Models\CommunityPost;
use App\Models\CommunityVote;
use App\Models\Zone;
use App\Services\Community;
use App\Support\AppClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Maadi Community for the admin: its posts, what people answered, and where it is on. */
class CommunityDesk
{
    public const STATES = ['running', 'planned', 'over', 'off'];
    public const OPTIONS = 6;
    public const LENGTHS = [2, 3, 7]; // days a vote usually runs
    private const DAYS = 14;        // how long a post runs when nobody says
    private const DAYS_RESULT = 3;  // and how long its result stays after a poll closed

    /** Somebody of one zone works with the posts of that zone only. */
    public static function posts(): Builder
    {
        return CommunityPost::query()->when(Scope::adminZone(), fn ($q, $zone) => $q->where('zone_id', $zone));
    }

    public static function in(string $state): Builder
    {
        $now = now();

        return match ($state) {
            'off' => self::posts()->where('is_on', false)->latest('id'),
            'over' => self::posts()->where('is_on', true)->where('show_until', '<=', $now)->orderByDesc('show_until'),
            'planned' => self::posts()->where('is_on', true)->where('show_until', '>', $now)->where('show_from', '>', $now)->orderBy('show_from'),
            default => self::posts()->where('is_on', true)->where('show_until', '>', $now)->where('show_from', '<=', $now)->orderByDesc('pinned')->orderByDesc('show_from'),
        };
    }

    /** @return Collection<int, Zone> */
    public static function zones(): Collection
    {
        return Zone::where('status', 1)->when(Scope::adminZone(), fn ($q, $zone) => $q->where('id', $zone))->orderBy('name')->get(['id', 'name', 'display_name']);
    }

    public static function answered(CommunityPost $post): bool
    {
        return $post->votes()->exists() || $post->ideas()->exists();
    }

    // -------------------------------------------------------------------- dates

    /** What somebody typed is Cairo time; the database keeps the server's. */
    public static function moment(?string $typed): ?Carbon
    {
        return $typed ? Carbon::createFromFormat('Y-m-d\TH:i', substr($typed, 0, 16), AppClock::timezone())->startOfMinute()->timezone(AppClock::storageTimezone()) : null;
    }

    /** The other way, for the field. */
    public static function typed(?Carbon $moment): string
    {
        return $moment ? $moment->copy()->timezone(AppClock::timezone())->format('Y-m-d\TH:i') : '';
    }

    /** So many days from now at 8 PM in Cairo, for the field. */
    public static function in_days(int $days): string
    {
        return AppClock::now()->addDays($days)->setTime(20, 0)->format('Y-m-d\TH:i');
    }

    public static function day(?Carbon $moment): string
    {
        return $moment ? $moment->copy()->timezone(AppClock::timezone())->locale(app()->getLocale())->translatedFormat('j M Y, g:i a') : '–';
    }

    /** When a post goes to the past ones if nobody says: after the event, a few days after the poll, or after two weeks. */
    public static function until(Carbon $from, ?Carbon $starts, ?Carbon $ends, ?Carbon $closes): Carbon
    {
        $event = $ends ?? $starts?->copy()->timezone(AppClock::timezone())->endOfDay()->startOfSecond()->timezone(AppClock::storageTimezone());
        $poll = $closes?->copy()->addDays(self::DAYS_RESULT);

        return collect([$event, $poll])->filter()->sortByDesc(fn ($at) => $at->getTimestamp())->first() ?? $from->copy()->addDays(self::DAYS);
    }

    // ------------------------------------------------------------------- answers

    /** @return array{total: int, rows: Collection} the options with their votes; the admin always sees the numbers */
    public static function votes(CommunityPost $post): array
    {
        $counts = $post->votes()->whereNotNull('community_option_id')->groupBy('community_option_id')->selectRaw('community_option_id, COUNT(*) AS many')->pluck('many', 'community_option_id');
        $counts = $post->options->map(fn ($option) => (int) ($counts[$option->id] ?? 0));
        $percents = Community::percents($counts->all());

        return ['total' => $counts->sum(), 'rows' => $post->options->values()->map(fn ($option, $i) => (object) ['name' => $option->say(), 'votes' => $counts[$i], 'percent' => $percents[$i]])->sortByDesc('votes')->values()];
    }

    /** @return array{total: int, average: ?float, rows: Collection, comments: Collection} */
    public static function ratings(CommunityPost $post): array
    {
        $counts = $post->votes()->whereNotNull('score')->groupBy('score')->selectRaw('score, COUNT(*) AS many')->pluck('many', 'score');
        $total = (int) $counts->sum();
        $percents = Community::percents(array_map(fn ($score) => (int) ($counts[$score] ?? 0), [5, 4, 3, 2, 1]));

        return [
            'total' => $total, 'average' => $total ? $counts->map(fn ($many, $score) => $many * $score)->sum() / $total : null,
            'rows' => collect([5, 4, 3, 2, 1])->map(fn ($score, $i) => (object) ['name' => "$score ★", 'votes' => (int) ($counts[$score] ?? 0), 'percent' => $percents[$i]]),
            'comments' => $post->votes()->whereNotNull('comment')->latest('updated_at')->limit(50)->get(['score', 'comment', 'updated_at']),
        ];
    }

    /** What people asked for, most wanted first. One person counts once in a group, however they wrote it. */
    public static function wishes(CommunityPost $post): Collection
    {
        return CommunityIdea::where('community_post_id', $post->id)->groupBy(DB::raw('COALESCE(group_name, words)'))
            ->selectRaw('COALESCE(group_name, words) AS wish, MAX(group_name) AS named, MIN(text) AS example, COUNT(DISTINCT COALESCE(user_id, 1000000000 + id)) AS people')
            ->orderByDesc('people')->orderBy('wish')->limit(200)->get();
    }

    /** Puts these wishes under one name. @param  list<string>  $wishes */
    public static function group(CommunityPost $post, array $wishes, string $name): int
    {
        return CommunityIdea::where('community_post_id', $post->id)->where(fn ($q) => $q->whereIn('group_name', $wishes)->orWhere(fn ($own) => $own->whereNull('group_name')->whereIn('words', $wishes)))->update(['group_name' => $name]);
    }

    /** The options of a post as they were sent, without empty rows. @return list<array{id: ?int, en: string, ar: string}> */
    public static function options(array $said): array
    {
        $rows = [];
        foreach (range(0, self::OPTIONS - 1) as $i) {
            $row = ['id' => (int) ($said['option_id'][$i] ?? 0) ?: null, 'en' => trim((string) ($said['option_en'][$i] ?? '')), 'ar' => trim((string) ($said['option_ar'][$i] ?? ''))];
            if ($row['id'] || $row['en'] !== '' || $row['ar'] !== '') {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
