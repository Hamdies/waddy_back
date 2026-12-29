<?php

namespace App\Services\AdminPanel;

use App\Models\Level;
use App\Models\LevelPrize;
use App\Models\User;
use App\Models\UserChallenge;
use App\Models\UserLevelPrize;
use App\Models\XpChallenge;
use App\Models\XpSetting;
use App\Models\XpTransaction;
use App\Services\StoreOrderBoard;
use App\Services\XpService;
use App\Support\AppClock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

/**
 * XP, levels and challenges as Waddy works with them (AD-7). They count in every zone, so people of
 * one zone read them; of the customers they see those of their zone.
 */
class XpDesk
{
    /** What a level can give and the app knows how to hand over. */
    public const PRIZES = ['free_delivery', 'discount', 'wallet_credit', 'badge'];

    /** What a challenge can ask for and an order can finish. */
    public const CHALLENGES = ['complete_order', 'min_order_amount', 'multiple_orders', 'new_store'];

    public const SHOWS = ['all', 'week', 'few', 'refunded'];

    /** The most XP somebody gives at once. */
    public const MOST = 10000;

    /** More XP than this for each delivered order stands out: about five times a usual one. */
    private const MUCH = 100;

    /** Rules that are a number => [what counts while nobody set it, the most, whole numbers only]. */
    public const RULES = [
        'xp_per_order' => [20, 1000, true], 'xp_per_currency_unit' => [0.1, 10, false], 'xp_per_review' => [30, 1000, true],
        'streak_bonus_xp' => [10, 1000, true], 'xp_signup_bonus' => [50, 1000, true], 'xp_referral_bonus' => [50, 1000, true],
        'multiplier_food' => [1.0, 10, false], 'multiplier_grocery' => [1.0, 10, false],
    ];

    // --------------------------------------------------------------------- words

    /** "Free delivery on orders over EGP 100" */
    public static function gives(LevelPrize $prize): string
    {
        $amount = StoreOrderBoard::exact((float) $prize->value);
        $said = match ($prize->prize_type) {
            'free_delivery' => __('admin.xp_gives_delivery'), 'discount' => __('admin.xp_gives_discount', ['amount' => $amount]),
            'wallet_credit' => __('admin.xp_gives_wallet', ['amount' => $amount]), 'badge' => __('admin.xp_gives_badge'), default => __('admin.xp_gives_nothing'),
        };
        if (!in_array($prize->prize_type, ['free_delivery', 'discount'], true)) {
            return $said;
        }
        $kinds = array_filter((array) $prize->applicable_modules);

        return implode(' · ', array_filter([
            $said, $prize->min_order_amount > 0 ? __('admin.xp_gives_over', ['amount' => StoreOrderBoard::exact((float) $prize->min_order_amount)]) : null,
            $kinds ? implode(__('panel.comma'), array_map(fn ($id) => StoreDesk::kind((int) $id), $kinds)) : null,
        ]));
    }

    /** A prize nobody can use: a kind the app does not hand over, or money without an amount. */
    public static function broken(LevelPrize $prize): bool
    {
        return !in_array($prize->prize_type, self::PRIZES, true) || (in_array($prize->prize_type, ['discount', 'wallet_credit'], true) && !($prize->value > 0));
    }

    /** "Spend EGP 250 within 7 days" */
    public static function asks(XpChallenge $challenge): string
    {
        $with = $challenge->conditions ?? [];

        return match ($challenge->challenge_type) {
            'complete_order' => __('admin.xp_asks_order'),
            'min_order_amount' => __('admin.xp_asks_spend', ['amount' => StoreOrderBoard::exact((float) ($with['min_amount'] ?? 250))]),
            'multiple_orders' => trans_choice('admin.xp_asks_orders', (int) ($with['order_count'] ?? 2), ['count' => (int) ($with['order_count'] ?? 2)]),
            'new_store' => __('admin.xp_asks_new'),
            default => __('admin.xp_asks_nothing'),
        };
    }

