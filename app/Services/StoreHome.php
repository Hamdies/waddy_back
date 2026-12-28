<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Vendor\ShellController;
use App\Models\BusinessSetting;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderTransaction;
use App\Models\Review;
use App\Models\Store;
use App\Models\UserInfo;
use App\Services\Search\CustomerSearches;
use App\Support\AppClock;
use App\Support\ReviewReplies;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The dashboard's Home (RD-2): what needs the store now, how today is going,
 * and the next hours. Every line of needs() has something to press.
 */
class StoreHome
{
    /** A new order that waited this long is said by name. */
    private const WAITING_MINUTES = 5;
    /** Late orders named one by one; the rest are one line. */
    private const LATE_SHOWN = 3;

    /** "8 orders are open, add 10 minutes?": at least this many, and this many times the usual. */
    private const BUSY_FROM = 5;
    private const BUSY_TIMES = 2;
    private const USUAL_DAYS = 14;
    private const USUAL_MIN_DAYS = 5;

    private const SOLD_DAYS = 14;
    /** An item that sold less than this in SOLD_DAYS is not missed. */
    private const SOLD_WELL = 3;
    private const GONE_SHOWN = 2;
    /** "Runs out around 6 pm" is said of what sells at least this many a day. */
    private const ENDS_FROM = 2;
    private const ENDS_SHOWN = 2;

    private const REVIEW_DAYS = 30;
    private const REVIEW_BAD = 3;
    private const REVIEWS_SHOWN = 2;

    private const BUSY_HOUR_WEEKS = 4;
    private const BUSY_HOUR_MIN_ORDERS = 10;

    private Carbon $now;
    private ?Collection $sold = null;

    /** @param  Closure(string): bool  $can  what the signed-in person may open */
    public function __construct(private Store $store, private Closure $can)
    {
        $this->now = AppClock::now();
    }

    /**
     * The most urgent first.
     *
     * @return list<array{key: string, icon: string, tone: string, title: string, about: string, button: string}>
     *         with one of: url, status, switch (item id), alert (low-stock number), review, upload (document type); and skip when it can be put away
     */
    public function needs(): array
    {
        $orders = ($this->can)('order') ? $this->orders() : [];

        return array_values(array_filter([
            $this->closed(),
            ...$orders,
            ...(($this->can)('item') ? $this->products() : []),
            ($this->can)('chat') ? $this->messages() : null,
            ...(($this->can)('reviews') ? $this->reviews() : []),
            ...(($this->can)('my_shop') ? $this->documents() : []),
        ]));
    }

    private function closed(): ?array
    {
        if ($this->store->active || $this->store->paused_until || !($this->can)('store_setup') || !$this->shouldBeOpen()) {
            return null;
        }

        return self::line('closed', 'store', 'bad', __('panel.need_closed'), __('panel.need_closed_about'), __('panel.need_closed_do'), ['status' => 'open']);
    }

    private function shouldBeOpen(): bool
    {
        $time = $this->now->format('H:i:s');

        return $this->store->schedules->contains(fn ($hours) => (int) $hours->day === $this->now->dayOfWeek && $hours->opening_time <= $time && $hours->closing_time > $time);
    }

    // ------------------------------------------------------------------ orders

