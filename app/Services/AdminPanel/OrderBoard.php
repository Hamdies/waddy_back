<?php

namespace App\Services\AdminPanel;

use App\Models\Admin;
use App\Models\DeliveryHistory;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderOffer;
use App\Models\OrderStatusLog;
use App\Models\Zone;
use App\Scopes\ZoneScope;
use App\Services\DispatchService;
use App\Services\RiderArrivalService;
use App\Services\StoreOrderBoard;
use App\Services\StoreOrderStep;
use App\Support\AppClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The running orders of all stores, as the admin's board and order page show
 * them (AD-2). Which step an order is in is decided by the store's own board,
 * so that the store and Waddy see the same. Texts are in lang/{locale}/admin.php.
 */
class OrderBoard
{
    public const RUNNING = ['pending', 'confirmed', 'accepted', 'processing', 'handover', 'picked_up'];

    /** An order open for longer than this is a forgotten one: not on the board, but in leftOpen(). */
    private const FORGOTTEN_DAYS = 2;

    /** Past its time by more than this, an open order is said by itself: finish or cancel it. */
    public const OPEN_HOURS = 6;

    /** Minutes in one step after which Waddy should do something. */
    public const HELP_NEW = 5;
    public const HELP_READY_NO_RIDER = 5;
    public const HELP_READY = 10;

    /** A rider under way sends a position every few seconds; without one for this long, call. */
    public const RIDER_QUIET = 6;

    /** Orders for each rider in a zone from which it counts as full. */
    private const ZONE_FULL = 3;

    /** Within the zone of the signed-in admin (ZoneScope). Card orders that were never paid are not orders yet. */
    public static function running(): Builder
    {
        return Order::StoreOrder()->NotDigitalOrder()->whereIn('order_status', self::RUNNING)->whereHas('store', fn ($store) => $store->withoutGlobalScopes());
    }

    public static function current(): Builder
    {
        return self::running()->where('schedule_at', '>=', now()->subDays(self::FORGOTTEN_DAYS))->whereNot(self::isLater(...));
    }

    /** Open for too long: also those that the board does not show any more. */
    public static function leftOpen(): Builder
    {
        return self::running()->where('schedule_at', '<', now()->subHours(self::OPEN_HOURS));
    }

    /** Accepted for a time that has not come. */
    public static function later(): Builder
    {
        return self::running()->where(self::isLater(...));
    }

    private static function isLater(Builder $query): void
    {
        $query->where('scheduled', 1)->whereIn('order_status', ['confirmed', 'accepted'])->where('schedule_at', '>', now()->addMinutes(StoreOrderBoard::SCHEDULED_BEFORE));
    }

