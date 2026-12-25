<?php

namespace App\Jobs;

use App\Models\StoreFeedFile;
use App\Services\StoreFeedService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/** Reads one grocer file off the request. Safe to run again: it only writes what differs. */
class ProcessStoreFeedFile implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 300;

    /** @param bool $force an admin looked at the held changes and wants them applied */
    public function __construct(private int $fileId, private bool $force = false)
    {
    }

    public function handle(StoreFeedService $service): void
    {
        if ($file = StoreFeedFile::find($this->fileId)) {
            $service->process($file, $this->force);
        }
    }

    public function failed(\Throwable $e): void
    {
        StoreFeedFile::where('id', $this->fileId)->update([
            'status' => 'failed',
            'message' => Str::limit($e->getMessage(), 480),
            'processed_at' => now(),
        ]);
    }
}
