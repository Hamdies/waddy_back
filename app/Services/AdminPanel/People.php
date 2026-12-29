<?php

namespace App\Services\AdminPanel;

use App\Services\Search\SearchQuery;
use Illuminate\Database\Eloquent\Builder;

/** Finding a person by what somebody typed (AD-6): the same for customers and riders. */
class People
{
    /** A phone as the apps send it at sign-in (+2010…), however somebody typed it. */
    public static function phone(?string $typed): string
    {
        $phone = preg_replace('/[\s\-()]/', '', self::latin((string) $typed));

        return preg_match('/^(?:00|\+)?(?:20)?0?(1\d{9})$/', $phone, $part) ? "+20$part[1]" : preg_replace('/^00/', '+', $phone);
    }

    private static function latin(string $typed): string
    {
        return strtr($typed, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), range(0, 9)));
    }

    /** By name, email, or phone as it is kept (+20) and as people type it (0…). @param  list<string>  $numbers  other columns that hold a number */
    public static function named(Builder $query, string $typed, string $table, array $numbers = []): Builder
    {
        $latin = self::latin($typed);
        if (preg_match('/^[\d\s+()\-]+$/', $latin) && strlen($digits = preg_replace('/\D/', '', $latin)) >= 4) {
            return $query->where(function ($any) use ($table, $numbers, $digits) {
                $any->where("$table.phone", 'like', SearchQuery::contains(preg_replace('/^(0020|20|0)/', '', $digits)));
                foreach ($numbers as $column) {
                    $any->orWhere("$table.$column", 'like', SearchQuery::contains($digits));
                }
            });
        }

        return $query->where(function ($all) use ($typed, $table) {
            foreach (SearchQuery::fromString($typed)->terms() as $word) {
                $like = SearchQuery::contains($word);
                $all->where(fn ($any) => $any->where("$table.f_name", 'like', $like)->orWhere("$table.l_name", 'like', $like)->orWhere("$table.email", 'like', $like));
            }
        });
    }
}
