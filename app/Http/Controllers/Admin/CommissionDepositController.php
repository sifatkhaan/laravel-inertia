<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\CommissionRequest;
use App\Services\CommissionDesk;
use Illuminate\Http\Request;

/**
 * Advances for custom artworks: ones to check in the bKash/Nagad statement (`verify payments`), and ones to send
 * back (`manage payouts`). Password asked again; nobody acts on their own request.
 */
class CommissionDepositController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $row = fn (CommissionRequest $r) => [
            'id' => $r->id,
            'customer' => $r->user?->name,
            'artist' => $r->artist?->display_name,
            'price' => (float) $r->quote_price,
            'amount' => (float) $r->deposit_amount,
            'payment' => ($p = $r->payments->sortByDesc('id')->first()) ? [
                'method' => $p->gateway, 'transaction_id' => $p->transaction_id, 'sender' => $p->sender_number, 'at' => $p->created_at?->toIso8601String(),
            ] : null,
            'outcome' => $r->deposit_outcome,
            'reference' => $r->deposit_refund_reference,
            'settled_at' => $r->deposit_settled_at?->toIso8601String(),
            'own' => (int) $r->user_id === (int) $user->id || (int) $r->artist?->user_id === (int) $user->id,
        ];
        $with = ['user:id,name', 'artist:id,display_name,user_id', 'payments'];

        return inertia('Admin/CommissionDeposits', [
            'canCheck' => $user->can(Permission::VerifyPayments->value),
            'canRefund' => $user->can(Permission::ManagePayouts->value),
            'toCheck' => CommissionRequest::with($with)->where('status', CommissionRequest::DEPOSIT)
                ->whereHas('payments', fn ($q) => $q->where('status', PaymentStatus::Initiated->value))->oldest('id')->limit(100)->get()->map($row),
            'toRefund' => CommissionRequest::with($with)->where('deposit_outcome', CommissionRequest::DEPOSIT_REFUND_DUE)->oldest('id')->limit(100)->get()->map($row),
            'recent' => CommissionRequest::with($with)->whereIn('deposit_outcome', [CommissionRequest::DEPOSIT_REFUNDED, CommissionRequest::DEPOSIT_KEPT, CommissionRequest::DEPOSIT_APPLIED])
                ->latest('deposit_settled_at')->limit(30)->get()->map($row),
        ]);
    }

    public function verify(Request $request, CommissionRequest $commission, CommissionDesk $desk)
    {
        abort_unless($request->user()->can(Permission::VerifyPayments->value), 403);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:10000000']]);
        $desk->verifyDeposit($commission, $request->user(), (string) $data['amount']);

        return back()->with('success', __('Advance checked. The artist can start.'));
    }

    public function reject(Request $request, CommissionRequest $commission, CommissionDesk $desk)
    {
        abort_unless($request->user()->can(Permission::VerifyPayments->value), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $desk->rejectDeposit($commission, $request->user(), strip_tags($data['reason']));

        return back()->with('success', __('The customer was asked to check the advance.'));
    }

    public function refund(Request $request, CommissionRequest $commission, CommissionDesk $desk)
    {
        abort_unless($request->user()->can(Permission::ManagePayouts->value), 403);
        $request->merge(['reference' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('reference')))]);
        $data = $request->validate(['reference' => ['required', 'regex:/^[A-Z0-9]{8,20}$/']]);
        $desk->refundDeposit($commission, $request->user(), $data['reference']);

        return back()->with('success', __('Refund recorded. The customer was told.'));
    }
}
