<?php

namespace App\Services\AdminPanel;

use App\Models\CardRefund;
use App\Models\Contact;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Store;
use App\Services\StoreDocumentService;
use App\Services\StoreHome;
use App\Services\StoreOrderBoard;
use App\Support\AdminAccess;
use App\Support\AppClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The admin's Home (AD-3): what needs Waddy now, each line with something to
 * press; today against the same hour yesterday; the zones now. Everybody sees
 * only what their role and zone allow. Texts are in lang/{locale}/admin.php.
 */
class HomeDesk
{
    /** Names said in one line. */
    private const NAMED = 3;

    /** Riders of a zone are called in once in this many minutes. */
    public const CALLED_MINUTES = 30;

    /** A store is asked for a new paper once in this many days. */
    public const ASKED_DAYS = 7;

    private ?Collection $orders = null;

    /** @return Collection<Order> the orders on the board, asked for once */
    private function orders(): Collection
    {
        return $this->orders ??= OrderBoard::orders();
    }

    /**
     * The most urgent first.
     *
     * @return list<array{key: string, icon: string, tone: string, title: string, about: string, do: array, more?: array}>
     *         do and more are buttons: text with one of url, open (an order at the side; riders to choose one), act (with body, ask) or call
     */
    public function needs(): array
    {
        $order = AdminAccess::can('admin.orders.board');

        return array_values(array_filter([
            ...($order ? $this->running() : []),
            ...($order ? $this->money() : []),
            AdminAccess::can('admin.message.list') ? $this->messages() : null,
            AdminAccess::can('admin.people.messages') ? $this->contacts() : null,
            AdminAccess::can('admin.stores.applications') ? $this->applications() : null,
            AdminAccess::can('admin.people.riders.applications') ? $this->riders() : null,
            ...(AdminAccess::can('admin.stores.papers') ? $this->papers() : []),
            AdminAccess::can('admin.stores.show') ? $this->angry() : null,
            AdminAccess::can('admin.products.approvals') ? $this->approvals() : null,
            AdminAccess::can('admin.money.payouts') ? $this->payouts() : null,
            AdminAccess::can('admin.grow.ads') ? $this->ads() : null,
            AdminAccess::can('admin.grow.campaigns') ? $this->joins() : null,
            AdminAccess::can('admin.grow.spots') ? $this->spots() : null,
            AdminAccess::can('admin.stores.clinics') ? $this->clinics() : null,
            AdminAccess::can('admin.grow.searches') ? $this->searches() : null,
        ]));
    }

    // ------------------------------------------------------------- running orders

