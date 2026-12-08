<?php

namespace App\Listeners;

use App\Events\ItemSold;

class UpdateStock
{
    public function handle(ItemSold $event)
    {
        // $event->item is the stock row already locked by SellController.
        $event->item->decrement('quantity', $event->quantity);
    }
}
