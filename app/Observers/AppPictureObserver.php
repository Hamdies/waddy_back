<?php

namespace App\Observers;

use App\CentralLogics\BannerLogic;
use Illuminate\Database\Eloquent\Model;

/** Campaigns and ads are kept for the app for a while, as banners are; a change to one shows at once. */
class AppPictureObserver
{
    public function saved(Model $of): void
    {
        BannerLogic::changed();
    }

    public function deleted(Model $of): void
    {
        BannerLogic::changed();
    }
}
