<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\Payout;
use App\Services\PayoutDesk;
use Illuminate\Http\Request;

/**
 * Sending artists their money (step 4.2). The whole page sits behind the payouts permission and a fresh
 * password. The full account number is fetched one at a time, only for an open request, and each look is logged.
 */
class PayoutController extends Controller
{
    public const TABS = ['open', 'paid', 'closed'];

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'open';
        $statuses = match ($tab) {
            'open' => PayoutStatus::open(),
            'paid' => [PayoutStatus::Paid->value],
            default => [PayoutStatus::Rejected->value, PayoutStatus::Cancelled->value],
        };
        $payouts = Payout::whereIn('status', $statuses)->with(['artist:id,display_name', 'method', 'processor:id,name'])
            ->orderBy($tab === 'open' ? 'id' : 'updated_at', $tab === 'open' ? 'asc' : 'desc')->paginate(30)->withQueryString();

        return inertia('Admin/Payouts/Index', [
            'tab' => $tab,
            'open' => Payout::whereIn('status', [PayoutStatus::Requested->value, PayoutStatus::Processing->value])->count(),
            'me' => $request->user()->id,
            'payouts' => $payouts->through(fn (Payout $p) => [
                'id' => $p->id,
                'amount' => (float) $p->amount,
                'status' => $p->status->value,
                'artist' => ['id' => $p->artist_profile_id, 'name' => $p->artist?->display_name],
                'account' => $p->method ? [
                    'type' => $p->method->type, 'name' => $p->method->account_name, 'number' => $p->method->maskedNumber(),
                    'bank' => $p->method->bank_name, 'branch' => $p->method->branch_name, 'routing' => $p->method->routing_number,
                    'checked' => (bool) $p->method->verified_at,
                ] : null,
                'reference' => $p->external_reference,
                'note' => $p->note,
                'by' => $p->processor ? ['id' => $p->processor->id, 'name' => $p->processor->name] : null,
                'automatic' => $p->automatic,
                'release_at' => $p->status === PayoutStatus::Scheduled ? $p->release_at?->toIso8601String() : null,
                'at' => $p->created_at->toIso8601String(),
                'done_at' => $p->processed_at?->toIso8601String(),
            ]),
        ]);
    }

    /** The full number, as JSON, never cached. */
    public function number(Request $request, Payout $payout, PayoutDesk $desk)
    {
        return response()->json(['number' => $desk->revealNumber($payout, $request->user())])
            ->header('Cache-Control', 'no-store, private');
    }

    public function start(Request $request, Payout $payout, PayoutDesk $desk)
    {
        $desk->start($payout, $request->user());

        return back()->with('success', __('You are sending this one.'));
    }

    public function paid(Request $request, Payout $payout, PayoutDesk $desk)
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:50']]);
        $desk->paid($payout, $request->user(), $data['reference']);

        return back()->with('success', __('Marked as sent. The artist has been emailed.'));
    }

    public function reject(Request $request, Payout $payout, PayoutDesk $desk)
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:300']]);
        $desk->reject($payout, $request->user(), trim($data['note']));

        return back()->with('success', __('Not sent. The money is back in the artist’s balance.'));
    }
}