    private function orders(): array
    {
        $running = StoreOrderBoard::current($this->store)->with(['delivery_man' => fn ($query) => $query->withoutGlobalScopes()])->orderBy('schedule_at')->get();
        $lines = [];

        $unseen = $running->whereIn('id', StoreOrderBoard::unseen($this->store, $running))
            ->filter(fn (Order $order) => !$order->scheduled && self::minutesSince($order->created_at) >= self::WAITING_MINUTES);
        if ($unseen->isNotEmpty()) {
            $minutes = $unseen->max(fn (Order $order) => self::minutesSince($order->created_at));
            $first = $unseen->sortBy('created_at')->first();
            $lines[] = $unseen->count() === 1
                ? self::line("new-$first->id", 'bag', 'bad', __('panel.need_new_one', ['id' => self::number($first->id), 'time' => self::length($minutes)]), self::name($first), __('panel.need_order_do'), ['url' => self::onBoard($first)])
                : self::line('new', 'bag', 'bad', __('panel.need_new', ['count' => $unseen->count()]), __('panel.need_new_about', ['time' => self::length($minutes)]), __('panel.need_orders_do'), ['url' => route('vendor.order.board')]);
        }

        $late = $running->where('order_status', 'processing')->filter(fn (Order $order) => $order->processing && $order->processing_time)
            ->map(fn (Order $order) => [$order, self::minutesSince(Carbon::parse($order->processing)->addMinutes($order->processing_time))])
            ->filter(fn ($pair) => $pair[1] >= 1)->sortByDesc(fn ($pair) => $pair[1])->values();
        foreach ($late->take(self::LATE_SHOWN) as [$order, $minutes]) {
            $lines[] = self::line("late-$order->id", 'clock', 'bad', __('panel.need_late', ['id' => self::number($order->id), 'time' => self::length($minutes)]), $this->whoWaits($order), __('panel.need_order_do'), ['url' => self::onBoard($order)]);
        }
        if ($late->count() > self::LATE_SHOWN) {
            $lines[] = self::line('late', 'clock', 'bad', __('panel.need_late_more', ['count' => $late->count() - self::LATE_SHOWN]), __('panel.need_late_more_about'), __('panel.need_orders_do'), ['url' => route('vendor.order.board')]);
        }

        $lines[] = $this->busy($running);

        if ($forgotten = StoreOrderBoard::forgotten($this->store)->count()) {
            $lines[] = self::line('forgotten', 'orders', 'warm', __('panel.need_forgotten', ['count' => $forgotten]), __('panel.need_forgotten_about'), __('panel.need_orders_do'), ['url' => route('vendor.order.list', 'unfinished')]);
        }

        return $lines;
    }

    private function whoWaits(Order $order): string
    {
        $rider = $order->delivery_man;

        return match (true) {
            $order->order_type === 'take_away' => __('panel.need_late_pickup'),
            $rider && $order->rider_at_store_at => __('panel.need_late_here'),
            (bool) $rider => __('panel.need_late_rider', ['name' => self::whole(trim("$rider->f_name $rider->l_name"))]),
            (bool) $this->store->sub_self_delivery => __('panel.need_late_own'),
            default => __('panel.board_no_rider'),
        };
    }

    /** S2: more orders in the kitchen than usual at this time of day. */
    private function busy(Collection $running): ?array
    {
        $open = $running->where('scheduled', 0)->filter(fn (Order $order) => in_array(StoreOrderBoard::column($order), ['new', 'preparing'], true))->count();
        if ($open < self::BUSY_FROM || !($this->can)('store_setup') || ShellController::current($this->store)['status'] !== 'open') {
            return null;
        }
        $usual = $this->usual();
        if ($usual === null || $open < self::BUSY_TIMES * $usual) {
            return null;
        }

        return self::line('busy', 'tip', 'warm', __('panel.need_busy', ['count' => $open, 'usual' => max(1, (int) round($usual))]), __('panel.need_busy_about'), __('panel.need_busy_do'), ['status' => 'extra10']);
    }

    /** Orders in the kitchen at this time of day, on average over the days the store worked at that time; null when there are too few. */
    public function usual(): ?float
    {
        $usual = Cache::remember("store_usual_open_{$this->store->id}", now()->addMinutes(15), function () {
            $moments = array_map(fn ($days) => now()->subDays($days), range(1, self::USUAL_DAYS));
            $orders = Order::withoutGlobalScopes()->where('store_id', $this->store->id)->StoreOrder()->NotDigitalOrder()->where('scheduled', 0)
                ->where(function ($query) use ($moments) {
                    foreach ($moments as $at) {
                        $query->orWhereBetween('created_at', [$at->copy()->subHours(3), $at]);
                    }
                })->toBase()->get(['created_at', 'handover', 'picked_up', 'delivered', 'canceled', 'failed']);
            $days = [];
            foreach ($moments as $day => $at) {
                foreach ($orders as $order) {
                    $placed = Carbon::parse($order->created_at);
                    if ($placed->lte($at) && $placed->gte($at->copy()->subHours(3))) {
                        $left = $order->handover ?? $order->picked_up ?? $order->delivered ?? $order->canceled ?? $order->failed;
                        $days[$day] = ($days[$day] ?? 0) + ($left && Carbon::parse($left)->gt($at) ? 1 : 0);
                    }
                }
            }

            return count($days) >= self::USUAL_MIN_DAYS ? array_sum($days) / count($days) : -1;
        });

        return $usual < 0 ? null : (float) $usual;
    }

    // ---------------------------------------------------------------- products

