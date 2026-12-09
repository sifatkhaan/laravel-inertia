<?php

namespace App\Console\Commands;

use App\Services\Fulfilment;
use Illuminate\Console\Command;

/** Cancels parcels an artist didn't confirm in time, and puts their pieces back on sale (step 3.5). */
class ExpireUnconfirmedShipments extends Command
{
    protected $signature = 'shipments:expire';

    protected $description = 'Cancel parcels the artist did not confirm in time';

    public function handle(Fulfilment $fulfilment): int
    {
        $this->info($fulfilment->expireUnconfirmed() . ' parcel(s) cancelled.');

        return self::SUCCESS;
    }
}
