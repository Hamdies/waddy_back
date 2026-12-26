<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** One product file uploaded by a store (see App\Services\ItemImportService). */
class ItemImport extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['finished_at' => 'datetime', 'store_id' => 'integer', 'total' => 'integer', 'handled' => 'integer',
        'added' => 'integer', 'updated' => 'integer', 'unchanged' => 'integer', 'for_approval' => 'integer', 'skipped' => 'integer'];

    /** A run is stopped after 30 minutes, so anything silent for longer is not working any more. */
    private const SILENT_MINUTES = 35;

    public function isActive(): bool
    {
        return in_array($this->status, ['queued', 'running'], true) && $this->updated_at?->gt(now()->subMinutes(self::SILENT_MINUTES));
    }

    public static function activeFor(int $storeId): ?self
    {
        $last = self::where('store_id', $storeId)->whereIn('status', ['queued', 'running'])->latest('id')->first();

        return $last?->isActive() ? $last : null;
    }

    /** Asked by the scheduler every few seconds; it must never stop the scheduler, not even before the table exists. */
    public static function anyWaiting(): bool
    {
        try {
            return DB::table('jobs')->where('queue', 'imports')->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function percent(): int
    {
        return $this->status === 'done' ? 100 : ($this->total ? (int) min(99, floor($this->handled * 100 / $this->total)) : 0);
    }

    public function problems()
    {
        return DB::table('item_import_problems')->where('item_import_id', $this->id)->orderBy('id');
    }
}
