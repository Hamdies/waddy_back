<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Services\AdminPanel\Resources\Spots;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\PlacesToVisit\Entities\Scopes\SurfaceScope;
use Modules\PlacesToVisit\Services\LeaderboardService;
use Modules\PlacesToVisit\Services\RaceClock;

/** Page registry, nav badges, the home of Spots and the Spots jobs. */
class Panel
{
    public const RESOURCES = [
        'orders' => Resources\OrdersResource::class,
        'couriers' => Resources\CouriersResource::class,
        'zones' => Resources\ZonesResource::class,
        'merchants' => Resources\MerchantsResource::class,
        'verification' => Resources\VerificationResource::class,
        'products' => Resources\ProductsResource::class,
        'reviews' => Resources\ReviewsResource::class,
        'promotions' => Resources\PromotionsResource::class,
        'customers' => Resources\CustomersResource::class,
        'admins' => Resources\AdminsResource::class,
        'payouts' => Resources\PayoutsResource::class,
        'spotPlaces' => Spots\PlacesResource::class,
        'spotVotes' => Spots\VotesResource::class,
        'spotReviews' => Spots\ReviewsResource::class,
        'spotSubmissions' => Spots\SubmissionsResource::class,
        'spotWinners' => Spots\WinnersResource::class,
        'spotPrizes' => Spots\PrizesResource::class,
        'spotVoters' => Spots\VotersResource::class,
    ];

    public static function resource(string $key): ?Resource
    {
        $class = self::RESOURCES[$key] ?? null;
        return $class ? app($class) : null;
    }

    public static function allowed(string $key): bool
    {
        if ($key === 'settings') {
            return Helpers::module_permission_check('settings') || Helpers::module_permission_check('business_settings');
        }
        if ($key === 'spots') {
            return Helpers::module_permission_check('spots');
        }
        $resource = self::resource($key);
        return $resource && ($resource->permission === null || Helpers::module_permission_check($resource->permission));
    }

    /** Config for every page this admin may open. */
    public static function config(): array
    {
        $out = [];
        foreach (array_keys(self::RESOURCES) as $key) {
            if (self::allowed($key)) {
                $out[$key] = self::resource($key)->config();
            }
        }
        return $out;
    }

    // ------------------------------------------------------------- badges

    public static function counts(string $mod): array
    {
        $c = [];
        $count = fn ($key, $code, $m = null) => self::allowed($key) ? self::resource($key)->statusCount($m ?? $mod, $code) : 0;

        if ($mod !== 'spots') {
            $c['orders'] = $count('orders', 'new') + $count('orders', 'preparing') + $count('orders', 'onway');
            $c['newOrders'] = $count('orders', 'new');
            $c['merchants'] = $count('merchants', 'pending');
            $c['products'] = $count('products', 'out');
            $c['payouts'] = $count('payouts', 'pending');
            $c['verification'] = $count('verification', 'pending');
            $c['refunds'] = $count('orders', 'refundreq');
            $c['latestOrder'] = (int) self::orders($mod)->max('o.id');
        }
        $c['spotVotes'] = !self::allowed('spots') ? 0 : (int) DB::table('place_votes')->where('period', RaceClock::period())->where('is_flagged', 0)->count();
        $c['spotReviews'] = $count('spotReviews', 'flagged', 'all');
        $c['spotSubmissions'] = $count('spotSubmissions', 'pending', 'all');
        $c['spotPrizes'] = $count('spotPrizes', 'active', 'all');
        return $c;
    }

    /** Orders in a module, within the admin's zone. */
    private static function orders(string $mod): Builder
    {
        $q = DB::table('orders as o')->join('stores as s', 's.id', '=', 'o.store_id');
        if ($zone = Scope::adminZone()) {
            $q->where('s.zone_id', $zone);
        }
        $ids = Scope::ids($mod);
        return $ids === null ? $q : $q->whereIn('o.module_id', $ids ?: [0]);
    }

