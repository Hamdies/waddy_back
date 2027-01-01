<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\Models\User;
use App\Services\CommunityPushes;
use App\Services\ImageVariantService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\PlacesToVisit\Entities\Place;
use Modules\PlacesToVisit\Entities\PlaceCategory;
use Modules\PlacesToVisit\Entities\PlacePrize;
use Modules\PlacesToVisit\Entities\PlaceReview;
use Modules\PlacesToVisit\Entities\PlaceSubmission;
use Modules\PlacesToVisit\Entities\PlaceVote;
use Modules\PlacesToVisit\Entities\PlaceVoteReport;
use Modules\PlacesToVisit\Entities\PlaceWinner;
use Modules\PlacesToVisit\Entities\PlaceZone;
use Modules\PlacesToVisit\Entities\Scopes\SurfaceScope;
use Modules\PlacesToVisit\Services\LeaderboardService;
use Modules\PlacesToVisit\Services\RaceClock;
use Modules\PlacesToVisit\Services\TrendingService;

/** Waddy Spots for the admin (AD-7): the week's race, its places, votes, reviews, sent-in places, winners and rules. */
class SpotsDesk
{
    public const PER_PAGE = 30;

    /** Rule of the race => [least, most]. The names are those of Settings::RACE. */
    public const RULES = [
        'draw' => ['winnersPerWeek' => [1, 100], 'valueCap' => [1, 10000], 'validityDays' => [1, 90], 'cooldownDays' => [0, 365]],
        'race' => ['minVotes' => [1, 1000], 'leaderboardLimit' => [3, 100], 'finalHoursGap' => [0, 1000], 'reportThreshold' => [1, 100], 'maxPendingSubs' => [1, 100]],
        'xp' => ['xpVote' => [0, 1000], 'xpReview' => [0, 1000], 'xpPhoto' => [0, 1000], 'xpSubmission' => [0, 1000]],
        'more' => ['leadPushCooldown' => [1, 1440], 'maxEntrants' => [5, 500]],
    ];

    // ------------------------------------------------------------------- places

    /** Clinics were kept in the same table: they are not Spots. The model leaves them out only outside the admin. */
    public static function places(): Builder
    {
        return Place::query()->whereIn('places.category_id', self::kindsQuery()->select('id'));
    }

    private static function kindsQuery(): Builder
    {
        return PlaceCategory::query()->where('surface', SurfaceScope::SPOTS);
    }

    public static function kinds(): Collection
    {
        return self::kindsQuery()->ordered()->orderBy('name')->get();
    }

    public static function areas(): Collection
    {
        return PlaceZone::query()->orderBy('display_name')->get();
    }

    /** @param  array{show: string, kind: ?int, area: ?int, typed: string}  $with */
    public static function filtered(array $with): Builder
    {
        return self::places()->with(['translations', 'category', 'zone'])->withCurrentPeriodStats(RaceClock::period())
            ->when($with['show'] !== 'all', fn ($q) => $q->where('is_active', $with['show'] === 'on'))
            ->when($with['kind'], fn ($q, $kind) => $q->where('category_id', $kind))->when($with['area'], fn ($q, $area) => $q->where('zone_id', $area))
            ->when($with['typed'] !== '', fn ($q) => $q->whereIn('places.id', self::called($with['typed'])));
    }

    /** The ids of places with these words in their name, in either language. */
    private static function called(string $typed): \Illuminate\Database\Query\Builder
    {
        return DB::table('place_translations')->where('title', 'like', '%' . addcslashes($typed, '%_\\') . '%')->select('place_id');
    }

    public static function name(?Place $place): string
    {
        return $place?->title ?: ($place ? "#$place->id" : __('admin.sp_gone'));
    }

    /** @return array{en: string, ar: string} */
    public static function words(Place $place, string $field): array
    {
        return array_map(fn ($language) => (string) $place->translations->firstWhere('locale', $language)?->$field, ['en' => 'en', 'ar' => 'ar']);
    }

    /** The app falls back to English, so there is always one. */
    public static function write(Place $place, array $names, array $texts): void
    {
        foreach (['en', 'ar'] as $language) {
            if ($language === 'ar' && $names['ar'] === '') {
                $place->translations()->where('locale', 'ar')->delete();
            } else {
                $place->translations()->updateOrCreate(['locale' => $language], ['title' => $names[$language] ?: $names['ar'], 'description' => ($texts[$language] ?: $texts[$language === 'en' ? 'ar' : 'en']) ?: null]);
            }
        }
        $place->unsetRelation('translations');
    }