    private function running(): array
    {
        $lines = [];
        $fresh = $this->orders()->filter(fn (Order $order) => Carbon::parse($order->schedule_at)->gte(now()->subHours(OrderBoard::OPEN_HOURS)));
        $tips = collect(OrderBoard::suggestions($fresh));

        foreach ($tips->where('key', 'store') as $tip) {
            $pause = ['text' => __($tip['open'] ? 'admin.pause_store' : 'admin.open_store'), 'act' => route('admin.orders.pause', $tip['id']), 'body' => ['open' => $tip['open'] ? 0 : 1]];
            $call = $tip['phone'] ? ['text' => __('panel.call'), 'call' => $tip['phone']] : null;
            $lines[] = self::line("store-$tip[id]", 'store', 'bad', $tip['title'], $tip['about'], $call ?? $pause, $call ? $pause : null);
        }

        // Each order is in one line only.
        $said = $tips->where('key', 'store')->pluck('id');
        $cards = $fresh->map(fn (Order $order) => OrderBoard::card($order) + ['store_id' => $order->store_id])->where('help', true)->sortByDesc('urgent');
        [$alone, $rest] = $cards->partition(fn ($card) => $card['do'] === 'give');
        [$new, $late] = $rest->reject(fn ($card) => $card['column'] === 'new' && $said->contains($card['store_id']))->partition(fn ($card) => $card['column'] === 'new');
        foreach (['new' => ['bag', $new], 'alone' => ['rider', $alone], 'late' => ['clock', $late]] as $kind => [$icon, $group]) {
            if ($group->isEmpty()) {
                continue;
            }
            $first = $group->first();
            $about = __('admin.need_about', ['store' => $first['store'], 'time' => $first['time']]);
            $open = ['text' => __($kind === 'alone' ? 'admin.give_rider' : 'panel.need_order_do'), 'open' => $first['id'], 'riders' => $kind === 'alone'];
            $all = ['text' => __('panel.need_orders_do'), 'url' => route('admin.orders.board') . '#help'];
            if ($group->count() === 1) {
                $call = $kind === 'new' && $first['phone'] ? ['text' => __('admin.call_store'), 'call' => $first['phone']] : null;
                $lines[] = self::line("$kind-$first[id]", $icon, 'bad', __("admin.need_{$kind}_one", ['id' => self::number($first['id'])]), $about, $call ?? $open, $call ? $open : null);
            } else {
                $lines[] = self::line($kind, $icon, 'bad', __("admin.need_$kind", ['count' => $group->count()]), __('admin.need_longest', ['id' => self::number($first['id'])]) . ' · ' . $about,
                    $kind === 'alone' ? $open : $all, $kind === 'alone' ? $all : null);
            }
        }

        foreach ($tips->where('key', 'zone') as $tip) {
            $lines[] = $this->fullZone($tip);
        }
        if ($open = $tips->firstWhere('key', 'old')) {
            $lines[] = self::line('open', 'orders', 'warm', $open['title'], $open['about'], ['text' => __('panel.need_orders_do'), 'url' => route('admin.orders.open', 'old')]);
        }

        return $lines;
    }

    private function fullZone(array $tip): array
    {
        $off = self::offShift((int) $tip['id'])->count();
        $list = AdminAccess::can('admin.people.riders') ? ['text' => __('admin.tip_riders'), 'url' => route('admin.people.riders')] : null;
        $called = Cache::get(self::calledKey((int) $tip['id']));
        $call = $off && !$called ? ['text' => __('admin.need_zone_do'), 'act' => route('admin.home.riders', $tip['id']), 'ask' => __('admin.need_zone_sure', ['count' => $off])] : null;
        $about = match (true) {
            (bool) $called => __('admin.need_zone_called', ['time' => StoreOrderBoard::clock($called)]),
            $off > 0 => __('admin.need_zone_off', ['count' => $off]),
            default => __('admin.need_zone_none'),
        };

        return self::line("zone-$tip[id]", 'rider', 'warm', $tip['title'], $about, $call ?? $list ?? ['text' => __('panel.need_orders_do'), 'url' => route('admin.orders.board')], $call ? $list : null);
    }

    /** Riders of a zone who could work but are not on shift, and whose phone can be reached. */
    public static function offShift(int $zone): Builder
    {
        return DeliveryMan::whereNull('store_id')->where('zone_id', $zone)->where('status', 1)->where('application_status', 'approved')->where('active', 0)
            ->whereNotNull('fcm_token')->whereNotIn('fcm_token', ['', '@']);
    }

    public static function calledKey(int $zone): string
    {
        return "home-riders-called:$zone";
    }

    // --------------------------------------------------------------- money of orders

