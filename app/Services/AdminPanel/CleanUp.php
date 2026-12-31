<?php

namespace App\Services\AdminPanel;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Old rows that nobody needs any more, in groups with plain names (AD-8). Only the tables on this list are ever
 * cleaned, and only their old rows: orders, stores, people, products, money and settings are not here on purpose.
 */
class CleanUp
{
    /** Days a row can be kept. The apps show messages for 15 days, so a month is the least. */
    public const AGES = [30, 90, 180, 365];

    public const USUAL = 90;

    /** group => table => the column that says how old a row is */
    public const GROUPS = [
        'carts' => ['carts' => 'updated_at'],
        'notices' => ['user_notifications' => 'updated_at'],
        'trail' => ['delivery_histories' => 'updated_at', 'order_tracking_logs' => 'updated_at', 'track_deliverymen' => 'updated_at', 'live_activity_tokens' => 'updated_at'],
        'codes' => ['phone_verifications' => 'updated_at', 'email_verifications' => 'updated_at', 'password_resets' => 'created_at'],
        'signins' => ['oauth_access_tokens' => 'expires_at', 'oauth_refresh_tokens' => 'expires_at'],
        'errors' => ['failed_jobs' => 'failed_at', 'websockets_statistics_entries' => 'updated_at'],
    ];

    private const AT_ONCE = 2000;

    /** One press works this many seconds at most; the page then says how much is left. */
    private const SECONDS = 20;

    /** @return array<string, array<int, int>> group => days => how many rows are older */
    public static function counts(): array
    {
        $counts = [];
        foreach (self::GROUPS as $group => $tables) {
            $counts[$group] = array_fill_keys(self::AGES, 0);
            foreach (self::here($tables) as $table => $column) {
                $query = self::rows($table);
                foreach (self::AGES as $days) {
                    $query->selectRaw("sum(case when $column < ? then 1 else 0 end) as older_$days", [now()->subDays($days)]);
                }
                $row = $query->first();
                foreach (self::AGES as $days) {
                    $counts[$group][$days] += (int) $row->{"older_$days"};
                }
            }
        }

        return $counts;
    }

    /** @return array{int, bool} how many rows went, and whether all of them did */
    public static function clean(array $groups, int $days, ?int $admin): array
    {
        $before = now()->subDays($days);
        $end = microtime(true) + self::SECONDS;
        $all = 0;
        $done = true;
        foreach (array_intersect_key(self::GROUPS, array_flip($groups)) as $group => $tables) {
            $gone = 0;
            try {
                foreach (self::here($tables) as $table => $column) {
                    $old = self::rows($table)->where($column, '<', $before);
                    do {
                        if (microtime(true) > $end) {
                            $done = false;
                            break 2;
                        }
                        $many = (clone $old)->limit(self::AT_ONCE)->delete();
                        $gone += $many;
                    } while ($many === self::AT_ONCE);
                }
            } finally { // what is gone is written down, also when a later table fails
                if ($gone && Schema::hasTable('setting_changes')) {
                    DB::table('setting_changes')->insert(['admin_id' => $admin, 'key' => "clean_$group", 'old' => (string) $days, 'new' => (string) $gone, 'created_at' => now()]);
                }
            }
            $all += $gone;
        }

        return [$all, $done];
    }

    /** Who cleaned what, newest first. */
    public static function history(int $most = 20): Collection
    {
        if (!Schema::hasTable('setting_changes')) {
            return collect();
        }

        return DB::table('setting_changes')->leftJoin('admins', 'admins.id', '=', 'setting_changes.admin_id')->whereIn('key', array_map(fn ($group) => "clean_$group", array_keys(self::GROUPS)))
            ->orderByDesc('setting_changes.id')->limit($most)->get(['setting_changes.*', 'f_name', 'l_name'])
            ->map(fn ($row) => (object) ['group' => substr($row->key, 6), 'days' => (int) $row->old, 'many' => (int) $row->new, 'who' => trim("$row->f_name $row->l_name"), 'at' => \Illuminate\Support\Carbon::parse($row->created_at)]);
    }

    private static function rows(string $table): Builder
    {
        $rows = DB::table($table);

        // The newest place of each rider is where the map shows them, however old it is.
        return $table === 'delivery_histories' ? $rows->whereNotIn('id', DB::table($table)->groupBy('delivery_man_id')->selectRaw('max(id) as id')->pluck('id')) : $rows;
    }

    /** Some of these come with a package or a later version. */
    private static function here(array $tables): array
    {
        return array_filter($tables, fn ($table) => Schema::hasTable($table), ARRAY_FILTER_USE_KEY);
    }
}