    // --------------------------------------------------------- spots home

    private static function spotsPlaces(): Builder
    {
        return DB::table('places as p')->join('place_categories as pc', 'pc.id', '=', 'p.category_id')->where('pc.surface', SurfaceScope::SPOTS);
    }

    /** Active places with this week's (unflagged) votes, ranked competition style. */
    private static function board(string $period): array
    {
        $rows = self::spotsPlaces()
            ->leftJoin('place_translations as pt', fn ($j) => $j->on('pt.place_id', '=', 'p.id')->where('pt.locale', 'en'))
            ->leftJoin('place_zones as pz', 'pz.id', '=', 'p.zone_id')
            ->where('p.is_active', 1)
            ->select('p.id', 'pt.title', 'pz.name as zone', 'pc.name as category')
            ->selectRaw('(select count(*) from place_votes v where v.place_id = p.id and v.period = ? and v.is_flagged = 0) as votes', [$period])
            ->orderByDesc('votes')->orderBy('p.id')->get();
        $votes = $rows->pluck('votes')->all();
        return $rows->map(function ($r) use ($votes) {
            $rank = 1 + count(array_filter($votes, fn ($v) => $v > $r->votes));
            $tied = count(array_filter($votes, fn ($v) => $v == $r->votes)) > 1;
            return ['id' => $r->id, 'name' => $r->title ?: '#' . $r->id, 'zone' => $r->zone, 'category' => $r->category, 'votes' => (int) $r->votes, 'rank' => $rank, 'tied' => $tied];
        })->all();
    }

    public static function spotsHome(): array
    {
        $period = RaceClock::period();
        $lock = RaceClock::lockTime();
        $board = self::board($period);
        $prev = collect(self::board(RaceClock::lastClosedPeriod()))->filter(fn ($p) => $p['votes'] > 0)->keyBy('id');
        $top = array_values(array_filter($board, fn ($p) => $p['votes'] > 0));

        $winner = DB::table('place_winners as w')
            ->leftJoin('place_translations as pt', fn ($j) => $j->on('pt.place_id', '=', 'w.place_id')->where('pt.locale', 'en'))
            ->leftJoin('places as p', 'p.id', '=', 'w.place_id')
            ->leftJoin('place_zones as pz', 'pz.id', '=', 'p.zone_id')
            ->whereNull('w.zone_id')->whereRaw("w.period regexp '^[0-9]{4}-W[0-9]{2}$'")
            ->orderByDesc('w.period')->first(['w.id', 'w.period', 'w.place_id', 'pt.title', 'pz.name as zone']);
        $winners = $winner ? DB::table('place_prizes as z')->leftJoin('users as u', 'u.id', '=', 'z.user_id')
            ->where('z.place_winner_id', $winner->id)->orderBy('z.id')
            ->get(['z.id', 'z.code', 'z.status', 'z.expires_at', 'u.f_name', 'u.l_name', 'u.image'])
            ->map(fn ($z) => ['id' => $z->id, 'name' => trim($z->f_name . ' ' . $z->l_name) ?: '—', 'code' => $z->code, 'img' => Images::url('profile', $z->image),
                'status' => $z->status === 'active' && $z->expires_at && Carbon::parse($z->expires_at)->isPast() ? 'expired' : $z->status])->all() : [];

        $prizes = DB::table('place_prizes')->selectRaw("sum(status = 'active' and (expires_at is null or expires_at >= now())) as a, sum(status = 'redeemed') as r, sum(status = 'expired' or (status = 'active' and expires_at < now())) as e")->first();

        $ratedVotes = DB::table('place_votes')->where('period', $period)->whereNotNull('rating')->count();
        $malformed = DB::table('place_winners')->whereRaw("period not regexp '^[0-9]{4}-W[0-9]{2}$'")->pluck('period')->unique()->values()->all();

        return [
            'period' => $period,
            'lock' => $lock->toIso8601String(),
            'tz' => RaceClock::timezone(),
            'rules' => [
                'winners' => (int) config('placestovisit.prize.winners_per_week'),
                'cooldown' => (int) config('placestovisit.prize.winner_cooldown_days'),
                'validity' => (int) config('placestovisit.prize.validity_days'),
                'enabled' => (bool) config('placestovisit.prize.enabled'),
            ],
            'finalHoursGap' => (int) config('placestovisit.race.final_hours_gap', 3),
            'totalVotes' => array_sum(array_column($board, 'votes')),
            'places' => count($board),
            'gap' => count($top) > 1 ? $top[0]['votes'] - $top[1]['votes'] : ($top[0]['votes'] ?? 0),
            'board' => array_map(fn ($p) => $p + ['prevRank' => $prev[$p['id']]['rank'] ?? null], array_slice($top ?: $board, 0, 8)),
            'tieTop' => collect(array_slice($top, 0, 3))->contains('tied', true),
            'draw' => $winner ? [
                'id' => $winner->id, 'period' => $winner->period, 'place' => $winner->title, 'zone' => $winner->zone,
                'pool' => (int) DB::table('place_draw_entrants')->where('place_winner_id', $winner->id)->max('total_entrants'),
                'winners' => $winners,
            ] : null,
            'vouchers' => ['active' => (int) $prizes->a, 'redeemed' => (int) $prizes->r, 'expired' => (int) $prizes->e],
            'queue' => [
                'reviews' => Panel::resource('spotReviews')->statusCount('all', 'flagged'),
                'submissions' => Panel::resource('spotSubmissions')->statusCount('all', 'pending'),
                'votes' => DB::table('place_votes')->where('is_flagged', 1)->count(),
            ],
            'jobs' => self::jobs(),
            'health' => [
                'tieBreakEmpty' => $ratedVotes === 0,
                'malformed' => $malformed,
            ],
        ];
    }