    /** Why a place cannot be deleted: votes, winners and vouchers would go with it. */
    public static function kept(Place $place): bool
    {
        return PlaceVote::where('place_id', $place->id)->exists() || PlaceWinner::where('place_id', $place->id)->exists() || PlacePrize::where('place_id', $place->id)->exists();
    }

    /** A picture somebody sent in, copied to where pictures of places are. Null when it is not there any more. */
    public static function copied(string $picture): ?string
    {
        return rescue(function () use ($picture) {
            foreach (array_unique([Helpers::getDisk(), 'public']) as $disk) {
                if (Storage::disk($disk)->exists("place_submissions/$picture")) {
                    // Under a name of its own: deleting one of them leaves the other.
                    $name = Carbon::now()->toDateString() . '-' . uniqid() . '.png';
                    Storage::disk($disk)->copy("place_submissions/$picture", "places/$name");
                    Helpers::queue_image_variants('places/', $name);

                    return $name;
                }
            }

            return null;
        });
    }

    public static function picture(string $folder, ?string $file): ?string
    {
        return $file && $file !== 'def.png' ? (Images::url($folder, $file) ?? asset("storage/$folder/$file")) : null;
    }

    /** The app keeps the board for an hour: after a change it is counted again. */
    public static function refresh(?string $period = null): void
    {
        app(LeaderboardService::class)->clearCache($period);
        app(TrendingService::class)->clearCache();
    }

    // ----------------------------------------------------------------- the week

    /** "23 – 29 Oct": a week runs from Friday to Thursday. Old weeks with a broken name say that name. */
    public static function week(?string $period): string
    {
        if (!preg_match('/^(\d{4})-W(\d{1,2})$/', (string) $period, $part)) {
            return (string) $period;
        }
        $first = Carbon::now()->setISODate((int) $part[1], (int) $part[2])->subDays(3)->locale(app()->getLocale());
        $last = $first->copy()->addDays(6);

        return $first->translatedFormat($first->isSameMonth($last) ? 'j' : 'j M') . ' – ' . $last->translatedFormat($last->isSameYear(RaceClock::now()) ? 'j M' : 'j M Y');
    }

    /** Places in the race with votes, best first. Each says its rank, whether it shares its votes, and the rank of the week before. */
    public static function board(string $period, int $most = 10): Collection
    {
        $before = self::places()->active()->raced(RaceClock::lastClosedPeriod())->pluck('id')->flip();
        $places = self::places()->active()->with(['translations', 'category', 'zone'])->raced($period)->limit($most)->get();

        return $places->map(fn (Place $place, int $i) => (object) [
            'place' => $place, 'rank' => $i + 1, 'votes' => (int) $place->votes_count, 'tied' => $places->where('votes_count', $place->votes_count)->count() > 1,
            'before' => $before->has($place->id) ? $before[$place->id] + 1 : null,
        ]);
    }

    /** Votes in the last finished week, but no winner yet: the nightly job did not run and nobody opened Spots. */
    public static function unclosed(): bool
    {
        $last = RaceClock::lastClosedPeriod();

        return !PlaceWinner::where('period', $last)->exists() && self::places()->active()->raced($last)->first();
    }

    /** The last winner of all areas. */
    public static function champion(): ?PlaceWinner
    {
        return self::champions()->first(fn ($winner) => preg_match('/^\d{4}-W\d{2}$/', $winner->period));
    }

    /** Weeks written as the app writes them, newest first; then the old broken ones. */
    private static function champions(): Collection
    {
        return PlaceWinner::with('place.translations')->whereNull('zone_id')->orderByRaw("period like '____-W__' desc")->orderByDesc('period')->limit(5)->get();
    }

    // -------------------------------------------------------------------- votes

    /** @param  array{show: string, week: string, place: ?int, typed: string}  $with */
    public static function votes(array $with): Builder
    {
        return PlaceVote::with(['user', 'place.translations', 'place.zone'])->where('period', $with['week'])->when($with['show'] === 'out', fn ($q) => $q->where('is_flagged', 1))
            ->when($with['place'], fn ($q, $place) => $q->where('place_id', $place))
            ->when($with['typed'] !== '', fn ($q) => $q->where(fn ($any) => $any->whereIn('place_id', self::called($with['typed']))->orWhereIn('user_id', self::people($with['typed']))))->latest('id');
    }

