<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\MetaConversionsService;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Dispatched with dispatchAfterResponse() from every point where an order can
 * become a real purchase: placement, gateway settlement, a switch to cash and
 * an approved offline payment. The Graph API round trip happens after the
 * customer has their answer, never on the critical path.
 *
 * Dispatching early or twice is safe: reportPurchase() checks the order as it
 * stands now and reports each order once.
 */
class SendMetaPurchaseEvent
{
    use Dispatchable;

    public function __construct(private readonly int $orderId)
    {
    }

    public function handle(): void
    {
        $order = Order::find($this->orderId);
        if ($order) {
            MetaConversionsService::reportPurchase($order);
        }
    }
}