    private function money(): array
    {
        $lines = [];
        $asked = Order::StoreOrder()->where('order_status', 'refund_requested')->orderByRaw('coalesce(refund_requested, updated_at)');
        if ($count = (clone $asked)->count()) {
            $first = $asked->first();
            $amount = Refund::where('order_id', $first->id)->latest('id')->value('refund_amount') ?? $first->order_amount - $first->delivery_charge - $first->dm_tips;
            $since = self::since($first->refund_requested ?? $first->updated_at);
            $lines[] = $count === 1
                ? self::line("refund-$first->id", 'cash', 'warm', __('admin.need_refund_one', ['id' => self::number($first->id)]), StoreOrderBoard::money($amount) . ' · ' . $since, ['text' => __('admin.need_decide'), 'open' => $first->id])
                : self::line('refund', 'cash', 'warm', __('admin.need_refund', ['count' => $count]), __('admin.need_oldest', ['time' => $since]), ['text' => __('admin.need_decide'), 'url' => route('admin.orders.refunds')]);
        }

        $failed = CardRefund::where('status', 'failed')->whereIn('order_id', Order::StoreOrder()->select('orders.id'))->orderBy('id');
        if ($count = (clone $failed)->count()) {
            $first = $failed->first();
            $lines[] = $count === 1
                ? self::line("card-$first->id", 'money', 'warm', __('admin.need_card_one'), __('admin.need_card_about', ['id' => self::number($first->order_id), 'amount' => StoreOrderBoard::money($first->amount)]),
                    ['text' => __('admin.need_card_do'), 'act' => route('admin.orders.card', $first->id), 'body' => ['how' => 'again']], ['text' => __('panel.need_order_do'), 'open' => $first->order_id])
                : self::line('card', 'money', 'warm', __('admin.need_card', ['count' => $count]), __('admin.need_card_many'), ['text' => __('admin.tip_show'), 'url' => route('admin.orders.refunds', ['show' => 'cards'])]);
        }

        $sent = Order::StoreOrder()->whereHas('offline_payments', fn ($q) => $q->where('status', 'pending'))->orderBy('id');
        if ($count = (clone $sent)->count()) {
            $first = $sent->first();
            $lines[] = self::line('transfer', 'money', 'warm', __('admin.need_transfer', ['count' => $count]), __('admin.need_oldest', ['time' => self::since($first->created_at)]),
                ['text' => __('admin.need_check')] + ($count === 1 ? ['open' => $first->id] : ['url' => route('admin.orders.transfers')]));
        }

        return $lines;
    }

    // -------------------------------------------------------------------- people

    private function messages(): ?array
    {
        $waiting = SupportInbox::waiting();
        if (!$count = (clone $waiting)->count()) {
            return null;
        }
        $first = SupportInbox::present(SupportInbox::nextFirst($waiting->with(SupportInbox::WITH))->first());

        return self::line('chat', 'chat', 'warm', __('admin.need_chat', ['count' => $count]), "\u{2068}$first[name]\u{2069} · $first[ago]", ['text' => __('admin.need_answer'), 'url' => route('admin.message.list', ['chat' => $first['id']])]);
    }

    private function contacts(): ?array
    {
        $unread = Contact::where('seen', 0)->orderBy('id');
        $count = (clone $unread)->count();

        return $count ? self::line('contact', 'doc', '', __('admin.need_contact', ['count' => $count]), "\u{2068}{$unread->first()->name}\u{2069} · " . self::since($unread->first()->created_at),
            ['text' => __('admin.need_answer'), 'url' => route('admin.people.messages')]) : null;
    }

    private function applications(): ?array
    {
        $new = StoreDesk::applications('waiting');
        $count = (clone $new)->count();

        return $count ? self::line('stores', 'store', '', __('admin.need_stores', ['count' => $count]), self::names($new->limit(self::NAMED)->get()->pluck('name'), $count),
            ['text' => __('admin.need_decide'), 'url' => route('admin.stores.applications')]) : null;
    }

    private function riders(): ?array
    {
        $new = DeliveryMan::whereNull('store_id')->where('application_status', 'pending')->orderBy('id');
        $count = (clone $new)->count();

        return $count ? self::line('riders', 'rider', '', __('admin.need_riders', ['count' => $count]), self::names($new->limit(self::NAMED)->get(['id', 'f_name', 'l_name'])->map(OrderBoard::name(...)), $count),
            ['text' => __('admin.need_decide'), 'url' => route('admin.people.riders.applications')]) : null;
    }

    private function papers(): array
    {
        $lines = [];
        if ($count = PaperDesk::waiting()->count()) {
            $lines[] = self::line('papers', 'doc', '', __('admin.need_papers', ['count' => $count]), __('admin.need_papers_about'), ['text' => __('admin.need_check'), 'url' => route('admin.stores.papers')]);
        }
        $ending = self::endingToAsk();
        if ($ending->isNotEmpty()) {
            $lines[] = self::line('ending', 'calendar', '', __('admin.need_ending', ['count' => $ending->count()]), self::names($ending->take(self::NAMED)->map(fn ($each) => $each['store']->name), $ending->count()),
                ['text' => __('admin.need_ending_do'), 'act' => route('admin.home.papers'), 'ask' => __('admin.need_ending_sure', ['count' => $ending->count()])]);
        }

        return $lines;
    }

