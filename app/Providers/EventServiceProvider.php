<?php

namespace App\Providers;

use App\Models\BusinessSetting;
use App\Models\DataSetting;
use App\Models\Order;
use App\Models\Module;
use App\Models\Banner;
use App\Models\User;
use App\Observers\BusinessSettingObserver;
use App\Observers\BannerObserver;
use App\Observers\DataSettingObserver;
use App\Observers\OrderObserver;
use App\Observers\ModuleObserver;
use App\Observers\ReviewObserver;
use App\Observers\UserObserver;
use App\Models\Review;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, [\App\Support\SignedIn::class, 'returned']);
        Order::observe(OrderObserver::class);
        BusinessSetting::observe(BusinessSettingObserver::class);
        Banner::observe(BannerObserver::class);
        \App\Models\Campaign::observe(\App\Observers\AppPictureObserver::class);
        \App\Models\Advertisement::observe(\App\Observers\AppPictureObserver::class);
        DataSetting::observe(DataSettingObserver::class);
        Module::observe(ModuleObserver::class);
        Review::observe(ReviewObserver::class);
        User::observe(UserObserver::class);
        \App\Models\Item::observe(\App\Observers\ItemObserver::class);
    }
}
