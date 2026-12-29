<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Models\Store;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What customers wrote about products of all stores (AD-5). */
class ReviewDesk
{
    public const PER_PAGE = 20;
    public const SHOWS = ['all', 'low', 'waiting', 'hidden'];

    private const STATES = ['low' => 'r.rating <= 3', 'waiting' => "TRIM(COALESCE(r.reply, '')) = ''", 'hidden' => 'r.status = 0'];

    /** @param  array{show: string, store: ?int, star: ?int, typed: string}  $with */
    public static function filtered(array $with, bool $all = false): Builder
    {
        // A review has a store of its own only after an answer; its product always tells.
        $query = DB::table('reviews as r')->leftJoin('items as i', 'i.id', '=', 'r.item_id')->join('stores as s', 's.id', '=', DB::raw('COALESCE(i.store_id, r.store_id)'))
            ->when(Scope::adminZone(), fn ($q, $zone) => $q->where('s.zone_id', $zone))->when($with['store'], fn ($q, $store) => $q->where('s.id', $store));
        if ($with['typed'] !== '') {
            $like = '%' . addcslashes($with['typed'], '%_\\') . '%';
            $named = fn (string $model) => DB::table('translations')->select('translationable_id')->where('translationable_type', $model)->where('key', 'name')->where('value', 'like', $like);
            preg_match('/^#?(\d{1,9})$/', $with['typed'], $number)
                ? $query->where('r.order_id', (int) $number[1])
                : $query->where(fn ($q) => $q->where('i.name', 'like', $like)->orWhere('s.name', 'like', $like)->orWhere('r.comment', 'like', $like)->orWhereIn('i.id', $named(Item::class))->orWhereIn('s.id', $named(Store::class))
                    ->orWhereIn('r.user_id', DB::table('users')->select('id')->where(fn ($q) => $q->whereRaw("CONCAT(COALESCE(f_name, ''), ' ', COALESCE(l_name, '')) LIKE ?", [$like])->orWhere('phone', 'like', $like))));
        }
        if ($all) {
            return $query;
        }

        return $query->when(self::STATES[$with['show']] ?? null, fn ($q, $state) => $q->whereRaw($state))->when($with['star'], fn ($q, $star) => $q->where('r.rating', $star));
    }

    /** How many of each star and each list, whatever is chosen now. @return array{stars: array<int, int>, total: int, average: float, count: array<string, int>} */
    public static function numbers(array $with): array
    {
        $rows = self::filtered($with, true)->selectRaw('r.rating, COUNT(*) as many, SUM(CASE WHEN ' . self::STATES['waiting'] . ' THEN 1 ELSE 0 END) as waiting, SUM(CASE WHEN ' . self::STATES['hidden'] . ' THEN 1 ELSE 0 END) as hidden')->groupBy('r.rating')->get();
        $stars = array_combine(range(5, 1), array_map(fn ($star) => (int) $rows->where('rating', $star)->sum('many'), range(5, 1)));
        $total = array_sum($stars);

        return ['stars' => $stars, 'total' => $total, 'average' => $total ? collect($stars)->map(fn ($many, $star) => $many * $star)->sum() / $total : 0.0,
            'count' => ['all' => $total, 'low' => $stars[3] + $stars[2] + $stars[1], 'waiting' => (int) $rows->sum('waiting'), 'hidden' => (int) $rows->sum('hidden')]];
    }

    public static function page(array $with): LengthAwarePaginator
    {
        $page = self::filtered($with)->select('r.id')->orderByDesc('r.created_at')->orderByDesc('r.id')->paginate(self::PER_PAGE)->withQueryString();

        return $page->setCollection(self::rows($page->getCollection()->pluck('id')));
    }

    /** @return Collection<int, object> these reviews in this order */
    public static function rows(Collection $ids): Collection
    {
        $rows = DB::table('reviews as r')->leftJoin('items as i', 'i.id', '=', 'r.item_id')->join('stores as s', 's.id', '=', DB::raw('COALESCE(i.store_id, r.store_id)'))->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->whereIntegerInRaw('r.id', $ids)->get(['r.id', 'r.rating', 'r.comment', 'r.reply', 'r.replied_at', 'r.order_id', 'r.created_at', 'r.status', 'r.attachment', 'i.id as item_id', 'i.name as item', 's.id as store_id', 's.name as store', 's.module_id', 'u.id as user_id', 'u.f_name', 'u.l_name', 'u.phone'])->keyBy('id');
        $named = fn (string $model, string $column) => DB::table('translations')->where('translationable_type', $model)->where('locale', app()->getLocale())->where('key', 'name')->whereIn('translationable_id', $rows->pluck($column)->filter()->unique())->pluck('value', 'translationable_id');
        [$items, $stores] = [$named(Item::class, 'item_id'), $named(Store::class, 'store_id')];

        return $ids->map(fn ($id) => $rows->get($id))->filter()->values()->each(function (object $row) use ($items, $stores) {
            $row->item = $items[$row->item_id] ?? $row->item;
            $row->store = $stores[$row->store_id] ?? $row->store;
            $row->who = trim("$row->f_name $row->l_name");
            $row->rating = max(0, min(5, (int) $row->rating));
            $row->answer = trim((string) $row->reply);
            $row->photos = collect(json_decode((string) $row->attachment, true) ?: [])
                ->map(fn ($photo) => Helpers::get_full_url('review', basename((string) (is_array($photo) ? $photo['img'] ?? '' : $photo)), is_array($photo) ? $photo['storage'] ?? 'public' : 'public'))->all();
        });
    }

    public static function all(array $with): \Generator
    {
        foreach (self::filtered($with)->orderByDesc('r.created_at')->orderByDesc('r.id')->pluck('r.id')->chunk(1000) as $ids) {
            yield from self::rows($ids->values());
        }
    }

    /** Within what this person may see. */
    public static function find(int $id): object
    {
        $row = self::filtered(['show' => 'all', 'store' => null, 'star' => null, 'typed' => ''])->where('r.id', $id)->first(['r.id', 's.id as store_id']);

        return $row ?? abort(404);
    }

    public static function answer(object $row, string $words): void
    {
        DB::table('reviews')->where('id', $row->id)->update(['reply' => $words !== '' ? $words : null, 'replied_at' => $words !== '' ? now() : null, 'store_id' => $row->store_id, 'updated_at' => now()]);
    }

    public static function turn(object $row, bool $on): void
    {
        DB::table('reviews')->where('id', $row->id)->update(['status' => (int) $on, 'updated_at' => now()]);
    }
}