    /** S5: stores that many customers complained about this week. */
    private function angry(): ?array
    {
        $angry = StoreDesk::angry();
        $stores = Store::whereIn('id', $angry->keys())->get()->sortByDesc(fn ($store) => $angry[$store->id])->values(); // within the person's zone
        if ($stores->isEmpty()) {
            return null;
        }
        $first = $stores->first();
        if ($stores->count() > 1) {
            return self::line('angry', 'warn', 'warm', __('admin.need_angry', ['count' => $stores->count()]), self::names($stores->take(self::NAMED)->pluck('name'), $stores->count()), ['text' => __('admin.tip_show'), 'url' => route('admin.stores.index', ['show' => 'angry'])]);
        }
        $call = $first->phone ? ['text' => __('admin.call_store'), 'call' => $first->phone] : null;

        return self::line("angry-$first->id", 'warn', 'warm', trans_choice('admin.need_angry_one', $angry[$first->id], ['count' => $angry[$first->id], 'store' => "\u{2068}$first->name\u{2069}"]), __('admin.need_angry_about'),
            ['text' => __('admin.pay_open_store'), 'url' => route('admin.stores.show', $first->id)], $call);
    }

    /** Stores with a paper that has ended or ends soon, and that were not asked for a new one lately. */
    public static function endingToAsk(): Collection
    {
        return StoreDocumentService::ending()->reject(fn ($each) => Cache::has(self::askedKey($each['store']->id)))->values();
    }

    public static function askedKey(int $store): string
    {
        return "home-paper-asked:$store";
    }

    /** Reviews somebody complained about, and places customers sent in. */
    private function spots(): ?array
    {
        ['reviews' => $reviews, 'ideas' => $ideas] = SpotsDesk::waiting();
        $about = array_filter([$reviews ? trans_choice('admin.need_spots_reviews', $reviews, ['count' => $reviews]) : null, $ideas ? trans_choice('admin.need_spots_ideas', $ideas, ['count' => $ideas]) : null]);

        return $about ? self::line('spots', 'grow', '', __('admin.need_spots'), implode(' · ', $about),
            ['text' => __('admin.need_check'), 'url' => route($reviews ? 'admin.grow.spots.reviews' : 'admin.grow.spots.ideas')]) : null;
    }

    private function clinics(): ?array
    {
        $new = ClinicDesk::applications('waiting');
        $count = (clone $new)->count();

        return $count ? self::line('clinics', 'store', '', trans_choice('admin.need_clinics', $count, ['count' => $count]), self::names($new->limit(self::NAMED)->get()->map->localizedName(), $count),
            ['text' => __('admin.need_check'), 'url' => route('admin.stores.clinics.applications')]) : null;
    }

    /** What several customers looked for and nobody near them sells. Read as it was last counted: Home does not wait for it. */
    private function searches(): ?array
    {
        $top = MissedSearches::ready()[0] ?? null;

        return $top ? self::line('searches', 'search', '', __('admin.need_search', ['words' => $top['words']]), trans_choice('admin.need_search_about', $top['people'], ['count' => $top['people'], 'zone' => $top['zone']]),
            ['text' => __('admin.need_check'), 'url' => route('admin.grow.searches')]) : null;
    }

    private function ads(): ?array
    {
        $waiting = PromoDesk::ads('waiting')->with('store')->orderBy('id');
        $count = (clone $waiting)->count();

        return $count ? self::line('ads', 'grow', '', __('admin.need_ads', ['count' => $count]), self::names($waiting->limit(self::NAMED)->get()->pluck('store.name'), $count),
            ['text' => __('admin.need_check'), 'url' => route('admin.grow.ads', ['show' => 'waiting'])]) : null;
    }

