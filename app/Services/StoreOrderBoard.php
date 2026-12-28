<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\Order;
use App\Models\Store;
use App\Support\AppClock;
use App\Support\ProducePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** The store's running orders, as the dashboard's live board shows them (RD-1). */
class StoreOrderBoard
{
    public const COLUMNS = ['new', 'preparing', 'ready', 'way'];

    /** A scheduled order that is accepted comes back to the board this long before its time. */
    public const SCHEDULED_BEFORE = 30;

    /** An order left open for longer than this is a forgotten one, not work of today. */
    private const FORGOTTEN_AFTER_DAYS = 2;

    /** The same orders as the store app's running list. */
    public static function running(Store $store): Builder
    {
        return Order::withoutGlobalScopes()->where('store_id', $store->id)->StoreOrder()->NotDigitalOrder()
            ->where(function ($query) use ($store) {
                if (self::storeConfirms($store)) {
                    $query->whereIn('order_status', ['pending', 'confirmed', 'accepted', 'processing', 'handover', 'picked_up']);

                    return;
                }
                $query->whereIn('order_status', ['confirmed', 'processing', 'handover', 'picked_up'])
                    ->orWhere(fn ($q) => $q->where('order_status', 'accepted')->where(fn ($q) => $q->whereNotNull('confirmed')->orWhere('payment_status', 'paid')))
                    ->orWhere(fn ($q) => $q->where('order_status', 'pending')->where('order_type', 'take_away'))
                    ->orWhere(fn ($q) => StorePushService::wherePendingAlertedAtPlacement($q));
            });
    }

    /** What is on the board now: without forgotten orders, and without accepted ones for later. */
    public static function current(Store $store): Builder
    {
        return self::running($store)->where('schedule_at', '>=', self::forgottenBefore())
            ->whereNot(fn ($q) => $q->where('scheduled', 1)->whereIn('order_status', ['confirmed', 'accepted'])
                ->where('schedule_at', '>', now()->addMinutes(self::SCHEDULED_BEFORE)));
    }

    public static function forgotten(Store $store): Builder
    {
        return self::running($store)->where('schedule_at', '<', self::forgottenBefore());
    }

    private static function forgottenBefore(): Carbon
    {
        return now()->subDays(self::FORGOTTEN_AFTER_DAYS);
    }

    /**
     * New orders that nobody at the store has reacted to: these make the
     * sound. Not the orders' "checked" column: that is also set for every
     * store when an admin opens the order list.
     *
     * @return Collection<int> ids
     */
    public static function unseen(Store $store, ?Collection $current = null): Collection
    {
        $current ??= self::current($store)->whereIn('order_status', ['pending', 'confirmed', 'accepted'])->get(['id', 'order_status', 'order_type', 'payment_method', 'confirmed']);
        $new = $current->filter(fn (Order $order) => self::column($order) === 'new' && !self::acceptedByStore($order, $store))->pluck('id');
        if ($new->isEmpty()) {
            return $new;
        }
        $seen = Cache::many($new->map(fn ($id) => self::seenKey($id))->all());

        return $new->filter(fn ($id) => $seen[self::seenKey($id)] === null)->values();
    }

    /** @param  int[]  $ids */
    public static function seen(array $ids): void
    {
        foreach ($ids as $id) {
            Cache::put(self::seenKey($id), 1, now()->addDays(self::FORGOTTEN_AFTER_DAYS + 1));
        }
    }

    private static function seenKey(int $id): string
    {
        return "store-order-seen:$id";
    }

    /** Said yes to in the store app, but not started yet. */
    private static function acceptedByStore(Order $order, Store $store): bool
    {
        return $order->confirmed && $order->payment_method === 'cash_on_delivery'
            && ($order->order_type === 'take_away' || self::storeConfirms($store));
    }

    /** Whether this store says yes to new delivery orders itself, or the rider does. */
    public static function storeConfirms(Store $store): bool
    {
        return config('order_confirmation_model') === 'store' || $store->sub_self_delivery;
    }

    public static function column(Order $order): ?string
    {
        return match ($order->order_status) {
            'pending', 'confirmed', 'accepted' => 'new',
            'processing' => 'preparing',
            'handover' => 'ready',
            'picked_up' => 'way',
            default => null,
        };
    }