    /** @return Collection<Order> with what a card shows, and `pieces` */
    public static function orders(): Collection
    {
        return self::current()->withSum('details as pieces', 'quantity')->with([
            'store' => fn ($q) => $q->withoutGlobalScopes([ZoneScope::class, 'storage'])->with('translations')->select('id', 'name', 'phone', 'zone_id', 'module_id', 'latitude', 'longitude', 'self_delivery_system', 'store_business_model', 'active', 'paused_until'),
            'zone' => fn ($q) => $q->withoutGlobalScope(ZoneScope::class)->select('id', 'name', 'display_name'),
            'delivery_man' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'f_name', 'l_name', 'phone'), 'payments',
        ])->orderBy('id')->limit(400)->get();
    }

    public static function card(Order $order, ?Carbon $now = null): array
    {
        $column = StoreOrderBoard::column($order);
        $clock = self::clock($order, $now ?? now());
        $rider = $order->delivery_man;
        $needsRider = self::needsRider($order);

        return [
            'id' => $order->id,
            'column' => $column,
            'kind' => Scope::code($order->module_id),
            'time' => $clock['words'],
            'tone' => $clock['tone'],
            'help' => $clock['help'],
            'urgent' => $clock['urgent'],
            'store' => $order->store->name,
            'phone' => $order->store->phone,
            'pieces' => (int) ($order->pieces ?? $order->details->sum('quantity')),
            'zone' => $order->zone?->display_name ?: $order->zone?->name,
            'total' => StoreOrderBoard::money($order->order_amount),
            'pay' => self::paid($order),
            'pickup' => $order->order_type === 'take_away',
            'rider' => $rider ? self::name($rider) : null,
            'needs_rider' => $needsRider,
            // The one button, on orders that need Waddy's help only.
            'do' => match (true) {
                !$clock['help'] => null,
                $needsRider && ($column === 'ready' || self::waitsForRider($order)) => 'give',
                $column === 'new' => 'call',
                default => null,
            },
        ];
    }

    /**
     * How long the order is in its step, or has left. `urgent` sorts a column: the largest number first.
     *
     * @return array{words: string, tone: string, help: bool, urgent: int}
     */
    public static function clock(Order $order, Carbon $now): array
    {
        $ago = fn ($time) => (int) floor(($now->getTimestamp() - Carbon::parse($time)->getTimestamp()) / 60);
        $say = fn (string $text, int $minutes, bool $help, bool $soon = false) => [
            'words' => $minutes === 0 && in_array($text, ['waits', 'prepares', 'ready', 'way'], true) ? __('panel.board_now') : __("admin.time_$text", ['time' => self::length(abs($minutes))]), 'help' => $help,
            'tone' => $help ? 'late' : ($soon ? 'soon' : ''), 'urgent' => $minutes + ($help ? 10000 : 0),
        ];
        switch (StoreOrderBoard::column($order)) {
            case 'new':
                if (StoreOrderBoard::isForLater($order)) {
                    return ['words' => __('panel.board_for', ['time' => StoreOrderBoard::clock($order->schedule_at)]), 'tone' => '', 'help' => false, 'urgent' => $ago($order->schedule_at)];
                }
                $since = Carbon::parse($order->confirmed ?? $order->accepted ?? $order->created_at);
                if ($order->scheduled) { // It is there for the store only shortly before its time.
                    $since = $since->max(Carbon::parse($order->schedule_at)->subMinutes(StoreOrderBoard::SCHEDULED_BEFORE));
                }
                $min = max(0, $ago($since));

                return $say('waits', $min, $min >= self::HELP_NEW, $min >= 3);
            case 'preparing':
                if (!$order->processing || !$order->processing_time) {
                    return $say('prepares', $min = max(0, $ago($order->processing ?? $order->updated_at)), $min >= 60);
                }
                $over = $ago(Carbon::parse($order->processing)->addMinutes((int) $order->processing_time));

                return $over > 0 ? $say('late', $over, true) : $say('left', $over, false, $over > -5);
            case 'ready':
                $min = max(0, $ago($order->handover ?? $order->updated_at));
                $most = self::needsRider($order) ? self::HELP_READY_NO_RIDER : self::HELP_READY;

                return $say('ready', $min, $min >= $most && $order->order_type !== 'take_away', $min >= 3);
            case 'way':
                if (!$order->estimated_delivery_at) {
                    return $say('way', $min = max(0, $ago($order->picked_up ?? $order->updated_at)), $min >= 60);
                }
                $over = $ago($order->estimated_delivery_at);

                return $over > 0 ? $say('late', $over, true) : $say('away', $over, false);
        }

        return ['words' => '', 'tone' => '', 'help' => false, 'urgent' => 0];
    }

    /** "21 min", "3 h" or "2 days". */
    public static function length(int $minutes): string
    {
        return match (true) {
            $minutes < 100 => __('panel.board_min', ['min' => $minutes]),
            $minutes < 2880 => __('panel.board_hour', ['count' => (int) round($minutes / 60)]),
            default => __('admin.days', ['count' => intdiv($minutes, 1440)]),
        };
    }

    /** "8 minutes ago", or the day when it is long ago. */
    public static function ago($time): string
    {
        $time = Carbon::parse($time);

        return $time->isFuture() || $time->lt(now()->subDays(2)) ? StoreOrderBoard::day($time) : $time->setTimezone(AppClock::timezone())->locale(app()->getLocale())->diffForHumans();
    }

    /** Waddy's riders bring it and nobody has it yet. */
    public static function needsRider(Order $order): bool
    {
        return !$order->delivery_man_id && $order->order_type === 'delivery' && !$order->store->sub_self_delivery && in_array($order->order_status, self::RUNNING, true);
    }

    /** Where riders say yes first, the store waits for one before it starts. */
    public static function waitsForRider(Order $order): bool
    {
        return $order->order_status === 'pending' && $order->payment_method === 'cash_on_delivery' && self::needsRider($order) && !StoreOrderBoard::storeConfirms($order->store);
    }

    /** Paid by card or bank transfer, and the money has not come. */
    public static function waitsForMoney(Order $order): bool
    {
        return $order->order_status === 'pending' && $order->payment_status !== 'paid' && in_array($order->payment_method, ['digital_payment', 'offline_payment'], true);
    }

    /** The step Waddy can take for the store or the rider. */
    public static function next(Order $order): ?string
    {
        if (self::waitsForMoney($order)) {
            return null; // not the store's yet; when the money was seen elsewhere, "set another step" is there
        }
        $ownRider = $order->order_type === 'take_away' || $order->store->sub_self_delivery;

        return match (StoreOrderBoard::column($order)) {
            'new' => $order->order_status === 'pending' && StoreOrderBoard::isForLater($order) ? 'later' : 'accept',
            'preparing' => 'ready',
            'ready' => $ownRider ? 'done' : ($order->delivery_man_id ? 'picked' : 'give'),
            'way' => 'done',
            default => null,
        };
    }

    /** How it is paid, in a word or two. */
    public static function paid(Order $order): string
    {
        if ($order->payment_status !== 'paid') {
            return __(match ($order->payment_method) {
                'cash_on_delivery' => 'panel.board_cash',
                'partial_payment' => 'admin.pay_part',
                default => 'admin.pay_waits',
            });
        }

        return __(match ($order->payment_method) {
            'cash_on_delivery' => 'admin.pay_cash_done',
            'wallet' => 'admin.pay_wallet',
            'digital_payment' => 'admin.pay_card',
            default => 'panel.board_paid',
        });
    }

    // ------------------------------------------------------------- the map

    /** Riders on shift or with an order, and the stores that have one. */
    public static function map(Collection $orders, array $late): array
    {
        $busy = $orders->pluck('delivery_man_id')->filter()->unique();
        $riders = DeliveryMan::whereNull('store_id')->where('status', 1)->where('application_status', 'approved')
            ->where(fn ($q) => $q->where('active', 1)->orWhereIn('id', $busy))->get(['id', 'f_name', 'l_name', 'current_orders']);
        $at = DeliveryHistory::whereIn('delivery_man_id', $riders->pluck('id'))->get(['delivery_man_id', 'latitude', 'longitude', 'time'])->keyBy('delivery_man_id');
        $lateRiders = $orders->whereIn('id', $late)->where('order_status', 'picked_up')->pluck('delivery_man_id')->flip();

        return [
            'riders' => $riders->filter(fn ($rider) => self::isPoint($at[$rider->id] ?? null))->map(fn ($rider) => [
                'id' => $rider->id, 'name' => self::name($rider), 'at' => [(float) $at[$rider->id]->latitude, (float) $at[$rider->id]->longitude],
                'tone' => $lateRiders->has($rider->id) ? 'late' : ($busy->contains($rider->id) || $rider->current_orders > 0 ? 'busy' : 'free'),
                'order' => $orders->where('delivery_man_id', $rider->id)->sortByDesc(fn ($o) => $o->order_status === 'picked_up')->first()?->id,
                'old' => $at[$rider->id]->time && $at[$rider->id]->time->lt(now()->subMinutes(self::RIDER_QUIET)),
            ])->values()->all(),
            'stores' => $orders->pluck('store')->unique('id')->filter(self::isPoint(...))->map(fn ($store) => [
                'id' => $store->id, 'name' => $store->name, 'at' => [(float) $store->latitude, (float) $store->longitude], 'many' => $orders->where('store_id', $store->id)->count(),
            ])->values()->all(),
        ];
    }

    private static function isPoint($place): bool
    {
        return $place && is_numeric($place->latitude) && is_numeric($place->longitude) && (float) $place->latitude != 0.0;
    }

    // ------------------------------------------------------ suggestions (S1 to S3)

    /**
     * What Waddy could do about more than one order: a store that does not accept, a full zone, orders open for days.
     *
     * @return array<int, array{key: string, title: string, about: string, tone: string}>
     */
    public static function suggestions(Collection $orders): array
    {
        $said = [];
        $waiting = $orders->filter(fn ($order) => StoreOrderBoard::column($order) === 'new' && !self::waitsForRider($order) && self::clock($order, now())['help']);
        foreach ($waiting->groupBy('store_id')->filter(fn ($each) => $each->count() > 1)->sortByDesc(fn ($each) => $each->count())->take(2) as $each) {
            $store = $each->first()->store;
            $longest = $each->max(fn ($order) => self::clock($order, now())['urgent']) - 10000;
            $said[] = ['key' => 'store', 'id' => $store->id, 'phone' => $store->phone, 'open' => (bool) $store->active, 'tone' => 'bad',
                'title' => __('admin.tip_store', ['store' => $store->name, 'count' => $each->count(), 'time' => self::length($longest)]),
                'about' => $store->active ? __('admin.tip_store_about') : __('admin.store_closed')];
        }

        foreach (array_slice(array_filter(self::zones($orders), fn ($zone) => $zone['full']), 0, 2) as $zone) {
            $said[] = ['key' => 'zone', 'id' => $zone['id'], 'tone' => 'warm', 'about' => __('admin.tip_zone_about'),
                'title' => __('admin.tip_zone', ['zone' => $zone['name'], 'count' => $zone['orders'], 'riders' => $zone['riders'], 'free' => $zone['free']])];
        }

        if ($old = self::leftOpen()->count()) {
            $since = Carbon::parse(self::leftOpen()->min('schedule_at'));
            $said[] = ['key' => 'old', 'tone' => 'warm', 'title' => __('admin.tip_old', ['count' => $old]), 'about' => __('admin.tip_old_about', ['day' => StoreOrderBoard::day($since)])];
        }

        return $said;
    }

    /**
     * The zones with orders for Waddy's riders or with riders on shift, the busiest first.
     *
     * @return list<array{id: int, name: string, orders: int, riders: int, free: int, full: bool}>
     */
    public static function zones(Collection $orders): array
    {
        $riders = DeliveryMan::whereNull('store_id')->where('status', 1)->where('application_status', 'approved')->where('active', 1)->get(['id', 'zone_id', 'current_orders'])->groupBy('zone_id');
        $open = $orders->filter(fn ($order) => $order->order_type === 'delivery' && !$order->store->sub_self_delivery)->countBy('zone_id');

        return Zone::whereIn('id', $riders->keys()->merge($open->keys())->filter()->unique())->get(['id', 'name', 'display_name'])->map(function (Zone $zone) use ($riders, $open) {
            [$here, $many] = [$riders[$zone->id] ?? collect(), $open[$zone->id] ?? 0];

            return ['id' => $zone->id, 'name' => $zone->display_name ?: $zone->name, 'orders' => $many, 'riders' => $here->count(), 'free' => $here->where('current_orders', 0)->count(),
                'full' => $many >= 4 && $many >= $here->count() * self::ZONE_FULL];
        })->sortBy([['full', 'desc'], ['orders', 'desc'], ['id', 'asc']])->values()->all();
    }

    /** What stands in the way of this one order, and the button that helps. */
    public static function hint(Order $order, array $card, ?array $riders): ?array
    {
        if (!in_array($order->order_status, self::RUNNING, true) || self::waitsForMoney($order)) {
            return null;
        }
        $free = collect($riders)->first(fn ($rider) => $rider['may'] && $rider['free'] && $rider['meters'] !== null);
        $give = $free ? ['about' => __('admin.hint_free', ['name' => $free['name'], 'far' => self::far($free['meters'])]), 'do' => 'give', 'rider' => $free['id']] : ['about' => __('admin.hint_free_none'), 'do' => null];
        if ($card['column'] === 'new' && $card['help'] && !self::waitsForRider($order)) {
            $usual = self::usuallyAccepts($order->store_id);
            $others = self::current()->where('store_id', $order->store_id)->whereIn('order_status', ['pending', 'confirmed', 'accepted'])->count();

            return ['title' => $usual ? __('admin.hint_usual', ['store' => $order->store->name, 'min' => $usual]) : __('admin.hint_waits', ['store' => $order->store->name]),
                'about' => !$order->store->active ? __('admin.store_closed') : ($others > 1 ? __('admin.hint_others', ['count' => $others]) : __('admin.hint_call')), 'do' => $order->store->active ? 'pause' : 'reopen'];
        }
        if (self::needsRider($order) && ($card['column'] === 'ready' || (self::waitsForRider($order) && $card['help']))) {
            return ['title' => __('admin.hint_no_rider')] + $give;
        }
        if ($card['column'] === 'way') {
            $fix = $order->delivery_man_id ? DeliveryHistory::where('delivery_man_id', $order->delivery_man_id)->value('time') : null;
            $quiet = $fix ? (int) Carbon::parse($fix)->diffInMinutes(now()) : null;
            if ($quiet !== null && $quiet >= self::RIDER_QUIET) {
                return ['title' => __('admin.hint_quiet', ['time' => self::length($quiet)]), 'about' => __('admin.hint_quiet_about'), 'do' => null];
            }
        }

        return $card['help'] && in_array($card['column'], ['preparing', 'way'], true)
            ? ['title' => __("admin.hint_late_$card[column]"), 'about' => __("admin.hint_late_{$card['column']}_about"), 'do' => null] : null;
    }

    /** Minutes this store mostly takes to say yes, over the last month. */
    private static function usuallyAccepts(int $store): ?int
    {
        return Cache::remember("store-accepts:$store", 3600, function () use ($store) {
            $seconds = DB::table('orders')->where('store_id', $store)->where('payment_method', 'cash_on_delivery')->where('scheduled', 0)
                ->whereNotNull('confirmed')->where('created_at', '>=', now()->subDays(30))->orderByDesc('id')->limit(200)->get(['created_at', 'confirmed'])
                ->map(fn ($o) => strtotime($o->confirmed) - strtotime($o->created_at))->filter(fn ($s) => $s >= 0)->sort()->values();

            return $seconds->count() >= 5 ? max(1, (int) round($seconds[intdiv($seconds->count(), 2)] / 60)) : 0;
        }) ?: null;
    }

    // ---------------------------------------------------------- riders to choose from

    /**
     * The zone's riders on shift, the best first as the dispatcher ranks them, and why the others are not offered it.
     *
     * @return array<int, array{id: int, name: string, about: string, may: bool, free: bool, meters: ?float}>
     */
    public static function riders(Order $order): array
    {
        $rows = collect(DispatchService::explain($order)['riders'])->reject(fn ($row) => $row['id'] === $order->delivery_man_id || in_array($row['reason'], ['not approved', 'suspended', 'offline'], true));
        $has = DeliveryMan::whereIn('id', $rows->pluck('id'))->pluck('current_orders', 'id');
        $at = DeliveryHistory::whereIn('delivery_man_id', $rows->pluck('id'))->get()->keyBy('delivery_man_id');
        $pickup = DispatchService::pickupPoint($order);

        return $rows->map(function ($row) use ($has, $at, $pickup) {
            $spot = $at[$row['id']] ?? null;
            $meters = $pickup && self::isPoint($spot) ? RiderArrivalService::distanceMeters((float) $spot->latitude, (float) $spot->longitude, $pickup[0], $pickup[1]) : null;
            $many = (int) ($has[$row['id']] ?? 0);
            $why = $row['reason'] === null ? null : match (true) {
                str_starts_with($row['reason'], 'full') => 'full', str_starts_with($row['reason'], 'cash') => 'cash', str_starts_with($row['reason'], 'already') => 'asked',
                str_starts_with($row['reason'], 'vehicle') => 'vehicle', str_starts_with($row['reason'], 'stale') => 'quiet', str_starts_with($row['reason'], 'no FCM') => 'mute',
                str_starts_with($row['reason'], 'no location') => 'nowhere', default => 'outside',
            };

            return [
                'id' => $row['id'], 'name' => $row['name'], 'free' => $many === 0, 'meters' => $meters, 'may' => !in_array($why, ['full', 'cash'], true),
                'about' => implode(' · ', array_filter([
                    $many ? __($many === 1 ? 'admin.rider_has_one' : 'admin.rider_has', ['count' => $many]) : __('admin.rider_free'),
                    $meters === null ? null : __('admin.rider_far', ['far' => self::far($meters)]), $why ? __("admin.rider_$why") : null,
                ])),
            ];
        })->sortBy([fn ($a, $b) => $b['may'] <=> $a['may']])->values()->take(12)->all(); // stable: the rank stays
    }

    /** What to say under "No rider yet". */
    public static function riderNews(Order $order): string
    {
        $offer = OrderOffer::where('order_id', $order->id)->whereIn('status', ['offered', 'assigned'])->latest('id')->first();
        $rider = $offer ? DeliveryMan::withoutGlobalScopes()->find($offer->delivery_man_id) : null;
        if ($rider) {
            return __('admin.rider_offered', ['name' => self::name($rider)]);
        }

        return DispatchService::isWaitingForFood($order) ? __('admin.rider_soon') : __('admin.rider_nobody');
    }

    public static function far(float $meters): string
    {
        return $meters < 950 ? __('admin.meters', ['count' => max(50, (int) round($meters / 50) * 50)]) : __('admin.km', ['count' => number_format($meters / 1000, 1)]);
    }

    // ------------------------------------------------------------ what happened

    /** @return array<int, array{what: string, who: string, at: string, why: ?string}> in the order it happened */
    public static function history(Order $order): array
    {
        $logs = OrderStatusLog::where('order_id', $order->id)->orderBy('id')->limit(60)->get();
        $admins = Admin::withoutGlobalScopes()->whereIn('id', $logs->where('updated_by_type', 'admin')->pluck('updated_by_id')->filter())->get(['id', 'f_name', 'l_name'])->keyBy('id');
        $rider = $order->delivery_man ? self::name($order->delivery_man) : __('admin.who_rider');
        $who = fn (?string $type, $id = null) => match ($type) {
            'admin' => isset($admins[$id]) ? self::name($admins[$id]) : 'Waddy',
            'vendor', 'store' => $order->store?->name ?? '', 'deliveryman' => $rider, 'customer' => __('admin.who_customer'), default => '',
        };
        $rows = [['what' => __('panel.order_step_placed'), 'who' => $who('customer'), 'when' => Carbon::parse($order->created_at), 'why' => null]];
        foreach (['confirmed', 'accepted', 'processing', 'handover', 'picked_up', 'delivered', 'canceled', 'refund_requested', 'refund_request_canceled', 'refunded', 'failed'] as $status) {
            if (!$order->$status || ($status === 'refunded' && $order->order_status !== 'refunded')) {
                continue; // refunded on a delivered order: a part of it, which has its own line
            }
            $when = Carbon::parse($order->$status);
            // Who did it is known since AD-2; the last time counts, as with the order's own time.
            $key = $logs->filter(fn ($log) => !isset($log->metadata['did']) && $log->new_status === $status && abs($log->created_at->diffInSeconds($when)) < 120)->keys()->last();
            $log = $key === null ? null : $logs->pull($key);
            $rows[] = ['what' => __("admin.did_$status"), 'when' => $when, 'why' => $status === 'canceled' ? $order->cancellation_reason : null,
                'who' => $log ? $who($log->updated_by_type, $log->updated_by_id) : match ($status) {
                    'canceled' => $who($order->canceled_by === 'admin' ? 'admin' : $order->canceled_by), 'accepted' => $order->delivery_man ? $rider : '', 'refund_requested' => $who('customer'), default => '',
                }];
        }
        foreach ($logs as $log) {
            $did = $log->metadata['did'] ?? null;
            $rows[] = ['what' => $did ? __("admin.log_$did", array_filter((array) $log->metadata, 'is_scalar')) : __('admin.log_set', ['step' => __('admin.did_' . $log->new_status)]),
                'who' => $who($log->updated_by_type, $log->updated_by_id), 'when' => $log->created_at, 'why' => $log->reason];
        }

        return collect($rows)->sortBy(fn ($row) => $row['when']->getTimestamp())->map(fn ($row) => ['at' => StoreOrderBoard::day($row['when'])] + $row)->values()->all();
    }

    public static function name($person): string
    {
        return trim("$person->f_name $person->l_name") ?: '#' . $person->id;
    }

    /** Minutes the store gets when Waddy accepts for it. */
    public static function minutes(Order $order): int
    {
        return min(StoreOrderStep::MAX_MINUTES, StoreOrderBoard::minutes($order, $order->store)['chosen'] ?? 30);
    }
}