    private function products(): array
    {
        $menu = new StoreMenuService($this->store);
        $lowAt = $menu->lowAt();
        $lines = $this->sold()->filter(fn ($item) => $item['sold'] >= self::SOLD_WELL && (($item['status'] === 0 && !$item['available_again_at']) || ($lowAt !== null && $item['stock'] <= 0)))
            ->take(self::GONE_SHOWN)->map(function ($item) use ($lowAt) {
                $noStock = $lowAt !== null && $item['stock'] <= 0;
                $name = self::whole($item['name']);
                $do = match (true) {
                    $noStock => ['url' => route($item['has_variations'] ? 'vendor.item.list' : 'vendor.item.stock-count', ['search' => $item['name']])],
                    (bool) $this->store->item_section => ['switch' => $item['id']],
                    default => ['url' => route('vendor.item.list', ['search' => $item['name']])],
                };

                return self::line("gone-{$item['id']}", 'products', 'warm', __($noStock ? 'panel.need_out' : 'panel.need_off', ['name' => $name]), __('panel.need_gone_about', ['count' => $item['sold']]),
                    __($noStock ? 'panel.need_out_do' : 'panel.need_off_do'), $do);
            })->values()->all();

        if ($lowAt !== null) {
            array_push($lines, ...$this->ending($menu));
            $lines[] = $this->runsOut($menu, $lowAt);
        }
        if ($low = $menu->lowCount()) {
            $names = implode(__('panel.comma'), array_map(self::whole(...), $menu->lowNames()));
            $lines[] = self::line('low', 'products', 'warm', $low === 1 ? __('panel.low_stock_one', ['name' => $names]) : __('panel.low_stock_many', ['count' => number_format($low)]),
                $low === 1 ? __('panel.need_low_about') : $names, __('panel.need_out_do'), ['url' => route('vendor.item.stock-limit-list')]);
        }
        $lines[] = $this->searched();

        return array_filter($lines);
    }

    /** S4: a product that keeps running out, and the alert that would have been in time. */
    private function runsOut(StoreMenuService $menu, int $lowAt): ?array
    {
        $tip = StoreTips::runsOut($menu, new StoreStockSpeed($this->store), $this->store->id);

        return $tip ? self::line("alert-{$tip['id']}", 'tip', '', __('panel.need_alert', ['name' => self::whole($tip['name']), 'count' => $tip['times']]),
            __('panel.need_alert_about', ['now' => $lowAt, 'alert' => $tip['alert'], 'count' => $tip['low']]), __('panel.need_alert_do', ['alert' => $tip['alert']]), ['alert' => $tip['alert'], 'skip' => "alert:{$tip['id']}"]) : null;
    }

    /** S9: what customers near this store looked for, and it does not sell. */
    private function searched(): ?array
    {
        $tip = $this->store->item_section ? CustomerSearches::missing($this->store) : null;

        return $tip ? self::line('search-' . md5($tip['words']), 'search', '', __('panel.need_search', ['words' => self::quote($tip['words'])]), __('panel.need_search_about', ['count' => $tip['people']]),
            __('panel.need_search_do'), ['url' => route('vendor.item.add-new', ['name' => $tip['words']]), 'skip' => CustomerSearches::tip($tip['words'])]) : null;
    }

    /** What will run out today at the speed it sells, the first one first. */
    private function ending(StoreMenuService $menu): array
    {
        $speed = new StoreStockSpeed($this->store);
        $ends = [];
        foreach ($menu->rows($speed->fast(self::ENDS_FROM, 200)) as $item) {
            $at = $item['status'] ? $speed->lasts($item['id'], $item['stock'])['at'] ?? null : null;
            if ($at) {
                $ends[] = $item + ['at' => $at];
            }
        }

        return collect($ends)->sortBy('at')->take(self::ENDS_SHOWN)->map(fn ($item) => self::line("ends-{$item['id']}", 'clock', 'warm',
            __('panel.need_ends', ['name' => self::whole($item['name']), 'time' => StoreStockSpeed::hour($item['at'])]),
            __('panel.need_ends_about', ['count' => $item['stock'], 'usual' => (int) round($speed->perDay($item['id']))]),
            __('panel.need_out_do'), ['url' => route('vendor.item.list', ['search' => $item['name']])]))->values()->all();
    }

