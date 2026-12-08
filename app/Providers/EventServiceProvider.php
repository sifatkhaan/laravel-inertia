<?php

namespace App\Providers;

use App\Events\ItemSold;
use App\Listeners\RecordSale;
use App\Listeners\SendSaleNotification;
use App\Listeners\UpdateAuthorRating;
use App\Listeners\UpdateStock;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     * Order matters: the sale is recorded before the author rating is recalculated.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        ItemSold::class => [
            RecordSale::class,
            UpdateStock::class,
            UpdateAuthorRating::class,
            SendSaleNotification::class,
        ],
    ];

    public function boot()
    {
        //
    }

    public function shouldDiscoverEvents()
    {
        return false;
    }
}
