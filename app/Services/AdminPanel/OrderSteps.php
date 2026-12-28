<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Admin\OrderController;
use App\Models\CardRefund;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Refund;
use App\Services\NoonRefundService;
use App\Services\OrderComplaintService;
use App\Services\StoreOrderBoard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What Waddy does with one order: from the board, its page and the lists. The
 * old, proven actions do the work (wallets, stock, messages); here is what they
 * did not have: one decision at a time, checked against what the person saw,
 * and recorded with their name (AD-2).
 *
 * Every method answers ['ok' => bool, 'message' => string].
 */
class OrderSteps
{
    /** What an order can be set to by hand, in this order. */
    public const BY_HAND = ['pending', 'confirmed', 'processing', 'handover', 'picked_up'];

    /** After these an order is delivered, so money can be given back. */
    private const DELIVERED = ['delivered', 'refund_request_canceled'];

    /** The main button: accept, ready, picked, done. */
    public static function step(int $id, string $step, string $seen): array
    {
        return self::one($id, $seen, function (Order $order) use ($step) {
            $next = OrderBoard::next($order);
            if ($next === 'later' && $step === 'accept') {
                $step = 'later';
            }
            if ($next !== $step || $step === 'give') {
                return self::no($next === 'give' ? 'rider_first' : 'order_changed');
            }
            if (in_array($step, ['accept', 'later'], true)) {
                if ($order->order_status === 'pending') {
                    $answer = self::set($order, 'confirmed');
                    if (!$answer['ok'] || $step === 'later') {
                        return self::said($answer, 'done_accept', $order);
                    }
                }

                return self::said(self::set($order, 'processing', ['processing_time' => OrderBoard::minutes($order)]), 'done_accept', $order);
            }

            return self::said(self::set($order, ['ready' => 'handover', 'picked' => 'picked_up', 'done' => 'delivered'][$step]), "done_$step", $order);
        });
    }

    /** Put on another step by hand, also back: when somebody pressed the wrong button. */
    public static function byHand(int $id, string $to, string $seen): array
    {
        return self::one($id, $seen, function (Order $order) use ($to) {
            if (!in_array($order->order_status, OrderBoard::RUNNING, true) || !in_array($to, self::BY_HAND, true) || $to === $order->order_status) {
                return self::no('order_changed');
            }
            if ($to === 'picked_up' && OrderBoard::needsRider($order)) {
                return self::no('rider_first');
            }

            return self::said(self::set($order, $to, $to === 'processing' ? ['processing_time' => OrderBoard::minutes($order)] : []), 'done_set', $order);
        });
    }

    public static function cancel(int $id, string $reason, string $seen): array
    {
        return self::one($id, $seen, fn (Order $order) => in_array($order->order_status, OrderBoard::RUNNING, true)
            ? self::said(self::set($order, 'canceled', ['reason' => $reason]), 'done_cancel', $order) : self::no('order_changed'));
    }

    public static function give(int $id, int $riderId, string $seen): array
    {
        return self::one($id, $seen, function (Order $order) use ($riderId) {
            if (!in_array($order->order_status, OrderBoard::RUNNING, true) || $order->order_type !== 'delivery') {
                return self::no('order_changed');
            }
            // The old action asks only whether the rider is on shift: not whether they are blocked, or work here.
            $rider = DeliveryMan::where('status', 1)->where('zone_id', $order->zone_id)->find($riderId);
            if (!$rider || $order->store->sub_self_delivery) {
                return self::no('rider_gone');
            }
            $answer = ClassicAction::run(OrderController::class, 'add_delivery_man', [], ['order_id' => $order->id, 'delivery_man_id' => $riderId], 'GET');
            if ($answer['ok']) {
                self::note($order, 'given', ['name' => OrderBoard::name($rider)]);
            }

            return self::said($answer, 'done_give', $order, ['name' => OrderBoard::name($rider)]);
        });
    }

    // -------------------------------------------------------------- money back

    /** What can be given back of a delivered order, or null. */
    public static function refundable(Order $order): ?array
    {
        if (!in_array($order->order_status, self::DELIVERED, true) || $order->payment_status !== 'paid' || !$order->transaction || !OrderComplaintService::enabled()
            || Refund::where('order_id', $order->id)->where('refund_status', 'approved')->exists()) {
            return null;
        }
        $lines = [];
        foreach ($order->details as $detail) {
            $one = OrderComplaintService::quote($order, [['id' => $detail->id, 'quantity' => 1]]);
            if (is_array($one)) {
                $lines[] = ['id' => $detail->id, 'quantity' => (int) $detail->quantity, 'each' => $one['items'][0]['amount']];
            }
        }

        return ['lines' => $lines, 'all' => self::wholeAmount($order), 'delivery' => round((float) $order->delivery_charge, 2),
            'card' => NoonRefundService::refundRequestEligible($order), 'wallet' => !$order->is_guest && NoonRefundService::walletAvailable()];
    }