    /** What sold most in the last two weeks, best first: product rows with "sold". */
    public function sold(): Collection
    {
        if ($this->sold) {
            return $this->sold;
        }
        $quantities = Cache::remember("store_sold_{$this->store->id}", now()->addMinutes(15), fn () => OrderDetail::query()->toBase()
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->where('orders.store_id', $this->store->id)->where('orders.order_status', 'delivered')->where('orders.created_at', '>=', now()->subDays(self::SOLD_DAYS))
            ->whereNotNull('order_details.item_id')
            ->groupBy('order_details.item_id')->selectRaw('order_details.item_id, SUM(order_details.quantity) AS sold')
            ->orderByDesc('sold')->orderBy('order_details.item_id')->limit(30)->pluck('sold', 'item_id')->map(fn ($sold) => (int) $sold)->all());
        $rows = array_column((new StoreMenuService($this->store))->rows(array_keys($quantities)), null, 'id');

        return $this->sold = collect($quantities)->map(fn ($sold, $id) => isset($rows[$id]) ? $rows[$id] + ['sold' => $sold] : null)->filter()->values();
    }

    // ------------------------------------------------------ messages and reviews

    /** Conversations in which the customer (or Waddy) wrote last and nobody here has read it. */
    public static function unread(Store $store)
    {
        $self = UserInfo::where('vendor_id', $store->vendor_id)->value('id');

        return $self ? Conversation::whereUser($self)->where('unread_message_count', '>', 0)->whereHas('last_message', fn ($query) => $query->where('sender_id', '<>', $self)) : null;
    }

    private function messages(): ?array
    {
        $unread = self::unread($this->store)?->with(['last_message', 'last_message.sender'])->orderByDesc('last_message_id')->limit(50)->get();
        if (!$unread || $unread->isEmpty()) {
            return null;
        }
        $last = $unread->first()->last_message;
        $name = trim("{$last->sender?->f_name} {$last->sender?->l_name}") ?: 'Waddy';

        return self::line('messages', 'chat', '', $unread->count() === 1 ? __('panel.need_message', ['name' => self::whole($name)]) : __('panel.need_messages', ['count' => $unread->count()]),
            $last->message ? self::quote($last->message) : __('panel.need_message_photo'), __('panel.need_message_do'),
            ['url' => route('vendor.message.list', $unread->count() === 1 ? ['conversation' => $unread->first()->id] : [])]);
    }

    private function reviews(): array
    {
        if (BusinessSetting::where('key', 'store_review_reply')->value('value') != '1') {
            return [];
        }
        // A review gets its store_id only with the reply, so it is found by its product.
        return Review::with(['item' => fn ($query) => $query->withoutGlobalScopes(), 'customer' => fn ($query) => $query->withoutGlobalScopes()])
            ->whereHas('item', fn ($query) => $query->withoutGlobalScopes()->where('store_id', $this->store->id))
            ->where('created_at', '>=', now()->subDays(self::REVIEW_DAYS))->where('rating', '<=', self::REVIEW_BAD)
            ->where(fn ($query) => $query->whereNull('reply')->orWhere('reply', ''))
            ->latest('id')->limit(self::REVIEWS_SHOWN)->get()
            ->map(fn (Review $review) => self::line("review-$review->id", 'star', '', __('panel.need_review', ['stars' => $review->rating]),
                trim((string) $review->comment) !== '' ? self::quote($review->comment) : self::whole((string) $review->item?->name), __('panel.need_review_do'),
                ['review' => ['id' => $review->id, 'stars' => $review->rating, 'comment' => trim((string) $review->comment), 'item' => (string) $review->item?->name, 'replies' => ReviewReplies::for((int) $review->rating, $review->comment),
                    'customer' => trim("{$review->customer?->f_name} {$review->customer?->l_name}") ?: __('panel.customer')]]))
            ->all();
    }

    // --------------------------------------------------------------- documents

    /** Papers that were refused, have ended or end soon. A paper that was never sent is not pressed for here. */
    private function documents(): array
    {
        $lines = [];
        foreach (StoreDocumentService::overview($this->store) as $document) {
            if ($document['type'] === 'bank' || !in_array($document['state'], ['rejected', 'expired', 'expiring'], true)) {
                continue;
            }
            $label = StoreDocumentService::label($document['type'], $this->store->module?->module_type)[app()->getLocale() === 'ar' ? 1 : 0];
            $ends = $document['expires_at'] ? Carbon::parse($document['expires_at'])->locale(app()->getLocale())->translatedFormat('j F Y') : '';
            [$title, $about] = match ($document['state']) {
                'rejected' => [__('panel.need_paper_rejected', ['name' => $label]), $document['note'] ? self::quote($document['note']) : __('panel.need_paper_rejected_about')],
                'expired' => [__('panel.need_paper_expired', ['name' => $label]), __('panel.need_paper_expired_about', ['date' => $ends])],
                default => [__('panel.need_paper_ends', ['name' => $label, 'count' => $document['days_left']]), __('panel.need_paper_ends_about', ['date' => $ends])],
            };
            $lines[] = self::line("paper-{$document['type']}", 'doc', $document['state'] === 'expiring' ? 'warm' : 'bad', $title, $about, __('panel.need_paper_do'), ['upload' => ['type' => $document['type'], 'name' => $label]]);
        }

        return $lines;
    }

