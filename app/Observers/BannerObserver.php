<?php

namespace App\Observers;

use App\CentralLogics\BannerLogic;
use App\Models\Banner;

class BannerObserver
{
    /**
     * Handle the Banner "created" event.
     */
    public function created(Banner $Banner): void
    {
        $this->refreshBannersCache();
    }

    /**
     * Handle the Banner "updated" event.
     */
    public function updated(Banner $Banner): void
    {
        $this->refreshBannersCache();
    }

    /**
     * Handle the Banner "deleted" event.
     */
    public function deleted(Banner $Banner): void
    {
        $this->refreshBannersCache();
    }

    /**
     * Handle the Banner "restored" event.
     */
    public function restored(Banner $Banner): void
    {
        $this->refreshBannersCache();
    }

    /**
     * Handle the Banner "force deleted" event.
     */
    public function forceDeleted(Banner $Banner): void
    {
        $this->refreshBannersCache();
    }

    private function refreshBannersCache(): void
    {
        BannerLogic::changed();
    }
}
