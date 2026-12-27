<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\StoreBusyService;
use App\Services\StoreFind;
use App\Services\StoreHome;
use App\Services\StorePushService;
use App\Support\AppClock;
use App\Support\VendorDesign;
use App\Support\VendorMenu;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** What surrounds every page of the dashboard: the store's status and the section pages. */
class ShellController extends Controller
{
    /** The choices of the status button. They are the app's busy mode, plus open and closed. */
    public const STATUSES = ['open' => null, 'extra10' => 10, 'extra20' => 20, 'pause15' => 15, 'pause30' => 30, 'closed' => null];

    public function section(string $section)
    {
        $store = Helpers::get_store_data();
        $entry = VendorMenu::entries($store)[$section] ?? null;
        if (!$entry || !VendorDesign::covers($store)) {
            return redirect()->route('vendor.dashboard');
        }

        $can = fn (string $module) => (bool) Helpers::employee_module_permission_check($module);
        // Was on Home; stays here until Money has its own page (RD-4).
        $year = $section === 'money' && $can('dashboard') ? (new StoreHome($store, $can))->year() : null;

        return view('vendor-views.section', compact('entry', 'year'));
    }

    public function status(Request $request)
    {
        $status = $request->validate(['status' => 'required|in:' . implode(',', array_keys(self::STATUSES))])['status'];
        $store = Helpers::get_store_data();

        if (str_starts_with($status, 'pause')) {
            // The scheduler opens it again. Extra minutes would outlast the pause.
            $store->busy_extra_minutes = $store->busy_until = null;
            StoreBusyService::pause($store, self::STATUSES[$status]);
        } else {
            StoreBusyService::off($store);
            $this->setActive($store, $status !== 'closed');
            if (str_starts_with($status, 'extra')) {
                StoreBusyService::setExtra($store, self::STATUSES[$status]);
            }
        }

        return response()->json(self::current($store->fresh()));
    }

    private function setActive(Store $store, bool $active): void
    {
        if ((bool) $store->active !== $active) {
            $store->active = $active;
            $store->save();
            StorePushService::storeStatusChanged($store);
        }
    }

    /** Orders and products while someone types in the search window. */
    public function find(Request $request)
    {
        $typed = trim(mb_substr((string) $request->query('q'), 0, 100));
        $store = Helpers::get_store_data();
        $can = fn (string $module) => (bool) Helpers::employee_module_permission_check($module);

        return response()->json(['rows' => [
            ...($can('order') ? StoreFind::orders($store, $typed) : []),
            ...($can('item') && mb_strlen($typed) > 1 ? StoreFind::products($store, $typed) : []),
        ]]);
    }

    /** What the status button shows. */
    public static function current(Store $store): array
    {
        $busy = StoreBusyService::state($store);
        $until = $busy['until'] ? Carbon::parse($busy['until'])->setTimezone(AppClock::timezone())->locale(app()->getLocale())->translatedFormat('g:i a') : null;
        [$key, $tone] = match (true) {
            $busy['mode'] === 'pause' => ['paused', 'off'],
            !$store->active => ['closed', 'off'],
            $busy['mode'] === 'extra' => ['extra' . $busy['extra_minutes'], 'busy'],
            default => ['open', 'on'],
        };

        return ['status' => $key, 'tone' => $tone, 'label' => __("panel.now_$key", ['time' => $until])];
    }
}