    // ------------------------------------------------------------------- today

    /**
     * Today against yesterday up to the same time, counted as the app's
     * Reports screen counts it (StoreSalesReportService).
     */
    public function today(): array
    {
        [$from, $to, $prevFrom, $prevTo] = StoreSalesReportService::window('today', $this->now);
        $stored = fn (Carbon $time) => $time->copy()->timezone(AppClock::storageTimezone());
        $orders = Order::withoutGlobalScopes()->where('store_id', $this->store->id)->whereBetween('created_at', [$stored($prevFrom), $stored($to)])
            ->get(['id', 'order_amount', 'order_status', 'order_type', 'payment_method', 'canceled_by', 'created_at', 'processing', 'handover', 'delivered', 'promised_delivery_at']);
        $totals = array_map(function (Collection $orders) {
            $delivered = $orders->where('order_status', 'delivered');
            $health = StoreSalesReportService::health($orders);

            return ['sales' => round((float) $delivered->sum('order_amount'), 2), 'orders' => $delivered->count(), 'canceled' => $health['canceled'] + $health['rejected'], 'prep' => StoreSalesReportService::prepMinutes($delivered)];
        }, StoreSalesReportService::split($orders, $from, $prevTo));

        return ['now' => $totals[0], 'before' => $totals[1], 'hours' => self::hours($orders, $from, $this->now)];
    }

    /** Orders placed per hour today and all of yesterday, from the first hour with an order to the last. Also for the admin's Home. */
    public static function hours(Collection $orders, Carbon $from, Carbon $now): array
    {
        $count = [array_fill(0, 24, 0), array_fill(0, 24, 0)];
        foreach ($orders as $order) {
            if (in_array($order->order_status, ['canceled', 'failed'], true) || ($order->order_status === 'pending' && in_array($order->payment_method, ['digital_payment', 'offline_payment'], true))) {
                continue;
            }
            $at = Carbon::parse($order->created_at, AppClock::storageTimezone())->timezone(AppClock::timezone());
            $count[$at->gte($from) ? 0 : 1][$at->hour]++;
        }
        $used = array_keys(array_filter(range(0, 23), fn ($hour) => $count[0][$hour] + $count[1][$hour] > 0));
        if (!$used) {
            return [];
        }
        // At least eight hours, so one early order does not fill the chart.
        [$first, $last] = [min($used), max($used)];
        $last = min(23, max($last, $first + 7));
        $first = max(0, min($first, $last - 7));

        return array_map(fn ($hour) => ['hour' => self::hour($hour, $now), 'short' => $hour % 12 ?: 12, 'today' => $hour <= $now->hour ? $count[0][$hour] : null, 'yesterday' => $count[1][$hour]], range($first, $last));
    }

    /**
     * What the store earned and Waddy's commission, for each month of this year.
     *
     * @return list<array{month: string, short: string, earned: float, commission: float}>
     */
    public function year(): array
    {
        $rows = OrderTransaction::NotRefunded()->where('vendor_id', $this->store->vendor_id)->whereBetween('created_at', [now()->startOfYear(), now()->endOfYear()])
            ->selectRaw('MONTH(created_at) AS month, SUM(store_amount) AS earned, SUM(admin_commission + admin_expense - delivery_fee_comission) AS commission')
            ->groupBy('month')->toBase()->get()->keyBy('month');

        return array_map(function ($month) use ($rows) {
            $name = Carbon::create($this->now->year, $month)->locale(app()->getLocale());

            return ['month' => $name->translatedFormat('F'), 'short' => $name->isoFormat(app()->getLocale() === 'ar' ? 'MMMM' : 'MMM'),
                'earned' => round((float) ($rows[$month]->earned ?? 0), 2), 'commission' => round((float) ($rows[$month]->commission ?? 0), 2)];
        }, range(1, 12));
    }

    // -------------------------------------------------------------- next hours

