<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * "There is news for this store" on `private-store.{id}`. Says nothing more:
 * everyone who works there can listen, and the open dashboard then asks for
 * what the signed-in person may see (StoreNews).
 */
class StoreNewsCame implements ShouldBroadcastNow
{
    public function __construct(public int $storeId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('store.' . $this->storeId);
    }

    public function broadcastAs(): string
    {
        return 'store.news';
    }

    public function broadcastWith(): array
    {
        return [];
    }
}
