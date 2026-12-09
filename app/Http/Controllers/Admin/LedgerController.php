<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Services\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Artists' money for the team (step 4.1): every artist's balance, what is held, what can be withdrawn, and the
 * platform's commission. Lines are never changed; a correction is a new adjustment line with a reason.
 */
class LedgerController extends Controller
{
    public function index(Request $request)
    {
        $totals = ArtistTransaction::query()->selectRaw('artist_profile_id, sum(amount) as balance,
            sum(case when available_at > ? then amount else 0 end) as held,
            sum(case when type = ? then -amount else 0 end) as commission,
            sum(case when type = ? then amount else 0 end) as sales', [now(), TransactionType::Commission->value, TransactionType::Sale->value])
            ->groupBy('artist_profile_id');

        $artists = ArtistProfile::query()->joinSub($totals, 't', 't.artist_profile_id', '=', 'artist_profiles.id')
            ->select('artist_profiles.id', 'artist_profiles.display_name', 't.balance', 't.held', 't.commission', 't.sales')
            ->orderByDesc('t.balance')->paginate(30)->withQueryString();

        $commission = fn ($from = null) => round(abs((float) ArtistTransaction::where('type', TransactionType::Commission->value)
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))->sum('amount')), 2);

        return inertia('Admin/Ledger/Index', [
            'platform' => [
                'commission_month' => $commission(now()->startOfMonth()),
                'commission_total' => $commission(),
                'owed' => round((float) ArtistTransaction::sum('amount'), 2),
                'held' => round((float) ArtistTransaction::where('available_at', '>', now())->sum('amount'), 2),
            ],
            'artists' => $artists->through(fn ($a) => [
                'id' => $a->id,
                'name' => $a->display_name,
                'sales' => round((float) $a->sales, 2),
                'commission' => round((float) $a->commission, 2),
                'balance' => round((float) $a->balance, 2),
                'held' => round((float) $a->held, 2),
                'available' => max(0, round((float) $a->balance - (float) $a->held, 2)),
            ]),
        ]);
    }

    public function show(ArtistProfile $artist, Ledger $ledger)
    {
        return inertia('Admin/Ledger/Show', [
            'artist' => ['id' => $artist->id, 'name' => $artist->display_name, 'rate' => $artist->effectiveCommissionRate()],
            'summary' => $ledger->summary($artist),
            'maxAdjustment' => Ledger::MAX_ADJUSTMENT,
            'rows' => ArtistTransaction::where('artist_profile_id', $artist->id)->with('creator:id,name')->latest('id')->paginate(30)
                ->through(fn (ArtistTransaction $t) => Ledger::row($t, true)),
        ]);
    }

    public function adjust(Request $request, ArtistProfile $artist, Ledger $ledger)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'between:-' . Ledger::MAX_ADJUSTMENT . ',' . Ledger::MAX_ADJUSTMENT, 'decimal:0,2'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);
        $ledger->adjust($artist, (float) $data['amount'], trim($data['reason']), $request->user());

        return back()->with('success', __('Adjustment added to the ledger.'));
    }
}
