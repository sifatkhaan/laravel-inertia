<?php

namespace App\Events;

use App\Models\ItemStock;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ItemSold
{
    use Dispatchable, SerializesModels;

    public $item;
    public $author;
    public $quantity;
    public $total_price;

    public function __construct(ItemStock $item, int $quantity)
    {
        $this->item = $item;
        $this->author = $item->item->author;
        $this->quantity = $quantity;
        $this->total_price = $item->item->price * $quantity;
    }
}