    private static function people(string $typed): Builder
    {
        return People::named(User::query(), $typed, 'users')->select('users.id');
    }

    /** The weeks somebody voted in, newest first; this week always. */
    public static function weeks(): array
    {
        return PlaceVote::query()->distinct()->pluck('period')->push(RaceClock::period())->unique()->sortDesc()->take(26)->values()->all();
    }

    /** Everybody who voted, by the weeks they voted in. */
    public static function voters(string $typed): Builder
    {
        return User::query()->select('users.id', 'users.f_name', 'users.l_name', 'users.phone', 'users.image', 'users.status')
            ->selectSub(PlaceVote::query()->selectRaw('count(distinct period)')->whereColumn('user_id', 'users.id')->where('is_flagged', 0), 'weeks')
            ->selectSub(PlaceVote::query()->selectRaw('max(period)')->whereColumn('user_id', 'users.id'), 'last_week')
            ->selectSub(PlacePrize::query()->selectRaw('count(*)')->whereColumn('user_id', 'users.id'), 'won')
            ->whereIn('users.id', PlaceVote::query()->select('user_id'))->when($typed !== '', fn ($q) => $q->whereIn('users.id', self::people($typed)))
            ->orderByDesc('weeks')->orderBy('users.id');
    }

    // ------------------------------------------------------ reviews, sent-in places

    /** Reported: somebody complained and nobody of the team has looked yet. */
    public static function reviews(string $show, string $typed = ''): Builder
    {
        $reported = PlaceVoteReport::query()->select('vote_id');

        return PlaceReview::with(['user', 'place.translations'])->when($show === 'reported', fn ($q) => $q->whereIn('id', $reported))->when($show === 'hidden', fn ($q) => $q->where('is_flagged', 1))
            ->when($typed !== '', fn ($q) => $q->where(fn ($any) => $any->where('review', 'like', '%' . addcslashes($typed, '%_\\') . '%')->orWhereIn('place_id', self::called($typed))->orWhereIn('user_id', self::people($typed))))->latest('id');
    }

    public static function ideas(string $show): Builder
    {
        return PlaceSubmission::with(['user', 'category', 'approvedPlace.translations'])->where('status', ['waiting' => 'pending', 'accepted' => 'approved', 'refused' => 'rejected'][$show])->latest('id');
    }

    /** @return array{reviews: int, ideas: int} what waits for somebody */
    public static function waiting(): array
    {
        return ['reviews' => self::reviews('reported')->count(), 'ideas' => self::ideas('waiting')->count()];
    }

    // ----------------------------------------------------------- winners, vouchers

    /** used, over or open */
    public static function voucher(PlacePrize $prize): string
    {
        return $prize->status === PlacePrize::STATUS_REDEEMED ? 'used' : ($prize->isExpired() ? 'over' : 'open');
    }

    public static function vouchers(string $show, string $typed = ''): Builder
    {
        $typed = trim($typed);

        return PlacePrize::with(['user', 'place.translations'])
            ->when($show === 'open', fn ($q) => $q->active())->when($show === 'used', fn ($q) => $q->where('status', PlacePrize::STATUS_REDEEMED))
            ->when($show === 'over', fn ($q) => $q->where('status', '!=', PlacePrize::STATUS_REDEEMED)->where(fn ($any) => $any->where('status', PlacePrize::STATUS_EXPIRED)->orWhere('expires_at', '<=', now())))
            // A code is read aloud with or without its dash.
            ->when($typed !== '', fn ($q) => $q->where(fn ($any) => $any->whereRaw("replace(code, '-', '') like ?", ['%' . addcslashes(strtoupper(preg_replace('/[\s\-]/', '', $typed)), '%_\\') . '%'])->orWhereIn('place_id', self::called($typed))->orWhereIn('user_id', self::people($typed))))->latest('id');
    }

    // -------------------------------------------------------------------- rules

    /** Every change to the rules, kept as they were always kept. */
    public static function saveRules(array $said): void
    {
        $before = Settings::raceValues();
        Helpers::businessUpdateOrInsert(['key' => Settings::RACE_KEY], ['value' => json_encode($said + $before)]);
        Cache::forget(Settings::RACE_KEY);
        self::refresh();
        if (!$before['open'] && ($said['open'] ?? false)) {
            CommunityPushes::spotsOpened();
        }
    }
}
