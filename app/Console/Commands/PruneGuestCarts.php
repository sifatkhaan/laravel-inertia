<?php

namespace App\Console\Commands;

use App\Models\Cart;
use App\Services\CartService;
use Illuminate\Console\Command;

/** Removes guest carts nobody has touched for a month (step 3.1). Signed-in people's carts stay. */
class PruneGuestCarts extends Command
{
    protected $signature = 'carts:prune';

    protected $description = 'Delete guest carts untouched for ' . CartService::GUEST_DAYS . ' days';

    public function handle(): int
    {
        $count = Cart::whereNull('user_id')->where('updated_at', '<', now()->subDays(CartService::GUEST_DAYS))->delete();
        $this->info("Removed {$count} old guest carts.");

        return self::SUCCESS;
    }
}
