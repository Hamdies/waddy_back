<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One of the grocer's barcodes and the listing it updates. */
class StoreFeedProduct extends Model
{
    protected $fillable = ['store_feed_id', 'barcode', 'name', 'item_id', 'catalog_product_id', 'ignored',
        'last_price', 'last_stock', 'last_seen_at'];

    protected $casts = [
        'item_id' => 'integer',
        'catalog_product_id' => 'integer',
        'ignored' => 'boolean',
        'last_price' => 'float',
        'last_stock' => 'integer',
        'last_seen_at' => 'datetime',
    ];

    /** Not matched to anything yet: needs a person. */
    public function scopeForReview(Builder $query): Builder
    {
        return $query->whereNull('item_id')->whereNull('catalog_product_id')->where('ignored', false);
    }
}
