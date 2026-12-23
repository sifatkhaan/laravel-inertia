<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Notifications\ReturnUpdate;
use App\Services\ReturnDesk;
use Illuminate\Http\Request;

/**
 * Returns and refunds for the team (step 4.3). The whole page needs `manage orders` and a fresh password;
 * sending money back also needs `manage payouts`. Refund numbers are masked until asked for, and every look
 * is logged. Nobody handles a return on their own order.
 */
class ReturnController extends Controller
{
    public const TABS = ['open', 'cancelled', 'closed'];

    /** What we paid to bring an artwork back. */
    private const COURIER_COST = ['nullable', 'numeric', 'min:0', 'max:100000', 'decimal:0,2'];

    public function __construct(private ReturnDesk $desk) {}

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'open';
        $canRefund = $request->user()->can(Permission::ManagePayouts->value);

        $returns = $tab === 'cancelled' ? null : ReturnRequest::query()
            ->whereIn('status', $tab === 'open' ? ReturnStatus::open() : [ReturnStatus::Refunded->value, ReturnStatus::Rejected->value])
            ->with(['orderItem.order', 'orderItem.shipment', 'orderItem.artist', 'customer', 'refunds', 'media'])
            ->latest('id')->paginate(20)->withQueryString()
            ->through(fn (ReturnRequest $r) => [
                'id' => $r->id,
                'quote' => in_array($r->status, [ReturnStatus::Requested, ReturnStatus::Approved, ReturnStatus::Received], true) ? ReturnDesk::quote($r->orderItem) : null,
                'status' => $r->status->value,
                'reason' => $r->reason,
                'details' => $r->details,
                'title' => $r->orderItem->title,
                'line_total' => (float) $r->orderItem->line_total,
                'amount' => $r->refund_amount !== null ? (float) $r->refund_amount : null,
                'needs_return' => $r->needs_return,
                'courier_cost' => $r->return_courier_cost !== null ? (float) $r->return_courier_cost : null,
                'note' => $r->decision_note,
                'to' => $r->maskedRefundTo(),
                'reference' => $r->refunds->last()?->gateway_refund_id,
                'order' => ['id' => $r->orderItem->order_id, 'number' => $r->orderItem->order->number],
                'artist' => $r->orderItem->artist?->display_name,
                'customer' => $r->customer?->name,
                'delivered_at' => $r->orderItem->shipment?->delivered_at?->toIso8601String(),
                'photos' => $r->getMedia('photos')->map(fn ($m) => route('admin.returns.photo', [$r->id, $m->id]))->values(),
                'at' => $r->created_at?->toIso8601String(),
                'received_at' => $r->received_at?->toIso8601String(),
                'own' => (int) $r->orderItem->order->user_id === (int) $request->user()->id,
            ]);

        $cancelled = $tab !== 'cancelled' ? null : ReturnDesk::cancelledToRefund()
            ->with(['order.payments', 'artist'])->latest('id')->paginate(20)->withQueryString()
            ->through(function (Shipment $s) use ($request) {
                $payment = $s->order->payments->where('status', PaymentStatus::Success)->sortByDesc('id')->first();

                return [
                    'id' => $s->id,
                    'order' => ['id' => $s->order_id, 'number' => $s->order->number],
                    'artist' => $s->artist?->display_name,
                    'reason' => $s->cancel_reason,
                    'total' => ReturnDesk::parcelTotal($s),
                    'to' => $payment ? ReturnRequest::mask(ReturnDesk::walletOf($payment), $payment->sender_number) : null,
                    'paid_with' => $payment?->gateway,
                    'bank_id' => $payment?->gateway_payload['bank_tran_id'] ?? null,
                    'own' => (int) $s->order->user_id === (int) $request->user()->id,
                ];
            });

        return inertia('Admin/Returns/Index', [
            'tab' => $tab,
            'counts' => [
                'open' => ReturnRequest::whereIn('status', ReturnStatus::open())->count(),
                'cancelled' => ReturnDesk::cancelledToRefund()->count(),
            ],
            'canRefund' => $canRefund,
            'returns' => $returns,
            'cancelledParcels' => $cancelled,
            'reasons' => collect(ReturnRequest::REASONS)->mapWithKeys(fn ($r) => [$r => ReturnUpdate::reason($r)]),
        ]);
    }

    public function photo(int $return, int $media)
    {
        $file = ReturnRequest::findOrFail($return)->getMedia('photos')->firstWhere('id', $media);
        abort_unless($file, 404);

        return response()->file($file->getPath(), ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** The full refund number, for whoever is about to send the money. Logged; never cached. */
    public function number(Request $request, int $return)
    {
        $number = $this->desk->revealNumber(ReturnRequest::findOrFail($return), $request->user());

        return response()->json(['number' => $number])->header('Cache-Control', 'no-store, private');
    }

    public function parcelNumber(Request $request, int $shipment)
    {
        $number = $this->desk->revealNumber(Shipment::findOrFail($shipment), $request->user());

        return response()->json(['number' => $number])->header('Cache-Control', 'no-store, private');
    }

    public function approve(Request $request, int $return)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'decimal:0,2'],
            'needs_return' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->desk->approve(ReturnRequest::findOrFail($return), $request->user(), (float) $data['amount'], (bool) $data['needs_return'],
            filled($data['note'] ?? null) ? strip_tags($data['note']) : null);

        return back()->with('success', __('Return accepted. The customer and the artist have been emailed.'));
    }

    public function received(Request $request, int $return)
    {
        $data = $request->validate(['restock' => ['required', 'boolean'], 'courier_cost' => self::COURIER_COST]);
        $this->desk->received(ReturnRequest::findOrFail($return), $request->user(), (bool) $data['restock'],
            isset($data['courier_cost']) ? (float) $data['courier_cost'] : null);

        return back()->with('success', __('Marked as back with us. Now send the refund.'));
    }

    public function courierCost(Request $request, int $return)
    {
        $data = $request->validate(['courier_cost' => self::COURIER_COST]);
        $this->desk->courierCost(ReturnRequest::findOrFail($return), $request->user(), isset($data['courier_cost']) ? (float) $data['courier_cost'] : null);

        return back()->with('success', __('Courier cost saved.'));
    }

    public function reject(Request $request, int $return)
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']]);
        $this->desk->reject(ReturnRequest::findOrFail($return), $request->user(), strip_tags($data['note']));

        return back()->with('success', __('Return turned down. The customer and the artist have been emailed.'));
    }

    public function refund(Request $request, int $return)
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:50'],
            'amount' => ['nullable', 'numeric', 'min:1', 'decimal:0,2'],
        ]);
        $this->desk->refund(ReturnRequest::findOrFail($return), $request->user(), $data['reference'],
            isset($data['amount']) ? (float) $data['amount'] : null);

        return back()->with('success', __('Refund recorded. The customer and the artist have been emailed.'));
    }

    public function refundParcel(Request $request, int $shipment)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'decimal:0,2'],
            'reference' => ['required', 'string', 'max:50'],
        ]);
        $this->desk->refundCancelled(Shipment::findOrFail($shipment), $request->user(), (float) $data['amount'], $data['reference']);

        return back()->with('success', __('Refund recorded. The customer has been emailed.'));
    }
}