    /** All products: without delivery and tip, as the old action pays it. */
    private static function wholeAmount(Order $order): float
    {
        return round($order->order_amount - $order->delivery_charge - $order->dm_tips, (int) (config('round_up_to_digit') ?? 2));
    }

    /**
     * Waddy gives money back without a request from the customer.
     *
     * @param  array{what: string, items?: array, to: string, reason: string, amount: float}  $wish  what: all, items or delivery; amount: what the person saw
     */
    public static function refund(int $id, array $wish, string $seen): array
    {
        return self::one($id, $seen, function (Order $order) use ($wish) {
            $can = self::refundable($order);
            if (!$can) {
                return self::no('refund_not');
            }
            $items = null;
            if ($wish['what'] === 'all') {
                $amount = $can['all'];
            } elseif ($wish['what'] === 'delivery') {
                $amount = $can['delivery'];
                $items = [['kind' => 'delivery', 'name' => __('panel.bill_delivery'), 'quantity' => 1, 'amount' => $amount]];
            } else {
                $quote = OrderComplaintService::quote($order, $wish['items'] ?? []);
                if (is_string($quote)) {
                    return ['ok' => false, 'message' => translate($quote)];
                }
                [$items, $amount] = $quote['full'] ? [null, $can['all']] : [$quote['items'], $quote['amount']];
            }
            if ($amount <= 0 || abs($amount - (float) $wish['amount']) >= .02) {
                return self::no('order_changed'); // not the amount that was on the button
            }

            $refund = Refund::firstOrNew(['order_id' => $order->id]);
            $before = $refund->exists ? $refund->getRawOriginal() : null; // refused before, now given after all
            $refund->forceFill([
                'user_id' => $order->user_id, 'order_status' => 'delivered', 'refund_status' => 'pending', 'items' => $items, 'refund_amount' => $amount,
                'refund_method' => $wish['to'] === 'card' && $can['card'] ? 'card' : 'wallet', 'image' => $refund->image ?? '[]',
                'customer_reason' => $refund->customer_reason ?: $wish['reason'],
            ])->save();
            if ($order->order_status !== 'delivered') { // the old action gives the delivery fee back too in any other state
                DB::table('orders')->where('id', $order->id)->update(['order_status' => 'delivered']);
                $order->order_status = 'delivered';
                $order->syncOriginal();
            }
            $answer = $items === null ? self::set($order, 'refunded', ['admin_note' => $wish['reason']])
                : OrderComplaintService::approvePartial($order, $refund, $wish['reason']);
            if (!$answer['ok']) {
                $before ? DB::table('refunds')->where('id', $refund->id)->update($before) : $refund->delete();

                return $answer;
            }

            return self::givenBack($order, $refund, $wish['reason']);
        });
    }

    /** The customer's complaint: give the money back, or say no with a word why. */
    public static function decide(int $id, bool $yes, ?string $note, string $seen): array
    {
        return self::one($id, $seen, function (Order $order) use ($yes, $note) {
            if ($order->order_status !== 'refund_requested') {
                return self::no('order_changed');
            }
            if ($yes) {
                $answer = self::set($order, 'refunded', ['admin_note' => $note]);

                return $answer['ok'] ? self::givenBack($order, Refund::where('order_id', $order->id)->latest('id')->first(), $note) : $answer;
            }

            return self::said(ClassicAction::run(OrderController::class, 'order_refund_rejection', ['order_id' => $order->id, 'admin_note' => $note]), 'done_refuse', $order);
        });
    }

    private static function givenBack(Order $order, ?Refund $refund, ?string $why): array
    {
        $refund?->refresh();
        $amount = StoreOrderBoard::money($refund->refund_amount ?? self::wholeAmount($order));
        $how = in_array($refund?->refund_method, ['card', 'wallet'], true) ? $refund->refund_method : 'manual';
        self::note($order, 'refund', ['amount' => $amount], $why);

        return ['ok' => true, 'message' => __("admin.done_refund_$how", ['id' => $order->id, 'amount' => $amount])];
    }

    /** A card refund the bank did not take: send it again, or put it in the wallet. */
    public static function card(int $refundId, bool $again): array
    {
        $refund = CardRefund::findOrFail($refundId);

        return self::one((int) $refund->order_id, null, function (Order $order) use ($refund, $again) {
            $answer = ClassicAction::run(OrderController::class, $again ? 'card_refund_retry' : 'card_refund_wallet', [], ['id' => $refund->id]);

            return self::said($answer, $again ? 'done_card_again' : 'done_card_wallet', $order);
        });
    }

