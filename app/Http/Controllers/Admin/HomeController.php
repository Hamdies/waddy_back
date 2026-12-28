<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use App\Models\Zone;
use App\Services\AdminPanel\HomeDesk;
use App\Services\StoreDocumentService;
use App\Services\StoreOrderBoard;
use App\Services\StorePushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** The admin's Home (AD-3), and what its own buttons do. Orders are done by OrderDeskController. */
class HomeController extends Controller
{
    /** home.js asks for the inner part again while the page is open. */
    public function index(Request $request, HomeDesk $desk)
    {
        return view($request->ajax() ? 'admin-views.home._home' : 'admin-views.home.index', ['needs' => $desk->needs(), 'today' => $desk->today(), 'zones' => $desk->zones()]);
    }

    /** Asks the riders of a full zone who are not on shift to start. */
    public function riders($zone): JsonResponse
    {
        $zone = Zone::select('id', 'name', 'display_name')->findOrFail($zone); // within the admin's zone
        if (!Cache::add(HomeDesk::calledKey($zone->id), now(), now()->addMinutes(HomeDesk::CALLED_MINUTES))) {
            return self::answer(false, __('admin.need_zone_called', ['time' => StoreOrderBoard::clock(Cache::get(HomeDesk::calledKey($zone->id)))]));
        }
        $riders = HomeDesk::offShift($zone->id)->get();
        foreach ($riders as $rider) {
            rescue(function () use ($rider, $zone) {
                // The rider app does not say its language, so both are in it.
                $in = fn (string $text) => __("admin.$text", ['zone' => $zone->display_name ?: $zone->name], 'ar') . "\n" . __("admin.$text", ['zone' => $zone->display_name ?: $zone->name], 'en');
                $push = ['title' => str_replace("\n", ' · ', $in('push_riders')), 'description' => $in('push_riders_about'), 'order_id' => '', 'image' => '', 'type' => 'general'];
                Helpers::send_push_notif_to_device($rider->fcm_token, $push);
                UserNotification::create(['data' => json_encode($push), 'delivery_man_id' => $rider->id]);
            });
        }

        return self::answer(true, __('admin.done_riders', ['count' => $riders->count()]));
    }

    /** Asks stores for a new paper, each in the language of its phones. */
    public function papers(): JsonResponse
    {
        $asked = 0;
        foreach (HomeDesk::endingToAsk() as ['store' => $store, 'type' => $type, 'day' => $day]) {
            if (!Cache::add(HomeDesk::askedKey($store->id), 1, now()->addDays(HomeDesk::ASKED_DAYS))) {
                continue;
            }
            $asked++;
            $label = StoreDocumentService::label($type, $store->module?->module_type);
            rescue(fn () => StorePushService::sendLocalized($store, fn ($lang) => [
                'title' => __($day->isPast() ? 'panel.need_paper_expired' : 'admin.push_paper', ['name' => $label[$lang === 'ar' ? 1 : 0]], $lang),
                'description' => __('admin.push_paper_about', ['date' => $day->locale($lang)->translatedFormat('j F Y')], $lang), 'order_id' => '', 'image' => '', 'type' => 'document',
            ]));
        }

        return self::answer(true, __('admin.done_papers', ['count' => $asked]));
    }

    private static function answer(bool $ok, string $message): JsonResponse
    {
        return response()->json(['message' => $message], $ok ? 200 : 422);
    }
}