    /** The one button of the card: accept (starts preparing), later (accepts for its time), ready, done, or none. */
    public static function next(Order $order, Store $store): ?string
    {
        return match (self::column($order)) {
            'new' => $order->order_status === 'pending' && self::isForLater($order) ? 'later' : 'accept',
            'preparing' => 'ready',
            'ready' => $order->order_type === 'take_away' || $store->sub_self_delivery ? 'done' : null,
            'way' => $store->sub_self_delivery ? 'done' : null,
            default => null,
        };
    }

    public static function canCancel(Order $order, Store $store): bool
    {
        return $order->order_status === 'pending' && !$order->confirmed && config('canceled_by_store')
            && ($order->order_type === 'take_away' || self::storeConfirms($store));
    }

    public static function isForLater(Order $order): bool
    {
        return $order->scheduled && Carbon::parse($order->schedule_at)->gt(now()->addMinutes(self::SCHEDULED_BEFORE));
    }

    /**
     * Minutes to choose from when accepting. The chosen one is what the store
     * usually takes for an order this size, else what its page promises.
     *
     * @return array{chosen: int, choices: int[], usual: bool}|null null when the store promises hours or days
     */
    public static function minutes(Order $order, Store $store): ?array
    {
        $usual = StoreInsightsService::prepTimeSuggestion($order);
        $chosen = $usual ? (int) $usual['minutes']
            : EstimatedDeliveryService::getStoreMinDeliveryTime($store) + StoreBusyService::extraMinutes($store);
        if ($chosen < 1 || $chosen > StoreOrderStep::MAX_MINUTES) {
            return null;
        }

        return ['chosen' => $chosen, 'choices' => array_values(array_unique([max(5, $chosen - 5), $chosen, $chosen + 10])), 'usual' => (bool) $usual];
    }

    /** What a card and the side panel show about one order. */
    public static function present(Order $order, Store $store): array
    {
        $column = self::column($order);
        $address = json_decode($order->delivery_address ?? '', true) ?: [];
        $since = match ($column) {
            'new' => $order->scheduled ? null : ($order->confirmed && $order->payment_method !== 'cash_on_delivery' ? $order->confirmed : $order->created_at),
            'ready' => $order->handover,
            default => null,
        };
        $rider = $order->delivery_man;
        $later = $order->scheduled && $column === 'new';

        return [
            'id' => $order->id,
            'column' => $column,
            'next' => self::next($order, $store),
            'cancel' => self::canCancel($order, $store),
            'pickup' => $order->order_type === 'take_away',
            'cash' => self::cashToCollect($order),
            'total' => self::money($order->order_amount),
            'prescription' => (bool) $order->prescription_order,
            'note' => trim((string) $order->order_note),
            'lines' => $order->details->map(fn ($detail) => self::line($detail))->all(),
            'customer' => trim((string) ($address['contact_person_name'] ?? '')) ?: trim("{$order->customer?->f_name} {$order->customer?->l_name}"),
            'phone' => ($address['contact_person_number'] ?? null) ?: $order->customer?->phone,
            'address' => $address,
            // For the clock on the card: counted up from "since", or down to "due".
            'since' => $since ? Carbon::parse($since)->timestamp : null,
            'due' => $column === 'preparing' && $order->processing && $order->processing_time
                ? Carbon::parse($order->processing)->addMinutes($order->processing_time)->timestamp : null,
            'at' => $later ? self::clock($order->schedule_at) : null,
            'arrives' => $column === 'way' && $order->estimated_delivery_at ? self::clock($order->estimated_delivery_at) : null,
            'rider' => $rider ? ['name' => trim("$rider->f_name $rider->l_name"), 'phone' => $rider->phone] : null,
            'needs_rider' => !$rider && $order->order_type === 'delivery' && in_array($column, ['preparing', 'ready'], true) && !$store->sub_self_delivery,
            'code' => in_array($column, ['preparing', 'ready'], true) && HandoverCodeService::enabled() && HandoverCodeService::appliesTo($order) ? HandoverCodeService::code($order->id) : null,
        ];
    }

    /** Cash that is still to be taken from the customer; null when it is all paid. */
    private static function cashToCollect(Order $order): ?string
    {
        if ($order->payment_status === 'paid') {
            return null;
        }
        if ($order->payment_method === 'cash_on_delivery') {
            return self::money($order->order_amount);
        }
        $due = $order->payments->where('payment_status', 'unpaid')->where('payment_method', 'cash_on_delivery')->sum('amount');

        return $due > 0 ? self::money($due) : null;
    }

