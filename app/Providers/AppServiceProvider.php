<?php

namespace App\Providers;

use App\Events\ItemSold;
use App\Listeners\RecordSale;
use App\Listeners\SendSaleNotification;
use App\Listeners\UpdateAuthorRating;
use App\Listeners\UpdateStock;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Order matters: the sale is recorded before the author rating is recalculated.
        foreach ([RecordSale::class, UpdateStock::class, UpdateAuthorRating::class, SendSaleNotification::class] as $listener) {
            Event::listen(ItemSold::class, $listener);
        }
    }
}