    /** The line the app shows when nobody wrote one. Without the marks that keep a price in order on a page. */
    public static function line(XpChallenge $challenge, string $language): string
    {
        $now = app()->getLocale();
        app()->setLocale($language);
        try {
            return preg_replace('/[\x{200E}\x{200F}\x{2066}-\x{2069}]/u', '', self::asks($challenge));
        } finally {
            app()->setLocale($now);
        }
    }

    /** "24 hours", "7 days" */
    public static function time(int $hours): string
    {
        return $hours >= 48 && $hours % 24 === 0 ? trans_choice('admin.xp_days', $hours / 24, ['count' => $hours / 24]) : trans_choice('admin.xp_hours', $hours, ['count' => $hours]);
    }

    /** Where the XP came from. */
    public static function source(XpTransaction $move): string
    {
        $key = 'admin.xp_from_' . explode(':', $move->xp_source)[0]; // Spots write the week behind it

        return Lang::has($key) ? __($key) : __('admin.xp_from_other');
    }

    /** The line under it: what was bought, or what somebody of Waddy wrote. */
    public static function about(XpTransaction $move): string
    {
        return match ($move->xp_source) {
            'item_purchase' => explode(' — ', (string) $move->description)[0], 'admin_manual' => (string) $move->description,
            'completion_bonus', 'refund_reversal' => $move->reference_id ? __('admin.move_order', ['id' => $move->reference_id]) : '',
            'daily_challenge', 'weekly_challenge' => preg_replace('/^Completed: /', '', (string) $move->description),
            'level_up' => __('admin.xp_level', ['level' => $move->reference_id]),
            default => '',
        };
    }

    // -------------------------------------------------------------------- levels

    /** Customers on each level: [level number => how many]. */
    public static function here(): array
    {
        return self::customers()->where('users.total_xp', '>', 0)->toBase()->groupBy('users.level')->selectRaw('users.level, COUNT(*) AS many')->pluck('many', 'level')->all();
    }

    /** How many customers have each prize and did not use it yet. */
    public static function held(): array
    {
        return UserLevelPrize::whereIn('status', ['unlocked', 'claimed'])->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->groupBy('level_prize_id')->selectRaw('level_prize_id, COUNT(*) AS many')->pluck('many', 'level_prize_id')->all();
    }

    /** The levels around one: it starts after the one below and before the one above. @return array{0: ?Level, 1: ?Level} */
    public static function around(Level $level): array
    {
        return [Level::where('level_number', '<', $level->level_number)->orderByDesc('level_number')->first(), Level::where('level_number', '>', $level->level_number)->orderBy('level_number')->first()];
    }

    // ----------------------------------------------------------------- customers

    private static function customers(): Builder
    {
        return User::query()->when(Scope::adminZone(), fn ($q, $zone) => $q->where('users.zone_id', $zone));
    }

    private static function orders(string $status)
    {
        return DB::table('orders')->where('is_guest', 0)->whereNotNull('user_id')->where('order_status', $status)->groupBy('user_id')->selectRaw('user_id, COUNT(*) AS many');
    }

