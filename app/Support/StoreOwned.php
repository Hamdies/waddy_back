<?php

namespace App\Support;

use App\CentralLogics\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * LC-1: finds a record by id only when it belongs to the signed-in store.
 * Another store's id gets the same 404 as an id that does not exist.
 * StoreScope does not cover this: it only applies to web panel logins.
 */
class StoreOwned
{
    public static function storeId(Request $request): int
    {
        return (int) $request['vendor']->stores[0]->id;
    }

    /**
     * @param  Builder|class-string<Model>  $query
     * @param  string  $column  the column that holds the store's id
     */
    public static function find(Builder|string $query, $id, Request $request, string $column = 'store_id'): Model
    {
        $query = is_string($query) ? $query::query() : $query;

        return self::orNotFound(
            $query->where($query->getModel()->qualifyColumn($column), self::storeId($request))->whereKey($id)->first()
        );
    }

    /**
     * The same check for the web dashboard, where the store comes from the login.
     * Another store's id gives the normal "not found" page.
     */
    public static function inPanel(Builder|string $query, $id, string $column = 'store_id'): Model
    {
        $query = is_string($query) ? $query::query() : $query;

        return $query->where($query->getModel()->qualifyColumn($column), Helpers::get_store_id())->whereKey($id)->firstOrFail();
    }

    /** For addresses that carry a store's id: only the signed-in store's own id is accepted. */
    public static function abortUnlessOwnStore($storeId): void
    {
        abort_unless((int) $storeId === (int) Helpers::get_store_id(), 404);
    }

    public static function orNotFound(?Model $model): Model
    {
        return $model ?? throw new HttpResponseException(self::notFound());
    }

    public static function notFound(): JsonResponse
    {
        return response()->json(['errors' => [['code' => 'not_found', 'message' => translate('messages.not_found')]]], 404);
    }
}
