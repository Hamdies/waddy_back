<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\NotificationSetting;
use App\Models\Store;
use App\Models\StoreHoliday;
use App\Models\StoreNotificationSetting;
use App\Services\StoreHolidayService;
use App\Services\StoreHours;
use App\Services\StoreSettings;
use App\Support\AppClock;
use App\Support\StoreOwned;
use App\Support\StoreWords;
use App\Support\VendorMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/** RD-6: orders and delivery, opening hours and closed days, notifications. Every change is saved by itself. */
class BusinessSettingsController extends Controller
{
    /** How a message arrives: address part => column. */
    public const CHANNELS = ['push' => 'push_notification_status', 'mail' => 'mail_status', 'sms' => 'sms_status'];

    // --------------------------------------------------- orders and delivery

    public function store_index()
    {
        $store = Helpers::get_store_data();

        return view('vendor-views.store.settings', [
            'store' => $store,
            'config' => $store->storeConfig,
            'switches' => StoreSettings::switches($store),
            'parts' => StoreSettings::shown($store),
            'holidays' => StoreHours::has($store) ? null : StoreHolidayService::coming($store->id),
        ]);
    }

    public function store_setup(Store $store, Request $request): JsonResponse
    {
        StoreOwned::abortUnlessOwnStore($store->id);
        $part = $request->input('part');
        abort_unless(in_array($part, StoreSettings::shown($store), true), 404);

        $validator = Validator::make($request->all(), StoreSettings::rules($part));
        if ($validator->fails()) {
            return $this->wrong("set_wrong_$part");
        }
        $wrong = StoreSettings::save($store, $part, $validator->validated());

        return $wrong ? $this->wrong($wrong) : $this->saved(__('panel.set_saved'));
    }

    /** One on/off setting. Only the ones this store has: the name is a column, and a store must not change its own commission. */
    public function store_switch(Request $request, Store $store, string $switch): JsonResponse
    {
        StoreOwned::abortUnlessOwnStore($store->id);
        abort_unless(in_array($switch, Arr::flatten(StoreSettings::switches($store)), true), 404);
        $on = $request->validate(['status' => 'required|boolean'])['status'];
        $wrong = StoreSettings::turn($store, $switch, (bool) $on);

        return $wrong ? $this->wrong($wrong) : $this->saved(__($on ? 'panel.switched_on' : 'panel.switched_off', ['name' => __("panel.sw_$switch")]));
    }

    // -------------------------------------------------- hours and closed days

    public function hours()
    {
        $store = Helpers::get_store_data();
        if (!StoreHours::has($store)) {
            return to_route('vendor.business-settings.store-setup');
        }

        return view('vendor-views.store.hours', [
            'store' => $store,
            'week' => StoreHours::week($store->id),
            'today' => AppClock::now()->dayOfWeek,
            'holidays' => StoreHolidayService::coming($store->id),
        ]);
    }

    /** One day, and the same for the other days that are ticked. */
    public function save_hours(Request $request): JsonResponse
    {
        $store = Helpers::get_store_data();
        abort_unless(StoreHours::has($store), 404);
        $validator = Validator::make($request->all(), [
            'day' => 'required|integer|between:0,6',
            'kind' => 'required|in:hours,all,closed',
            'from' => 'exclude_unless:kind,hours|required|array|min:1',
            'to' => 'exclude_unless:kind,hours|required|array',
            'from.*' => 'required|date_format:H:i',
            'to.*' => 'required|date_format:H:i',
            'copy' => 'nullable|array',
            'copy.*' => 'integer|between:0,6',
        ]);
        if ($validator->fails() || count($request->input('from', [])) !== count($request->input('to', []))) {
            return $this->wrong('hours_wrong_time');
        }
        $data = $validator->validated();
        $ranges = match ($data['kind']) {
            'all' => [StoreHours::ALL_DAY],
            'closed' => [],
            default => array_map(fn ($from, $to) => compact('from', 'to'), array_values($data['from']), array_values($data['to'])),
        };
        $week = StoreHours::week($store->id);
        foreach ([$data['day'], ...($data['copy'] ?? [])] as $day) {
            $week[(int) $day] = $ranges;
        }
        if ($wrong = StoreHours::save($store->id, $week)) {
            return $this->wrong($wrong[0], ['day' => StoreWords::day($wrong[1])]);
        }

        return $this->saved(__('panel.hours_saved'));
    }