    /** Customers with XP. "week" are the most this week, "few" have much XP for few orders, "refunded" had two refunds or more. */
    public static function people(string $show, string $typed): LengthAwarePaginator
    {
        $query = self::customers()->select('users.*')->when($typed !== '', fn ($q) => CustomerDesk::named($q, $typed));
        match ($show) {
            'week' => $query->join('xp_season_scores as s', 's.user_id', '=', 'users.id')->where('s.period_type', 'weekly')->where('s.period', AppClock::weekPeriod())->where('s.xp_earned', '>', 0)->addSelect('s.xp_earned as more')->orderByDesc('s.xp_earned'),
            'few' => $query->leftJoinSub(self::orders('delivered'), 'o', 'o.user_id', '=', 'users.id')->where('users.total_xp', '>', 2 * self::MUCH)
                ->whereRaw('users.total_xp > ? * CASE WHEN o.many > 1 THEN o.many ELSE 1 END', [self::MUCH])->selectRaw('COALESCE(o.many, 0) AS more')->orderByRaw('users.total_xp / CASE WHEN o.many > 1 THEN o.many ELSE 1 END DESC'),
            'refunded' => $query->joinSub(self::orders('refunded'), 'o', 'o.user_id', '=', 'users.id')->where('o.many', '>=', 2)->addSelect('o.many as more')->orderByDesc('o.many'),
            default => $query->where('users.total_xp', '>', 0)->orderByDesc('users.total_xp'),
        };

        return $query->orderBy('users.id')->paginate(CustomerDesk::PER_PAGE)->withQueryString();
    }

    /** One customer's XP: the level, what is missing for the next one, prizes, challenges and every movement. */
    public static function of(User $user): array
    {
        $moves = XpTransaction::where('user_id', $user->id)->orderByDesc('id')->paginate(20)->withQueryString();

        return [
            'on' => XpSetting::isEnabled(), 'way' => $user->xp_progress, 'level' => Level::where('level_number', $user->level)->first(), 'moves' => $moves,
            'by' => self::names($moves->getCollection()),
            'prizes' => UserLevelPrize::where('user_id', $user->id)->with('prize.level')->orderByDesc('id')->limit(30)->get()->filter(fn ($won) => $won->prize),
            'challenges' => $user->userChallenges()->with('challenge')->orderByDesc('id')->limit(5)->get()->filter(fn ($taken) => $taken->challenge),
        ];
    }

    /** @return array<int, string> who of Waddy gave it */
    private static function names(Collection $moves): array
    {
        return DB::table('admins')->whereIn('id', $moves->pluck('admin_id')->filter()->unique())->get(['id', 'f_name', 'l_name'])->mapWithKeys(fn ($admin) => [$admin->id => trim("$admin->f_name $admin->l_name")])->all();
    }

    /** Null while XP is switched off. The customer reads the reason in the app. */
    public static function give(User $user, int $amount, string $why): ?XpTransaction
    {
        // Without a number: with the admin's one, the second time counted as the first and nothing came.
        $given = XpService::addXp($user, 'admin_manual', $amount, 'admin', null, $why);
        $given?->forceFill(['admin_id' => auth('admin')->id()])->save();

        return $given;
    }

    /** ready, taken, used or over */
    public static function won(UserLevelPrize $won): string
    {
        return match (true) {
            $won->status === 'used' => 'used', $won->status === 'expired' || $won->isExpired() => 'over', $won->status === 'claimed' => 'taken', default => 'ready',
        };
    }

    /** running, done, taken or over */
    public static function went(UserChallenge $taken): string
    {
        return match (true) {
            $taken->status === 'claimed' => 'taken', $taken->status === 'completed' => 'done', $taken->status === 'expired' || $taken->isExpired() => 'over', default => 'running',
        };
    }

    // --------------------------------------------------------------------- rules

    public static function rules(): array
    {
        $kept = XpSetting::all_settings();
        $ends = rescue(fn () => ($kept['multiplier_event_ends_at'] ?? null) ? Carbon::parse($kept['multiplier_event_ends_at']) : null, null, false);

        $numbers = [];
        foreach (self::RULES as $key => [$usual]) {
            $numbers[$key] = (string) round((float) ($kept[$key] ?? $usual), 4);
        }

        return $numbers + [
            'on' => XpSetting::isEnabled(), 'happy' => (string) ($kept['multiplier_event_active'] ?? '0') === '1' && !$ends?->isPast(), 'times' => PromoDesk::number((float) ($kept['multiplier_event_multiplier'] ?? 2) ?: 2), 'ends' => $ends,
        ];
    }
}
