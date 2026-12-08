<?php

namespace App\Listeners;

use App\Events\ItemSold;
use App\Mail\SaleNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendSaleNotification
{
    public function handle(ItemSold $event)
    {
        $author = $event->author;
        if (!$author || !$author->email) {
            return;
        }

        // A mail failure must not roll back or fail the sale itself.
        try {
            Mail::to($author->email)->send(new SaleNotification($event->item->item, $event->quantity));
        } catch (Throwable $e) {
            Log::error('Sale notification mail failed', [
                'item_id' => $event->item->item->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
