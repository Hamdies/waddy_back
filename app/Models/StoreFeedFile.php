<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One file received from a grocer and what it did. */
class StoreFeedFile extends Model
{
    protected $fillable = ['store_feed_id', 'source', 'original_name', 'path', 'sha256', 'snapshot_at',
        'status', 'message', 'counts', 'report', 'processed_at'];

    protected $casts = [
        'snapshot_at' => 'datetime',
        'processed_at' => 'datetime',
        'counts' => 'array',
        'report' => 'array',
    ];

    public function feed(): BelongsTo
    {
        return $this->belongsTo(StoreFeed::class, 'store_feed_id');
    }
}