    // ----------------------------------------------------------- bank transfer

    /** @param  string  $verdict  yes: the money is there; cash: the customer pays in cash after all; no: not found */
    public static function transfer(int $id, string $verdict, ?string $note, string $seen): array
    {
        return self::one($id, $seen, function (Order $order) use ($verdict, $note) {
            $state = $order->offline_payments?->status;
            // Only an order that waits for its money: a second yes would set a running order back.
            if ($order->order_status !== 'pending' || !in_array($state, ['pending', 'denied'], true) || ($verdict === 'no' && $state === 'denied')) {
                return self::no('order_changed');
            }
            $answer = ClassicAction::run(OrderController::class, 'offline_payment', ['id' => $order->id, 'verify' => ['yes' => 'yes', 'cash' => 'switched_to_cod', 'no' => 'denied'][$verdict], 'note' => $note], [], 'GET');
            if ($answer['ok'] && $verdict !== 'yes') {
                self::note($order, "transfer_$verdict", [], $note);
            }

            return self::said($answer, "done_transfer_$verdict", $order);
        });
    }

    // ------------------------------------------------------- small corrections

    /** Name, phone and the words of the address. The point on the map, and with it the fee, stays. */
    public static function address(int $id, array $place, string $seen): array
    {
        return self::one($id, $seen, function (Order $order) use ($place) {
            if (!in_array($order->order_status, OrderBoard::RUNNING, true)) {
                return self::no('order_changed');
            }
            $order->delivery_address = json_encode(array_merge(json_decode($order->delivery_address ?? '', true) ?: [], $place), JSON_UNESCAPED_UNICODE);
            $order->save();
            self::note($order, 'address');

            return self::yes('saved');
        });
    }

    public static function reference(int $id, string $reference): array
    {
        return self::one($id, null, function (Order $order) use ($reference) {
            $order->transaction_reference = $reference;
            $order->save();
            self::note($order, 'reference');

            return self::yes('saved');
        });
    }

    /** One photo of the delivery goes. The old action deletes the file but leaves it on the list. */
    public static function removeProof(int $id, string $name): array
    {
        return self::one($id, null, function (Order $order) use ($name) {
            $nameOf = fn ($photo) => is_array($photo) ? $photo['img'] : $photo;
            [$gone, $kept] = collect(json_decode($order->order_proof ?? '', true) ?: [])->partition(fn ($photo) => $nameOf($photo) === $name);
            if ($gone->isNotEmpty()) {
                $order->order_proof = $kept->isEmpty() ? null : $kept->values()->toJson();
                $order->save();
                Helpers::check_and_delete('order/', $name);
            }

            return self::yes('saved');
        });
    }

    // ----------------------------------------------------------------- shared

    /**
     * One person at a time, the store included: it uses the same lock. What the order
     * is now must be what the person saw when they pressed.
     */
    private static function one(int $id, ?string $seen, callable $do): array
    {
        $lock = Cache::lock("store-order-step:$id", 30);
        if (!$lock->get()) {
            return self::no('order_changed');
        }
        try {
            $order = Order::StoreOrder()->find($id); // within the admin's zone
            if (!$order?->store) {
                return self::no('order_none');
            }

            return $seen !== null && $order->order_status !== $seen ? self::no('order_changed') : $do($order);
        } finally {
            $lock->release();
        }
    }

    private static function set(Order $order, string $status, array $more = []): array
    {
        return ClassicAction::run(OrderController::class, 'status', ['id' => $order->id, 'order_status' => $status] + $more, [], 'GET');
    }

    /** The old action's own words when it refused, ours when it is done. */
    private static function said(array $answer, string $done, Order $order, array $with = []): array
    {
        return $answer['ok'] ? ['ok' => true, 'message' => __("admin.$done", ['id' => $order->id] + $with)] : $answer;
    }

    private static function yes(string $text): array
    {
        return ['ok' => true, 'message' => __("admin.$text")];
    }

    private static function no(string $text): array
    {
        return ['ok' => false, 'message' => __("admin.$text")];
    }

    /** What is not a step of the order but should be in its history. */
    private static function note(Order $order, string $did, array $with = [], ?string $why = null): void
    {
        $status = Order::withoutGlobalScopes()->whereKey($order->id)->value('order_status');
        rescue(fn () => OrderStatusLog::logStatusChange($order, $status, $status, 'admin', auth('admin')->id(), $why ? mb_substr($why, 0, 250) : null, ['did' => $did] + $with));
    }
}