    // --------------------------------------------------------------- jobs

    public const JOBS = [
        'placestovisit:close-week' => ['when' => 'Fri 00:10', 'desc' => 'jobClose'],
        'placestovisit:final-hours-push' => ['when' => 'Thu 21:00', 'desc' => 'jobFinal'],
        'placestovisit:expire-prizes' => ['when' => 'hourly', 'desc' => 'jobExpire'],
        'leaderboard:clear-cache' => ['when' => 'onDemand', 'desc' => 'jobCache'],
    ];

    public static function jobs(): array
    {
        $lock = RaceClock::lockTime();
        $next = [
            'placestovisit:close-week' => $lock->copy()->addMinutes(10),
            'placestovisit:final-hours-push' => $lock->copy()->subHours(3),
            'placestovisit:expire-prizes' => now()->addHour()->startOfHour(),
            'leaderboard:clear-cache' => null,
        ];
        return collect(self::JOBS)->map(fn ($job, $name) => $job + ['name' => $name, 'next' => $next[$name]?->toIso8601String()])->values()->all();
    }

    /** @return array{ok: bool, message: string} */
    public static function runJob(string $name): array
    {
        if (!isset(self::JOBS[$name])) {
            return ['ok' => false, 'message' => translate('messages.not_found')];
        }
        if ($name === 'leaderboard:clear-cache') {
            app(LeaderboardService::class)->clearCache();
            app(LeaderboardService::class)->clearRecentWinnersCache();
            return ['ok' => true, 'message' => 'Leaderboard caches cleared'];
        }
        if ($name === 'placestovisit:close-week') {
            $last = RaceClock::lastClosedPeriod();
            if (DB::table('place_winners')->where('period', $last)->exists()) {
                return ['ok' => false, 'message' => "Week {$last} is already closed and week " . RaceClock::period() . ' is still running. close-week only closes finished weeks.'];
            }
        }
        Artisan::call($name);
        $output = trim(Artisan::output());
        return ['ok' => true, 'message' => Str::limit($output ?: 'Done', 200)];
    }
}
