<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\CentralLogics\OrderLogic;
use App\Models\BusinessSetting;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Store;
use Illuminate\Support\Facades\Cache;

/**
 * The store moves one of its orders to the next step from the dashboard: the
 * live board and the order page both come here, so they follow the same rules.
 */
class StoreOrderStep
{
    public const MAX_MINUTES = 180;

    /** From which states the store may set each status. */
    private const FROM = [
        'confirmed' => ['pending'],
        'processing' => ['pending', 'confirmed', 'accepted'],
        'handover' => ['confirmed', 'accepted', 'processing'],
        'delivered' => ['handover', 'picked_up'],
        'canceled' => ['pending'],
    ];

    /**
     * Accept a new order: say yes to it and start preparing. An order for
     * later is only said yes to, and starts when its time comes.
     */
    public static function accept(Order $order, Store $store, ?int $minutes): ?string
    {
        $mayConfirm = $order->order_type === 'take_away' || StoreOrderBoard::storeConfirms($store);
        if ($order->order_status === 'pending' && $mayConfirm) {
            $error = self::move($order, $store, 'confirmed');
            if ($error || StoreOrderBoard::isForLater($order)) {
                return $error;
            }
        }

        return self::move($order, $store, 'processing', ['minutes' => $minutes]);
    }

    /**
     * @param  array{minutes?: ?int, otp?: ?string, reason?: ?string}  $with
     * @return string|null what is wrong, as a key of lang/panel.php; null when it is done
     */
    public static function move(Order $order, Store $store, string $to, array $with = []): ?string
    {
        // Two people, or a double click: the second one must find it already done.
        $lock = Cache::lock("store-order-step:$order->id", 20);
        if (!$lock->get()) {
            return 'panel.no_changed';
        }
        try {
            $order->refresh();
            if ($error = self::refusal($order, $store, $to, $with)) {
                return $error;
            }
            if ($to === 'delivered' && !self::settle($order)) {
                return 'panel.failed';
            }
            if ($to === 'canceled') {
                OrderLogic::refund_before_delivered($order);
                Helpers::increment_order_count($store);
                $order->cancellation_reason = $with['reason'] ?? null;
                $order->canceled_by = 'store';
            }
            if (in_array($to, ['canceled', 'delivered'], true) && $order->delivery_man) {
                $order->delivery_man->current_orders = max(0, $order->delivery_man->current_orders - 1);
                $order->delivery_man->save();
            }
            if ($to === 'processing') {
                $order->processing_time = ($with['minutes'] ?? null)
                    ?: EstimatedDeliveryService::getStoreMinDeliveryTime($store) + StoreBusyService::extraMinutes($store);
            }
            $order->order_status = $to;
            $order->estimated_delivery_at = EstimatedDeliveryService::recalculateOnStatusChange($order, $to) ?? $order->estimated_delivery_at;
            $order->$to = now();
            $order->checked = 1;
            $order->save();
        } finally {
            $lock->release();
        }
        Helpers::send_order_notification($order);

        return null;
    }

    private static function refusal(Order $order, Store $store, string $to, array $with): ?string
    {
        if ($order->delivered) {
            return 'panel.no_delivered';
        }
        if ($to === 'canceled') {
            if (!config('canceled_by_store')) {
                return 'panel.no_cancel';
            }
            if ($order->confirmed) {
                return 'panel.no_cancel_accepted';
            }
        }
        if ($to === 'delivered' && $order->order_type !== 'take_away' && !$store->sub_self_delivery) {
            return 'panel.no_deliver';
        }
        if ($to === 'confirmed' && $order->order_type !== 'take_away' && !StoreOrderBoard::storeConfirms($store)) {
            return 'panel.no_accept';
        }
        if (!in_array($order->order_status, self::FROM[$to], true)) {
            return 'panel.no_changed';
        }
        if ($to === 'delivered' && self::needsCode()) {
            if (blank($with['otp'] ?? null)) {
                return 'panel.no_code';
            }
            if (!hash_equals((string) $order->otp, trim((string) $with['otp']))) {
                return 'panel.no_code_wrong';
            }
        }

        return null;
    }

    /** Whether the customer's code is asked for when the store hands an order over itself. */
    public static function needsCode(): bool
    {
        return (bool) BusinessSetting::where('key', 'order_delivery_verification')->value('value');
    }

    /** The money and the counts of an order that the store handed over itself. */
    private static function settle(Order $order): bool
    {
        if ($order->transaction === null) {
            $unpaid = OrderPayment::where('payment_status', 'unpaid')->where('order_id', $order->id)->value('payment_method');
            $cash = in_array('cash_on_delivery', [$order->payment_method, $unpaid], true);
            if (!OrderLogic::create_transaction($order, $cash ? 'store' : 'admin', null)) {
                return false;
            }
        }
        $order->payment_status = 'paid';
        OrderLogic::update_unpaid_order_payment(order_id: $order->id, payment_method: $order->payment_method);
        $order->details->each(fn ($detail) => $detail->item?->increment('order_count'));
        if (!$order->is_guest) {
            $order->customer?->increment('order_count');
        }
        $order->store->increment('order_count');
        $order->delivery_man?->increment('order_count');

        return true;
    }
}
