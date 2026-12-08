<?php

namespace App\Listeners;

use App\Events\ItemSold;
use App\Models\Sale;

class RecordSale
{
    public function handle(ItemSold $event)
    {
        Sale::create([
            'item_id' => $event->item->item_id,
            'quantity' => $event->quantity,
            'total_price' => $event->total_price,
        ]);
    }
}
