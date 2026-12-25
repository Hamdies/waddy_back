<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A grocer's price and stock file, and the rules for reading it. See StoreFeedService. */
class StoreFeed extends Model
{
    public const MODES = ['off', 'test', 'live'];
    public const STOCK_TYPES = ['quantity', 'yes_no'];
    public const TILL_TIMINGS = ['packing', 'pickup', 'end_of_day'];

    protected $fillable = ['store_id', 'external_store_no', 'mode', 'stock_type', 'yes_stock', 'stock_buffer',
        'till_timing', 'is_full_list', 'max_price_change', 'last_row_count', 'last_snapshot_at'];

    protected $casts = [
        'store_id' => 'integer',
        'yes_stock' => 'integer',
        'stock_buffer' => 'integer',
        'is_full_list' => 'boolean',
        'max_price_change' => 'integer',
        'last_row_count' => 'integer',
        'last_snapshot_at' => 'datetime',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(StoreFeedFile::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(StoreFeedProduct::class);
    }
}