    /** @return list<array{when: string, text: string, url: ?string, at: int}> */
    public function next(): array
    {
        $rows = [];
        if (($this->can)('order')) {
            $soon = StoreOrderBoard::running($this->store)->where('scheduled', 1)->whereIn('order_status', ['pending', 'confirmed', 'accepted'])
                ->whereBetween('schedule_at', [now(), now()->addHours(12)])->orderBy('schedule_at')->limit(5)->get();
            foreach ($soon as $order) {
                $at = Carbon::parse($order->schedule_at);
                $minutes = StoreOrderBoard::minutes($order->setRelation('store', $this->store), $this->store)['chosen'] ?? null;
                $start = $minutes ? $at->copy()->subMinutes($minutes) : null;
                $waits = $order->order_status === 'pending' && StoreOrderBoard::next($order, $this->store) === 'later';
                $rows[] = [
                    'at' => $at->timestamp, 'when' => StoreOrderBoard::clock($at), 'url' => $waits || !StoreOrderBoard::isForLater($order) ? self::onBoard($order) : route('vendor.order.details', $order->id),
                    'text' => __($waits ? 'panel.next_order_waits' : ($start?->isFuture() ? 'panel.next_order' : 'panel.next_order_now'), ['id' => self::number($order->id), 'time' => $start ? StoreOrderBoard::clock($start) : '']),
                ];
            }
        }
        $busiest = $this->busiestHour();
        if ($busiest !== null && $busiest >= $this->now->hour) {
            $rows[] = ['at' => $this->now->copy()->setTime($busiest, 0)->timestamp, 'when' => self::hour($busiest, $this->now), 'url' => null, 'text' => __($busiest === $this->now->hour ? 'panel.next_busiest_now' : 'panel.next_busiest')];
        }
        usort($rows, fn ($a, $b) => $a['at'] <=> $b['at']);

        return $rows;
    }

    /** The hour (0 to 23) that had the most orders on this weekday in the last weeks. */
    public function busiestHour(): ?int
    {
        $today = $this->now->copy()->startOfDay();

        $hour = Cache::remember("store_busiest_hour_{$this->store->id}_" . $today->toDateString(), now()->addHours(3), function () use ($today) {
            $count = array_fill(0, 24, 0);
            foreach (range(1, self::BUSY_HOUR_WEEKS) as $week) {
                $day = $today->copy()->subWeeks($week);
                $placed = Order::withoutGlobalScopes()->where('store_id', $this->store->id)->where('order_status', 'delivered')
                    ->whereBetween('created_at', [$day->copy()->timezone(AppClock::storageTimezone()), $day->copy()->endOfDay()->timezone(AppClock::storageTimezone())])->toBase()->pluck('created_at');
                foreach ($placed as $at) {
                    $count[Carbon::parse($at, AppClock::storageTimezone())->timezone(AppClock::timezone())->hour]++;
                }
            }

            return array_sum($count) >= self::BUSY_HOUR_MIN_ORDERS ? array_search(max($count), $count, true) : -1;
        });

        return $hour < 0 ? null : $hour;
    }

    // ------------------------------------------------------------------- words

    private static function line(string $key, string $icon, string $tone, string $title, string $about, string $button, array $do): array
    {
        return compact('key', 'icon', 'tone', 'title', 'about', 'button') + $do;
    }

    /** "6 pm" */
    private static function hour(int $hour, Carbon $now): string
    {
        return $now->copy()->setTime($hour, 0)->locale(app()->getLocale())->translatedFormat('g a');
    }

    private static function minutesSince($time): int
    {
        return (int) floor(Carbon::parse($time)->diffInSeconds(now(), false) / 60);
    }

    private static function length(int $minutes): string
    {
        return $minutes < 100 ? __('panel.board_min', ['min' => $minutes]) : __('panel.board_hour', ['count' => (int) round($minutes / 60)]);
    }

    private static function name(Order $order): string
    {
        $address = json_decode($order->delivery_address ?? '', true) ?: [];

        return self::whole(trim((string) ($address['contact_person_name'] ?? '')) ?: trim("{$order->customer?->f_name} {$order->customer?->l_name}") ?: __('panel.board_guest'));
    }

    private static function onBoard(Order $order): string
    {
        return route('vendor.order.board') . "#$order->id";
    }

    private static function number(int $id): string
    {
        return self::whole("#$id");
    }

    private static function quote(string $words): string
    {
        return '"' . self::whole(mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $words)), 0, 110, '…')) . '"';
    }

    /** Words that keep their own direction inside the other language (Unicode isolate marks). */
    private static function whole(string $words): string
    {
        return "\u{2068}$words\u{2069}";
    }
}
