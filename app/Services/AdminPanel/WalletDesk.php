<?php

namespace App\Services\AdminPanel;

use App\Models\Admin;
use App\Support\MoneyRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/** What went into and out of customers' wallets, and their points (AD-6). */
class WalletDesk
{
    public const PER_PAGE = 30;
    public const OF = ['money' => 'wallet_transactions', 'points' => 'loyalty_point_transactions'];

    /** @param  array{user: ?int, type: ?string, typed: string}  $with */
    public static function moves(string $of, array $with, ?MoneyRange $range = null): Builder
    {
        return DB::table(self::OF[$of] . ' as m')->join('users as u', 'u.id', '=', 'm.user_id')
            // The page of one person asked already whether they may be seen.
            ->when($with['user'], fn ($q, $user) => $q->where('m.user_id', $user), fn ($q) => $q->when(Scope::adminZone(), fn ($q, $zone) => $q->where('u.zone_id', $zone)))
            ->when($with['type'], fn ($q, $type) => $q->where('m.transaction_type', $type))
            ->when($range && $range->key !== 'all', fn ($q) => $q->whereBetween('m.created_at', $range->stored()))
            ->when($with['typed'] !== '', fn ($q) => $q->whereIn('m.user_id', CustomerDesk::named(\App\Models\User::withoutGlobalScopes(), $with['typed'])->select('users.id')));
    }

    public static function rows(Builder $moves): Builder
    {
        return $moves->select('m.*', 'u.f_name', 'u.l_name', 'u.phone')->orderByDesc('m.id');
    }

    /** @return array{in: float, out: float, many: int} */
    public static function sums(string $of, Builder $moves): array
    {
        $sum = $moves->selectRaw('SUM(m.credit' . ($of === 'money' ? ' + m.admin_bonus' : '') . ') AS came, SUM(m.debit) AS went, COUNT(*) AS many')->first();

        return ['in' => (float) $sum->came, 'out' => (float) $sum->went, 'many' => (int) $sum->many];
    }

    /** What customers have now. @return array{sum: float, many: int} */
    public static function held(string $of): array
    {
        $column = $of === 'money' ? 'wallet_balance' : 'loyalty_point';
        $held = DB::table('users')->where($column, '>', 0)->when(Scope::adminZone(), fn ($q, $zone) => $q->where('zone_id', $zone))->selectRaw("SUM($column) AS sum, COUNT(*) AS many")->first();

        return ['sum' => (float) $held->sum, 'many' => (int) $held->many];
    }

    /** The kinds of movement there are. @return array<string, string> */
    public static function types(string $of): array
    {
        return DB::table(self::OF[$of])->whereNotNull('transaction_type')->distinct()->orderBy('transaction_type')->pluck('transaction_type')->mapWithKeys(fn ($type) => [$type => self::word($of, $type)])->all();
    }

    public static function word(string $of, ?string $type): string
    {
        $key = 'admin.move_' . ($of === 'points' && $type === 'order_place' ? 'earned' : Str::snake((string) $type));

        return Lang::has($key) ? __($key) : Str::headline((string) $type);
    }

    /** What a movement is about: its order, or what the person who gave it wrote. @return array{order: ?int, words: string} */
    public static function about(object $move): array
    {
        $said = trim((string) $move->reference);
        if (preg_match('/^(?:late_order_)?(\d{1,18})$/', $said, $found) && $move->transaction_type !== 'referrer' && ($move->transaction_type !== 'add_fund_by_admin' || str_starts_with($said, 'late_order_'))) {
            return ['order' => (int) $found[1], 'words' => str_starts_with($said, 'late_order_') ? __('admin.move_late') : ''];
        }

        // Numbers of the bank or of another movement tell nobody anything.
        return ['order' => null, 'words' => in_array($move->transaction_type, ['add_fund_by_admin', 'add_fund'], true) ? $said : ''];
    }

    /** Names of who put money in. */
    public static function by(iterable $moves): Collection
    {
        $ids = collect($moves)->pluck('admin_id')->filter()->unique();

        return $ids->isEmpty() ? collect() : Admin::withoutGlobalScopes()->whereIn('id', $ids)->get()->mapWithKeys(fn ($admin) => [$admin->id => OrderBoard::name($admin)]);
    }
}
