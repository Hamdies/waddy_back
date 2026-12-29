<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Models\User;
use App\Models\DeliveryMan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** What customers wrote about Waddy's riders (AD-6). */
class RiderReviewDesk
{
    public const PER_PAGE = 20;
    public const SHOWS = ['all', 'low', 'hidden'];
    public const ALL = ['show' => 'all', 'rider' => null, 'star' => null, 'typed' => ''];

    private const STATES = ['low' => 'r.rating <= 3', 'hidden' => 'r.status = 0'];

    /** @param  array{show: string, rider: ?int, star: ?int, typed: string}  $with */
    public static function filtered(array $with, bool $all = false): Builder
    {
        $query = DB::table('d_m_reviews as r')->join('delivery_men as d', 'd.id', '=', 'r.delivery_man_id')->whereNull('d.store_id')
            ->when(Scope::adminZone(), fn ($q, $zone) => $q->where('d.zone_id', $zone))->when($with['rider'], fn ($q, $rider) => $q->where('r.delivery_man_id', $rider));
        if ($with['typed'] !== '') {
            preg_match('/^#?(\d{1,9})$/', $with['typed'], $number)
                ? $query->where('r.order_id', (int) $number[1])
                : $query->where(fn ($q) => $q->where('r.comment', 'like', '%' . addcslashes($with['typed'], '%_\\') . '%')
                    ->orWhereIn('r.delivery_man_id', People::named(DeliveryMan::withoutGlobalScopes(), $with['typed'], 'delivery_men')->select('delivery_men.id'))
                    ->orWhereIn('r.user_id', People::named(User::withoutGlobalScopes(), $with['typed'], 'users')->select('users.id')));
        }
        if ($all) {
            return $query;
        }

        return $query->when(self::STATES[$with['show']] ?? null, fn ($q, $state) => $q->whereRaw($state))->when($with['star'], fn ($q, $star) => $q->where('r.rating', $star));
    }

    /** @return array{stars: array<int, int>, total: int, average: float, count: array<string, int>} */
    public static function numbers(array $with): array
    {
        $rows = self::filtered($with, true)->selectRaw('r.rating, COUNT(*) as many, SUM(CASE WHEN r.status = 0 THEN 1 ELSE 0 END) as hidden')->groupBy('r.rating')->get();
        $stars = array_combine(range(5, 1), array_map(fn ($star) => (int) $rows->where('rating', $star)->sum('many'), range(5, 1)));
        $total = array_sum($stars);

        return ['stars' => $stars, 'total' => $total, 'average' => $total ? collect($stars)->map(fn ($many, $star) => $many * $star)->sum() / $total : 0.0,
            'count' => ['all' => $total, 'low' => $stars[3] + $stars[2] + $stars[1], 'hidden' => (int) $rows->sum('hidden')]];
    }

    public static function rows(array $with): Builder
    {
        return self::filtered($with)->leftJoin('users as u', 'u.id', '=', 'r.user_id')->orderByDesc('r.id')
            ->select('r.id', 'r.rating', 'r.comment', 'r.order_id', 'r.created_at', 'r.status', 'r.attachment', 'r.user_id', 'r.delivery_man_id', 'u.f_name', 'u.l_name', 'd.f_name as rider_first', 'd.l_name as rider_last');
    }

    public static function present(object $row): object
    {
        $row->who = trim("$row->f_name $row->l_name");
        $row->rider = trim("$row->rider_first $row->rider_last");
        $row->rating = max(0, min(5, (int) $row->rating));
        $row->photos = collect(json_decode((string) $row->attachment, true) ?: [])
            ->map(fn ($photo) => Helpers::get_full_url('review', basename((string) (is_array($photo) ? $photo['img'] ?? '' : $photo)), is_array($photo) ? $photo['storage'] ?? 'public' : 'public'))->all();

        return $row;
    }

    public static function page(array $with): LengthAwarePaginator
    {
        return self::rows($with)->paginate(self::PER_PAGE)->withQueryString()->through(self::present(...));
    }

    public static function turn(int $id, bool $on): void
    {
        abort_unless(self::filtered(self::ALL)->where('r.id', $id)->exists(), 404);
        DB::table('d_m_reviews')->where('id', $id)->update(['status' => (int) $on, 'updated_at' => now()]);
    }
}
