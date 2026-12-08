<?php

namespace App\Services;

use App\Mail\SaleNotification;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The old one-click "sell" flow, now on artwork variants. It is replaced by
 * the real cart and checkout in Phase 3.
 */
class QuickSaleService
{
    /** @return bool false when there is not enough stock */
    public function sell(Artwork $artwork, int $quantity): bool
    {
        $variant = DB::transaction(function () use ($artwork, $quantity) {
            // Lock the variant row so two buyers can't oversell the same piece.
            $variant = ArtworkVariant::whereKey($artwork->mainVariant?->id)->lockForUpdate()->first();
            if (!$variant || !$variant->isInStock($quantity)) {
                return null;
            }

            $variant->decrement('stock', $quantity);
            $artwork->increment('sold_count', $quantity);

            return $variant;
        });

        if (!$variant) {
            return false;
        }

        $this->notifyArtist($artwork, $quantity);

        return true;
    }

    private function notifyArtist(Artwork $artwork, int $quantity): void
    {
        $email = $artwork->artist?->user?->email;
        if (!$email || str_ends_with($email, '.invalid')) {
            return;
        }

        // A mail failure must not fail the sale itself.
        try {
            Mail::to($email)->send(new SaleNotification($artwork, $quantity));
        } catch (Throwable $e) {
            Log::error('Sale notification mail failed', ['artwork_id' => $artwork->id, 'error' => $e->getMessage()]);
        }
    }
}
