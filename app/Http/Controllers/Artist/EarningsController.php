<?php

namespace App\Http\Controllers\Artist;

use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Models\Payout;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\PayoutDesk;
use Illuminate\Http\Request;

/**
 * The artist's own money (step 4.1) and withdrawals (step 4.2). Every query starts from this artist, so nobody
 * reaches another artist's money. The payout account is only ever shown masked.
 */
class EarningsController extends Controller
{
    /** The artist's own sales or ledger lines for a date range, as CSV (step 5.4). */
    public function export(Request $request, Reports $reports, string $kind)
    {
        abort_unless(in_array($kind, ['sales', 'ledger'], true), 404);
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        [$from, $to, $start, $end] = Reports::range($request->query('from'), $request->query('to'));
        /** @var ArtistProfile $artist */
        $artist = $request->attributes->get('artistProfile');

        activity('security')->performedOn($artist)->causedBy($request->user())->event('report-exported')
            ->withProperties(['report' => $kind, 'from' => $start, 'to' => $end, 'ip' => $request->ip()])
            ->log('Report downloaded');

        return $kind === 'sales' ? $reports->salesCsv($from, $to, $artist->id) : $reports->ledgerCsv($from, $to, $artist->id);
    }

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
            'automatic' => (bool) $artist->auto_payout,
            'confirmHours' => PayoutDesk::CONFIRM_HOURS,
            'reportFrom' => now(Reports::TZ)->startOfMonth()->format('Y-m-d'),
            'reportTo' => now(Reports::TZ)->format('Y-m-d'),
            'maxDays' => Reports::MAX_DAYS,
            'account' => $method ? ['type' => $method->type, 'number' => $method->maskedNumber(), 'name' => $method->account_name, 'checked' => (bool) $method->verified_at] : null,
            'payouts' => Payout::where('artist_profile_id', $artist->id)->with('method')->latest('id')->limit(10)->get()->map(fn (Payout $p) => [
                'id' => $p->id,
                'amount' => (float) $p->amount,
                'status' => $p->status->value,
                'reference' => $p->status === PayoutStatus::Paid ? $p->external_reference : null,
                'note' => $p->status === PayoutStatus::Rejected ? $p->note : null,
                'automatic' => $p->automatic,
                'release_at' => $p->status === PayoutStatus::Scheduled ? $p->release_at?->toIso8601String() : null,
                'account' => $p->method ? strtoupper($p->method->type) . ' ' . $p->method->maskedNumber() : null,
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

    public function confirm(Request $request, int $payout, PayoutDesk $desk)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $desk->confirm($this->own($request, $payout), $request->user(), $data['code']);

        return back()->with('success', __('Confirmed. We will send it and email you the transaction ID.'));
    }

    public function stop(Request $request, int $payout, PayoutDesk $desk)
    {
        $desk->stopAutomatic($this->own($request, $payout), $request->user());

        return back()->with('success', __('Stopped. The money is back in your balance and automatic withdrawals are off. To use a different account, contact us: it is checked before any money is sent to it.'));
    }

    /** Turn automatic withdrawals on or off. */
    public function automatic(Request $request)
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $artist = $request->attributes->get('artistProfile');
        $artist->forceFill(['auto_payout' => $data['on']])->save();

        return back()->with('success', $data['on'] ? __('Automatic withdrawals are on.') : __('Automatic withdrawals are off. You can still ask for a withdrawal yourself.'));
    }

    private function own(Request $request, int $payout): Payout
    {
        return Payout::where('artist_profile_id', $request->attributes->get('artistProfile')->id)->findOrFail($payout);
    }

    public function cancel(Request $request, int $payout, PayoutDesk $desk)
    {
        $artist = $request->attributes->get('artistProfile');
        $desk->cancel(Payout::where('artist_profile_id', $artist->id)->findOrFail($payout), $request->user());

        return back()->with('success', __('Withdrawal cancelled. The money is back in your balance.'));
    }
}
