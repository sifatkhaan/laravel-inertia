<?php

namespace App\Http\Controllers\Artist;

use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Models\Payout;
use App\Services\Ledger;
use App\Services\PayoutDesk;
use Illuminate\Http\Request;

/**
 * The artist's own money (step 4.1) and withdrawals (step 4.2). Every query starts from this artist, so nobody
 * reaches another artist's money. The payout account is only ever shown masked.
 */
class EarningsController extends Controller
{
    public function index(Request $request, Ledger $ledger)
    {
        /** @var ArtistProfile $artist */
        $artist = $request->attributes->get('artistProfile');
        $method = $artist->payoutMethods()->where('is_default', true)->first();

        return inertia('ArtistPanel/Earnings', [
            'summary' => $ledger->summary($artist),
            'holdDays' => Ledger::holdDays(),
            'rate' => $artist->effectiveCommissionRate(),
            'minimum' => PayoutDesk::minimum(),
            'account' => $method ? ['type' => $method->type, 'number' => $method->maskedNumber(), 'name' => $method->account_name, 'checked' => (bool) $method->verified_at] : null,
            'payouts' => Payout::where('artist_profile_id', $artist->id)->latest('id')->limit(10)->get()->map(fn (Payout $p) => [
                'id' => $p->id,
                'amount' => (float) $p->amount,
                'status' => $p->status->value,
                'reference' => $p->status === PayoutStatus::Paid ? $p->external_reference : null,
                'note' => $p->status === PayoutStatus::Rejected ? $p->note : null,
                'at' => $p->created_at->toIso8601String(),
                'done_at' => $p->processed_at?->toIso8601String(),
            ]),
            'rows' => ArtistTransaction::where('artist_profile_id', $artist->id)->latest('id')->paginate(25)
                ->through(fn (ArtistTransaction $t) => Ledger::row($t)),
        ]);
    }

    public function withdraw(Request $request, PayoutDesk $desk)
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:100000000', 'decimal:0,2']]);
        $desk->request($request->attributes->get('artistProfile'), $request->user(), (float) $data['amount']);

        return back()->with('success', __('Withdrawal requested. We will send it and email you the transaction ID.'));
    }

    public function cancel(Request $request, int $payout, PayoutDesk $desk)
    {
        $artist = $request->attributes->get('artistProfile');
        $desk->cancel(Payout::where('artist_profile_id', $artist->id)->findOrFail($payout), $request->user());

        return back()->with('success', __('Withdrawal cancelled. The money is back in your balance.'));
    }
}