    public function add_holiday(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), ['from' => 'required|date_format:Y-m-d', 'until' => 'required|date_format:Y-m-d']);
        if ($validator->fails()) {
            return $this->wrong('holiday_wrong_days');
        }
        $holiday = StoreHolidayService::add(Helpers::get_store_data(), $request->input('from'), $request->input('until'));

        return is_string($holiday) ? $this->wrong($holiday, ['days' => StoreHolidayService::MAX_DAYS]) : $this->saved(__('panel.holiday_saved'));
    }

    public function remove_holiday($id): JsonResponse
    {
        StoreHolidayService::remove(StoreOwned::inPanel(StoreHoliday::query(), $id));

        return $this->saved(__('panel.holiday_removed'));
    }

    // --------------------------------------------------------- notifications

    public function notification_index()
    {
        $store = Helpers::get_store_data();
        if (!StoreNotificationSetting::where('store_id', $store->id)->exists()) {
            Helpers::storeNotificationDataSetup($store->id);
        }
        $offered = NotificationSetting::where('type', 'store')->get()->keyBy('key');
        $rows = StoreNotificationSetting::where('store_id', $store->id)->orderBy('id')->get()
            ->filter(fn ($row) => $offered->has($row->key) && (!str_starts_with($row->key, 'store_subscription') || VendorMenu::hasPlans($store)))
            ->filter(fn ($row) => collect(self::CHANNELS)->contains(fn ($column) => $offered[$row->key]->$column !== 'disable'));

        return view('vendor-views.store.notifications', [
            'groups' => $rows->groupBy(fn ($row) => match (true) {
                str_contains($row->key, 'order') => 'orders',
                str_contains($row->key, 'product') => 'products',
                str_contains($row->key, 'campaign'), str_contains($row->key, 'advertisement') => 'grow',
                str_contains($row->key, 'withdraw') => 'money',
                default => 'account',
            })->sortBy(fn ($rows, $group) => array_search($group, ['orders', 'products', 'grow', 'money', 'account'], true)),
            'offered' => $offered,
            'channels' => array_filter(self::CHANNELS, fn ($column) => $rows->contains(fn ($row) => $offered[$row->key]->$column !== 'disable')),
        ]);
    }

    public function notification_status_change(Request $request, string $key, string $channel): JsonResponse
    {
        $on = $request->validate(['status' => 'required|boolean'])['status'];
        $row = StoreNotificationSetting::where('store_id', Helpers::get_store_id())->where('key', $key)->firstOrFail();
        $column = self::CHANNELS[$channel];
        // Switched off by Waddy for everyone, or not sent this way at all.
        abort_unless(NotificationSetting::where('type', 'store')->where('key', $key)->value($column) === 'active', 404);
        $row->$column = $on ? 'active' : 'inactive';
        $row->save();

        return $this->saved(__($on ? 'panel.switched_on' : 'panel.switched_off', ['name' => StoreWords::notice($row)]));
    }

    public function site_direction_vendor(Request $request)
    {
        session()->put('site_direction_vendor', ($request->status == 1 ? 'ltr' : 'rtl'));

        return response()->json();
    }

    private function saved(string $message): JsonResponse
    {
        return response()->json(['message' => $message]);
    }

    private function wrong(string $key, array $with = []): JsonResponse
    {
        return response()->json(['message' => __("panel.$key", $with)], 422);
    }
}
