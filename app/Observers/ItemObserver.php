<?php

namespace App\Observers;

use App\Models\Item;
use App\Services\Search\CustomerSearches;
use App\Services\StoreTips;

class ItemObserver
{
    public function created(Item $item): void
    {
        CustomerSearches::look((int) $item->store_id);
    }

    public function updated(Item $item): void
    {
        if ($item->wasChanged('stock')) {
            StoreTips::stockChanged($item->id, (int) $item->store_id, (int) $item->getRawOriginal('stock'), (int) $item->stock);
        }
        if ($item->wasChanged('name')) {
            CustomerSearches::look((int) $item->store_id);
        }
    }
}
