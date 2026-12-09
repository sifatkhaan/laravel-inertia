<?php

namespace App\Console\Commands;

use App\Services\Fulfilment;
use Illuminate\Console\Command;

/**
 * Hourly: reminds artists whose time to confirm a parcel runs out soon (step 3.7), and cancels parcels an
 * artist didn't confirm in time, putting their pieces back on sale (step 3.5).
 */
class ExpireUnconfirmedShipments extends Command
{
    protected $signature = 'shipments:expire';

    protected $description = 'Remind artists to confirm parcels, and cancel parcels not confirmed in time';

    public function handle(Fulfilment $fulfilment): int
    {
        $this->info($fulfilment->remindSoon() . ' reminder(s) sent.');
        $this->info($fulfilment->expireUnconfirmed() . ' parcel(s) cancelled.');

        return self::SUCCESS;
    }
}
