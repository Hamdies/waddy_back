<?php

namespace App\Jobs;

use App\Models\ItemImport;
use App\Services\ItemImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Saves one uploaded product file. It has a queue of its own ("imports"), which
 * the scheduler works through, so a big file never delays an order alert.
 */
class ProcessItemImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 2;

    public $timeout = 1800;

    public function __construct(private int $importId)
    {
        $this->onConnection('imports');
    }

    public function handle(ItemImportService $service): void
    {
        $import = ItemImport::find($this->importId);
        if ($import && in_array($import->status, ['queued', 'running'], true)) {
            $service->process($import);
        }
    }

    public function failed(\Throwable $e): void
    {
        report($e);
        ItemImport::where('id', $this->importId)->update(['status' => 'failed', 'message' => 'import_stopped', 'finished_at' => now()]);
    }
}
