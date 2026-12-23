<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\Checkout;
use App\Services\DeliveryTier;
use App\Services\Fulfilment;
use App\Services\OnlinePayments;
use App\Services\OrderDesk;
use App\Support\Bangladesh;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Orders in the admin panel (step 3.4). The list and order page show customers' names, phones and addresses,
 * so they sit behind `manage orders` and a fresh password; marking a payment checked (or not found) also
 * needs `verify payments`.
 */
class OrderController extends Controller
{
    private const TABS = ['to_check', 'cod_new', 'processing', 'completed', 'cancelled', 'all'];

    public function index(Request $request)
    {
        $tab = in_array($request->input('tab'), self::TABS, true) ? $request->input('tab') : 'to_check';
        $search = trim((string) $request->input('q'));

        $orders = $this->tab(Order::query(), $tab)
            ->with(['user:id,name', 'payments' => fn ($q) => $q->latest('id')])
            ->withCount('shipments')
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $q->where(fn ($q) => $q->where('number', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like)
                    ->orWhereHas('payments', fn ($p) => $p->where('transaction_id', 'like', $like))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)));
            })
            // The waiting ones oldest first, so nobody waits too long; the rest newest first.
            ->when(in_array($tab, ['to_check', 'cod_new'], true), fn ($q) => $q->oldest('placed_at'), fn ($q) => $q->latest('placed_at'))
            ->paginate(25)->withQueryString()
            ->through(fn (Order $o) => [
                'id' => $o->id,
                'number' => $o->number,
                'customer' => $o->shipping_address['recipient_name'] ?? $o->user?->name,
                'phone' => $o->phone,
                'district' => Bangladesh::districtName($o->shipping_address['district'] ?? null),
                'placed_at' => $o->placed_at?->toIso8601String(),
                'status' => $o->status->value,
                'payment_status' => $o->payment_status->value,
                'payment_method' => $o->payment_method,
                'transaction_id' => $o->payments->first()?->transaction_id,
                'total' => (float) $o->grand_total,
                'parcels' => $o->shipments_count,
            ]);

        return inertia('Admin/Orders/Index', [
            'orders' => $orders,
            'filters' => ['tab' => $tab, 'q' => $search],
            'counts' => collect(self::TABS)->mapWithKeys(fn ($t) => [$t => $this->tab(Order::query(), $t)->count()]),
        ]);
    }

    public function show(Request $request, Order $order)
    {
        $order->load(['user:id,name,email,phone', 'items.variant.artwork.media', 'shipments.artist', 'payments.verifier:id,name']);
        $history = OrderStatusHistory::with('changedBy:id,name')
            ->where(fn ($q) => $q->where('statusable_type', Order::class)->where('statusable_id', $order->id))
            ->latest('id')->get()
            ->map(fn ($h) => ['to' => $h->to_status, 'note' => $h->note, 'by' => $h->changedBy?->name, 'at' => $h->created_at?->toIso8601String()]);
        $user = $request->user();

        return inertia('Admin/Orders/Show', [
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'placed_at' => $order->placed_at?->toIso8601String(),
                'status' => $order->status->value,
                'payment_status' => $order->payment_status->value,
                'payment_method' => $order->payment_method,
                'subtotal' => (float) $order->subtotal,
                'gift_wrap_total' => (float) $order->gift_wrap_total,
                'discount_total' => (float) $order->discount_total,
                'coupon_code' => $order->coupon_id ? \App\Models\Coupon::whereKey($order->coupon_id)->value('code') : null,
                'shipping_total' => (float) $order->shipping_total,
                'insurance_total' => (float) $order->insurance_total,
                'grand_total' => (float) $order->grand_total,
                'deposit_total' => (float) $order->deposit_total,
                'note' => $order->note,
                'customer' => ['name' => $order->user?->name, 'email' => $order->email, 'phone' => $order->user?->phone],
                'address' => $order->shipping_address + [
                    'district_name' => Bangladesh::districtName($order->shipping_address['district'] ?? null),
                    'division_name' => Bangladesh::divisionName($order->shipping_address['division'] ?? null),
                ],
                'payments' => $order->payments->sortByDesc('id')->values()->map(fn ($p) => [
                    'id' => $p->id,
                    'gateway' => $p->gateway,
                    // Online payments: how it was paid and the number to look for in the SSLCommerz panel.
                    'issue' => $p->status === \App\Enums\PaymentStatus::Review ? ($p->gateway_payload['issue'] ?? null) : null,
                    'arrived' => $p->gateway_payload['amount'] ?? null,
                    'via' => $p->gateway_payload['card_type'] ?? null,
                    'bank_id' => $p->gateway_payload['bank_tran_id'] ?? null,
                    'fee' => isset($p->gateway_payload['store_amount'], $p->gateway_payload['amount']) ? round((float) $p->gateway_payload['amount'] - (float) $p->gateway_payload['store_amount'], 2) : null,
                    'test' => (bool) ($p->gateway_payload['test'] ?? false),
                    'transaction_id' => $p->transaction_id,
                    'sender_number' => $p->sender_number,
                    'amount' => (float) $p->amount,
                    'status' => $p->status->value,
                    'verified_by' => $p->verifier?->name,
                    'verified_at' => $p->verified_at?->toIso8601String(),
                ]),
                'shipments' => $order->shipments->map(fn ($s) => [
                    'id' => $s->id,
                    'courier' => $s->courier,
                    'tracking_number' => $s->tracking_number,
                    'consignment_id' => $s->consignment_id,
                    'declared_value' => (float) $s->declared_value,
                    'cancel_reason' => $s->cancel_reason,
                    'photos' => $s->getMedia('packing')->map(fn ($m) => route('admin.orders.photo', [$order->id, $s->id, $m->id])),
                    'condition_photos' => $s->getMedia('condition')->map(fn ($m) => route('admin.orders.photo', [$order->id, $s->id, $m->id])),
                    'tier' => $s->delivery_tier,
                    'insurance_fee' => (float) $s->insurance_fee,
                    'insurance_reference' => $s->insurance_reference,
                    'handover_at' => $s->handover_at?->toIso8601String(),
                    // The team never sees the code itself, only whether one is waiting and how many wrong tries.
                    'code_waiting' => filled($s->handover_code),
                    'code_tries_left' => max(0, Fulfilment::CODE_TRIES - $s->handover_attempts),
                    'handover_verified_at' => $s->handover_verified_at?->toIso8601String(),
                    'customer_confirmed_at' => $s->customer_confirmed_at?->toIso8601String(),
                    'artist' => $s->artist?->display_name,
                    'artist_id' => $s->artist_profile_id,
                    'status' => $s->status->value,
                    'shipping_fee' => (float) $s->shipping_fee,
                    'packaging_fee' => (float) $s->packaging_fee,
                    'is_fragile' => $s->is_fragile,
                    'confirm_by' => $s->confirm_by?->toIso8601String(),
                    'items' => $order->items->where('shipment_id', $s->id)->values()->map(fn ($i) => [
                        'title' => $i->variant?->artwork
                            ? trim($i->variant->artwork->translated('title') . ($i->variant->label ? ' — ' . __($i->variant->label) : ''))
                            : $i->title,
                        'url' => $i->variant?->artwork?->publicUrl(false),
                        'image_url' => $i->variant?->artwork?->imageUrl('thumb'),
                        'quantity' => $i->quantity,
                        'unit_price' => (float) $i->unit_price,
                        'line_total' => (float) $i->line_total,
                        'gift_wrap' => (float) $i->gift_wrap_fee > 0,
                        'commission_amount' => (float) $i->commission_amount,
                        'artist_earning' => (float) $i->artist_earning,
                    ]),
                ]),
                'history' => $history,
            ],
            'demoNumbers' => collect(Checkout::paymentNumbers())->filter(fn ($n) => $n['demo'])->keys(),
            'ownOrder' => $order->user_id === $user->id,
            'canVerify' => $user->can(\App\Enums\Permission::VerifyPayments->value),
        ]);
    }

    public function verify(Request $request, Order $order, OrderDesk $desk)
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0', 'max:100000000']]);
        $desk->verifyPayment($order, $request->user(), (string) $data['amount']);

        return back()->with('success', __('Payment marked as received. The order goes ahead.'));
    }

    public function reject(Request $request, Order $order, OrderDesk $desk)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $desk->rejectPayment($order, $request->user(), $data['reason']);

        return back()->with('success', __('Payment marked as not found. The order is cancelled and the artworks are on sale again.'));
    }

    public function acceptHeld(Request $request, Order $order, OrderDesk $desk)
    {
        $desk->acceptHeld($order, $request->user());

        return back()->with('success', __('Payment accepted. The order goes ahead.'));
    }

    public function refuseHeld(Request $request, Order $order, OrderDesk $desk)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $desk->refuseHeld($order, $request->user(), $data['reason']);

        return back()->with('success', __('Payment refused and the order cancelled. Now send the money back from “Returns and refunds”.'));
    }

    public function heldSentBack(Request $request, Order $order, OrderDesk $desk)
    {
        $data = $request->validate(['payment' => ['required', 'integer'], 'reference' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{4,60}$/']],
            ['reference.regex' => __('Enter the transaction ID: letters, digits and dashes.')]);
        $desk->heldSentBack($order, $request->user(), (int) $data['payment'], strtoupper($data['reference']));

        return back()->with('success', __('Saved: the extra payment was sent back.'));
    }

    public function confirm(Request $request, Order $order, OrderDesk $desk)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $desk->confirmCod($order, $request->user(), $data['note'] ?? null);

        return back()->with('success', __('Order confirmed.'));
    }

    public function cancel(Request $request, Order $order, OrderDesk $desk)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        app(OnlinePayments::class)->checkBeforeCancel($order);
        $desk->cancel($order, $request->user(), $data['reason']);

        return back()->with('success', __('Order cancelled. The artworks are on sale again.'));
    }

    public function delivered(Request $request, Order $order, int $shipment, Fulfilment $fulfilment)
    {
        $parcel = $order->shipments()->findOrFail($shipment);
        $code = DeliveryTier::needsCode($parcel->delivery_tier) ? $request->validate(['code' => ['required', 'string']])['code'] : null;
        $fulfilment->delivered($parcel, $request->user(), $code);

        return back()->with('success', __('Parcel marked as delivered.'));
    }

    public function newCode(Request $request, Order $order, int $shipment, Fulfilment $fulfilment)
    {
        $fulfilment->newCode($order->shipments()->findOrFail($shipment), $request->user());

        return back()->with('success', __('A new handover code was emailed to the customer.'));
    }

    public function insurance(Request $request, Order $order, int $shipment)
    {
        $parcel = $order->shipments()->findOrFail($shipment);
        abort_if($parcel->delivery_tier === DeliveryTier::STANDARD, 404);
        $data = $request->validate(['insurance_reference' => ['required', 'string', 'regex:#^[A-Za-z0-9/-]{3,100}$#']],
            ['insurance_reference.regex' => __('A policy number has letters, numbers, dashes or slashes.')]);
        $parcel->update(['insurance_reference' => strtoupper($data['insurance_reference'])]);

        return back()->with('success', __('Insurance policy number saved.'));
    }

    public function failed(Request $request, Order $order, int $shipment, Fulfilment $fulfilment)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $fulfilment->failed($order->shipments()->findOrFail($shipment), $request->user(), $data['reason']);

        return back()->with('success', __('Parcel marked as not delivered.'));
    }

    public function photo(Order $order, int $shipment, int $media)
    {
        $parcel = $order->shipments()->findOrFail($shipment);
        $file = $parcel->getMedia('packing')->merge($parcel->getMedia('condition'))->firstWhere('id', $media);
        abort_unless($file, 404);

        return response()->file($file->getPath(), ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function tab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'to_check' => $query->paymentToCheck(),
            'cod_new' => $query->where('status', OrderStatus::Pending->value)->where('payment_method', 'cod'),
            'processing' => $query->where('status', OrderStatus::Processing->value),
            'completed' => $query->where('status', OrderStatus::Completed->value),
            'cancelled' => $query->where('status', OrderStatus::Cancelled->value),
            default => $query,
        };
    }
}