    private function joins(): ?array
    {
        $count = PromoDesk::asked();

        return $count ? self::line('joins', 'grow', '', __('admin.need_joins', ['count' => $count]), __('admin.need_joins_about'), ['text' => __('admin.need_check'), 'url' => route('admin.grow.campaigns')]) : null;
    }

    private function approvals(): ?array
    {
        $new = ApprovalDesk::waiting()->orderBy('id');
        $count = (clone $new)->count();

        return $count ? self::line('approvals', 'products', '', __('admin.need_approvals', ['count' => $count]), self::names($new->limit(self::NAMED)->get()->pluck('name'), $count),
            ['text' => __('admin.need_check'), 'url' => route('admin.products.approvals')]) : null;
    }

    private function payouts(): ?array
    {
        ['count' => $count, 'sum' => $sum] = PayoutDesk::total();
        if (!$count) {
            return null;
        }

        return self::line('payouts', 'money', '', __('admin.need_payouts', ['count' => $count]), __('admin.need_payouts_about', ['amount' => StoreOrderBoard::money($sum)]),
            ['text' => __('admin.need_decide'), 'url' => route('admin.money.payouts')]);
    }

    // --------------------------------------------------------------------- today

    /** Null for a person without the right. The amount only for those who may see reports. */
    public function today(): ?array
    {
        $sales = AdminAccess::can('admin.money.reports');
        if (!$sales && !AdminAccess::can('admin.orders.board')) {
            return null;
        }
        $now = AppClock::now();
        [$from, $before, $until] = [$now->copy()->startOfDay(), $now->copy()->subDay()->startOfDay(), $now->copy()->subDay()];
        $orders = Order::StoreOrder()->NotDigitalOrder()->where('created_at', '>=', $before->copy()->timezone(AppClock::storageTimezone()))
            ->toBase()->get(['id', 'order_amount', 'order_status', 'order_type', 'payment_method', 'scheduled', 'created_at', 'delivered']);
        $at = fn ($order) => Carbon::parse($order->created_at, AppClock::storageTimezone());
        $sum = function (Collection $orders) use ($at) {
            [$gone, $good] = $orders->partition(fn ($order) => in_array($order->order_status, ['canceled', 'failed'], true));
            $arrived = $good->filter(fn ($order) => $order->delivered && !$order->scheduled && $order->order_type === 'delivery');

            return ['sales' => round((float) $good->where('order_status', '!=', 'refunded')->sum('order_amount'), 2), 'orders' => $good->count(), 'canceled' => $gone->count(),
                'minutes' => $arrived->isEmpty() ? null : (int) round($arrived->avg(fn ($order) => $at($order)->diffInMinutes(Carbon::parse($order->delivered, AppClock::storageTimezone()))))];
        };

        return [
            'sales' => $sales,
            'now' => $sum($orders->filter(fn ($order) => $at($order)->gte($from))),
            'before' => $sum($orders->filter(fn ($order) => $at($order)->lte($until))),
            'hours' => StoreHome::hours($orders, $from, $now),
        ];
    }

    /** @return list<array{name: string, orders: int, riders: int, free: int, full: bool}> the busiest first */
    public function zones(): array
    {
        return AdminAccess::can('admin.orders.board') ? OrderBoard::zones($this->orders()) : [];
    }

    // -------------------------------------------------------------------- shared

    private static function line(string $key, string $icon, string $tone, string $title, string $about, array $do, ?array $more = null): array
    {
        return compact('key', 'icon', 'tone', 'title', 'about', 'do', 'more');
    }

    private static function number(int|string $id): string
    {
        return "\u{2068}#$id\u{2069}";
    }

    private static function since($time): string
    {
        return OrderBoard::ago($time);
    }

    /** "A, B, C and 4 more" */
    private static function names(iterable $names, int $count): string
    {
        $names = collect($names);
        $said = $names->map(fn ($name) => "\u{2068}$name\u{2069}")->implode(__('panel.comma'));

        return $count > $names->count() ? __('admin.need_names', ['names' => $said, 'count' => $count - $names->count()]) : $said;
    }
}