    private static function line($detail): array
    {
        $item = json_decode($detail->item_details ?? '', true) ?: [];
        $name = collect($item['translations'] ?? [])->where('key', 'name')->where('locale', app()->getLocale())->value('value') ?: ($item['name'] ?? '');
        $options = [];
        foreach (json_decode($detail->variation ?? '', true) ?: [] as $variation) {
            if (isset($variation['values']) && is_array($variation['values'])) {
                $options[] = trim(($variation['name'] ?? '') . ': ' . implode(', ', array_column($variation['values'], 'label')), ': ');
            } elseif (!empty($variation['type'])) {
                $options[] = $variation['type'];
            }
        }
        foreach (json_decode($detail->add_ons ?? '', true) ?: [] as $addon) {
            $options[] = '+ ' . (($addon['quantity'] ?? 1) > 1 ? "{$addon['quantity']} × " : '') . self::whole($addon['name'] ?? '');
        }

        if ($wish = ProducePreference::label($detail->preference ?? null)) {
            $options[] = $wish; // "ripe later", for whoever picks the order
        }

        return [
            'id' => $detail->id,
            'item' => $detail->item_id,
            'quantity' => $detail->quantity,
            'name' => $name,
            'options' => $options,
            'sum' => $detail->price * $detail->quantity,
            'addons' => array_sum(array_map(fn ($addon) => ($addon['price'] ?? 0) * ($addon['quantity'] ?? 1), json_decode($detail->add_ons ?? '', true) ?: [])),
            'out' => $detail->unavailable_status, // null, waiting, remove, cancel
        ];
    }

    /** The bill, line by line, as the invoice counts it. */
    public static function bill(Order $order, array $lines): array
    {
        $extra = $order->total_tax_amount > 0 && $order->tax_status !== 'included' ? $order->total_tax_amount : 0;
        $discount = $order->store_discount_amount + $order->flash_admin_discount_amount + $order->flash_store_discount_amount;
        $items = $order->prescription_order
            ? $order->order_amount - $order->delivery_charge - $extra - $order->dm_tips - $order->additional_charge - $order->extra_packaging_amount + $order->coupon_discount_amount + $order->ref_bonus_amount + $order->store_discount_amount
            : array_sum(array_column($lines, 'sum')) + array_sum(array_column($lines, 'addons'));

        return array_filter([
            'items' => $items,
            'discount' => -$discount,
            'coupon' => -$order->coupon_discount_amount,
            'referral' => -$order->ref_bonus_amount,
            'tax' => $extra,
            'delivery' => $order->delivery_charge,
            'packaging' => $order->extra_packaging_amount,
            'service' => $order->additional_charge,
            'tip' => $order->dm_tips,
        ], fn ($amount) => round((float) $amount, 2) != 0);
    }

    /** "3:40 pm" today, "Mon 3:40 pm" on another day, in the store's time. */
    public static function clock($time): string
    {
        $time = Carbon::parse($time)->setTimezone(AppClock::timezone())->locale(app()->getLocale());

        return $time->translatedFormat($time->isSameDay(now(AppClock::timezone())) ? 'g:i a' : 'D g:i a');
    }

    /** "12 Dec, 3:40 pm" in the store's time; with the year when it is not this one. */
    public static function day($time): string
    {
        $time = Carbon::parse($time)->setTimezone(AppClock::timezone())->locale(app()->getLocale());

        return $time->translatedFormat(($time->isSameYear(now(AppClock::timezone())) ? 'j M' : 'j M Y') . ', g:i a');
    }

    /** An amount that keeps its order of number and sign inside Arabic words. */
    public static function money($amount): string
    {
        return self::whole(($amount < 0 ? '−' : '') . Helpers::format_currency(abs($amount)));
    }

    /** The same for money somebody is about to send or count: with its piastres when it has any, whatever the setting says. */
    public static function exact($amount): string
    {
        $digits = config('round_up_to_digit');
        if (abs($amount - round($amount)) >= .005) {
            config(['round_up_to_digit' => max(2, (int) $digits)]);
        }
        try {
            return self::money($amount);
        } finally {
            config(['round_up_to_digit' => $digits]);
        }
    }

    /** Words in either language that keep their own direction (Unicode isolate marks). */
    private static function whole(string $words): string
    {
        return "\u{2068}$words\u{2069}";
    }
}
