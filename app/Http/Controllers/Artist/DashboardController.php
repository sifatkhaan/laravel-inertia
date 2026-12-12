<?php

namespace App\Http\Controllers\Artist;

use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Services\ArtistAgreement;
use App\Services\Commission;
use App\Services\Dashboard;
use App\Services\Ledger;
use App\Support\Bangladesh;
use Illuminate\Http\Request;

/**
 * The artist's own panel (step 1.6). Only approved artists reach it (the `artist` middleware).
 * Money and payout details are shown masked; nothing here can change them.
 */
class DashboardController extends Controller
{
    public function index(Request $request, Commission $commission, ArtistAgreement $agreement, Ledger $ledger, Dashboard $dashboard)
    {
        /** @var ArtistProfile $artist */
        $artist = $request->attributes->get('artistProfile');
        $artist->load('registration.coupon');
        $payout = $artist->payoutMethods()->where('is_default', true)->first();
        $fee = $artist->registration;
        $rate = $artist->effectiveCommissionRate();

        return inertia('ArtistPanel/Dashboard', [
            'artist' => [
                'name' => $artist->display_name,
                'slug' => $artist->slug,
                'photo' => $artist->publicPhotoUrl(),
                'place' => Bangladesh::districtName($artist->district),
                'approved_at' => $artist->reviewed_at?->toIso8601String(),
            ],
            'stats' => [
                'published' => Artwork::published()->where('artist_profile_id', $artist->id)->count(),
                'followers' => (int) $artist->followers_count,
                'rating' => (float) $artist->rating_avg,
                'ratings' => (int) $artist->rating_count,
            ],
            'commission' => [
                'rate' => $rate,
                'keep' => 100 - $rate,
                // Bands only ever lower the artist's own rate.
                'tiers' => array_map(fn ($tier) => ['above' => $tier['above'], 'rate' => min($tier['rate'], $rate)], Commission::tiers()),
                'max_per_item' => Commission::maxPerItem(),
                'examples' => $commission->examples($rate),
            ],
            'agreementCurrent' => $agreement->isAcceptedBy($artist),
            'lockMonths' => Commission::lockMonths(),
            // Same figures as the Earnings page (step 4.1).
            'balance' => (fn ($s) => ['available' => $s['available'], 'total' => max(0, $s['balance'])])($ledger->summary($artist)),
            'fee' => $fee ? [
                'status' => $fee->status->value,
                'amount_due' => (float) $fee->amount_due,
                'coupon' => $fee->coupon?->code,
            ] : null,
            'payout' => $payout ? [
                'type' => $payout->type,
                'bank_name' => $payout->bank_name,
                'masked_number' => $payout->maskedNumber(), // never the full number
                'verified' => $payout->verified_at !== null,
            ] : null,
            'identity_verified' => $artist->verification()->first()?->status === 'verified',
            'overview' => $dashboard->artist($artist, Dashboard::period($request->query('period'))),
        ]);
    }
}
