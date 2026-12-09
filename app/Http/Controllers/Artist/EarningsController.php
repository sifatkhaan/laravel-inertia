<?php

namespace App\Http\Controllers\Artist;

use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Services\Ledger;
use Illuminate\Http\Request;

/** The artist's own money (step 4.1): what each sale brought in, the commission, and what can be withdrawn. Read only. */
class EarningsController extends Controller
{
    public function index(Request $request, Ledger $ledger)
    {
        /** @var ArtistProfile $artist */
        $artist = $request->attributes->get('artistProfile');

        return inertia('ArtistPanel/Earnings', [
            'summary' => $ledger->summary($artist),
            'holdDays' => Ledger::holdDays(),
            'rate' => $artist->effectiveCommissionRate(),
            'rows' => ArtistTransaction::where('artist_profile_id', $artist->id)->latest('id')->paginate(25)
                ->through(fn (ArtistTransaction $t) => Ledger::row($t)),
        ]);
    }
}
