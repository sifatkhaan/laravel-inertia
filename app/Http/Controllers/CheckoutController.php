<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\Order;
use App\Services\CartService;
use App\Services\Checkout;
use App\Services\GatewayUnavailable;
use App\Services\OnlinePayments;
use App\Services\OrderMail;
use App\Services\ReturnDesk;
use App\Services\SslCommerz;
use App\Support\Bangladesh;
use App\Support\Phone;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Checkout and the order page (step 3.3). Signed-in, verified customers only, so every order has an
 * account and an email behind it (fewer fake cash-on-delivery orders). The order page shows only the
 * customer's own orders.
 */
class CheckoutController extends Controller
{
    private const ADDRESS_KEY = 'checkout.address';

    private const COUPON_KEY = 'checkout.coupon';

    public function __construct(private CartService $carts)
    {
    }

    public function show(Request $request)
    {
        $user = $request->user();
        $cart = $this->carts->current($request);
        $addresses = $user->addresses()->orderByDesc('is_default')->latest('id')->get();

        if ($request->filled('address') && $addresses->contains('id', (int) $request->query('address'))) {
            $request->session()->put(self::ADDRESS_KEY, (int) $request->query('address'));
        }
        $chosen = $addresses->firstWhere('id', $request->session()->get(self::ADDRESS_KEY)) ?? $addresses->first();
        $summary = $this->carts->summary($cart, $chosen?->district);

        if ($summary['count'] === 0) {
            return redirect()->route('cart.index');
        }
        if ($summary['lines']->contains('available', false)) {
            return redirect()->route('cart.index')->withErrors(['cart' => __('Remove the unavailable artworks first.')]);
        }
        // A coupon typed earlier (step 5.3): shown with the totals; checked again when the order is placed.
        $coupon = null;
        if ($code = $request->session()->get(self::COUPON_KEY)) {
            try {
                $c = \App\Services\OrderCoupons::couponFor($code, $user, (float) $summary['subtotal']);
                $off = \App\Services\OrderCoupons::discount($c, (float) $summary['subtotal']);
                $coupon = ['code' => $c->code, 'discount' => $off];
                $summary['total'] = round($summary['total'] - $off, 2);
            } catch (\Illuminate\Validation\ValidationException $e) {
                $request->session()->forget(self::COUPON_KEY);
                $coupon = ['code' => $code, 'error' => $e->errors()['coupon'][0] ?? null];
            }
        }
        $codLimit = Checkout::codLimit();
        // An advance already paid for a custom piece in the cart comes off what is paid now.
        $deposit = \App\Services\CommissionDesk::depositsFor($user, $cart->items()->with('variant:id,artwork_id')->get()->pluck('variant.artwork_id')->filter()->all());

        return inertia('Checkout', [
            'coupon' => $coupon,
            'deposit' => $deposit,
            'cart' => $summary,
            'addresses' => $addresses->map(fn (Address $a) => $a->only('id', 'label', 'recipient_name', 'phone', 'district', 'upazila', 'area', 'address_line', 'postcode', 'is_default')
                + ['district_name' => Bangladesh::districtName($a->district), 'division_name' => Bangladesh::divisionName($a->division)])->values(),
            'addressId' => $chosen?->id,
            'numbers' => Checkout::paymentNumbers(),
            'online' => OnlinePayments::offeredFor($summary['total'] - $deposit) ? ['test' => SslCommerz::testMode(), 'minutes' => OnlinePayments::HOLD_MINUTES] : null,
            'codLimit' => $codLimit,
            'codAllowed' => ($codLimit === null || $summary['total'] - $deposit <= $codLimit) && $summary['cod_allowed'],
            'codValuable' => !$summary['cod_allowed'],
            'noteMax' => Checkout::NOTE_MAX,
        ])->withViewData('seo', Seo::make(['title' => __('Checkout'), 'noindex' => true]));
    }

    public function store(Request $request, Checkout $checkout, OnlinePayments $online)
    {
        $user = $request->user();
        $request->merge([
            'transaction_id' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('transaction_id'))) ?: null,
            'sender_number' => Phone::normalize($request->input('sender_number')) ?? $request->input('sender_number'),
        ]);
        $manual = fn () => in_array($request->input('method'), ['manual_bkash', 'manual_nagad'], true);
        $data = $request->validate([
            'address_id' => ['required', 'integer'],
            'method' => ['required', Rule::in(Checkout::METHODS)],
            'transaction_id' => [Rule::requiredIf($manual), 'nullable', 'regex:/^[A-Z0-9]{8,20}$/', Rule::unique('payments', 'transaction_id')],
            'sender_number' => [Rule::requiredIf($manual), 'nullable', 'regex:' . Phone::PATTERN],
            'note' => ['nullable', 'string', 'max:' . Checkout::NOTE_MAX],
            'expected_total' => ['required', 'numeric', 'min:0', 'max:100000000'],
        ], [
            'transaction_id.required' => __('Enter the Transaction ID from the payment message.'),
            'transaction_id.regex' => __('A Transaction ID has 8 to 20 letters and numbers, like 9BX4K2M7QA.'),
            'transaction_id.unique' => __('This Transaction ID has already been used.'),
            'sender_number.required' => __('Enter the number you sent the money from.'),
            'sender_number.regex' => __('Enter a Bangladeshi mobile number, like 01712345678.'),
        ]);
        $address = $user->addresses()->find($data['address_id']);
        if (!$address) {
            return back()->withErrors(['address_id' => __('Choose a delivery address.')]);
        }
        $cart = $this->carts->current($request);
        if (!$cart) {
            return redirect()->route('cart.index');
        }
        $order = $checkout->place($user, $cart, $address, $data + ['coupon' => $request->session()->get(self::COUPON_KEY)]);
        $request->session()->forget([self::ADDRESS_KEY, self::COUPON_KEY]);
        if ($order->payment_method === OnlinePayments::METHOD) {
            return $this->toGateway($order, $request, $online); // emails go out once it is paid
        }
        app(OrderMail::class)->placed($order);

        return redirect()->route('orders.show', $order->number)->with('placed', true);
    }

    /** Pays for an online order that isn't paid yet (step 6.2): the first try failed, was closed, or never opened. */
    public function pay(Request $request, string $number, OnlinePayments $online)
    {
        $order = $request->user()->orders()->where('number', $number)->where('payment_method', OnlinePayments::METHOD)->firstOrFail();

        return $this->toGateway($order, $request, $online);
    }

    private function toGateway(Order $order, Request $request, OnlinePayments $online)
    {
        $page = redirect()->route('orders.show', $order->number);
        try {
            $url = $online->start($order, $request->user());
        } catch (GatewayUnavailable) {
            return $page->withErrors(['pay' => __('The payment page could not be opened just now. Your order is kept; please try again in a minute.')]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $page->withErrors(['pay' => $e->validator->errors()->first()]);
        }

        return $url ? Inertia::location($url) : $page;
    }

    /** Puts a coupon on this checkout, if it can be used now (step 5.3). */
    public function applyCoupon(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40']]);
        $cart = $this->carts->current($request);
        $subtotal = (float) ($cart ? $this->carts->summary($cart, null)['subtotal'] : 0);
        $coupon = \App\Services\OrderCoupons::couponFor($data['code'], $request->user(), $subtotal);
        $request->session()->put(self::COUPON_KEY, $coupon->code);

        return back()->with('success', __('Coupon :code applied.', ['code' => $coupon->code]));
    }

    public function removeCoupon(Request $request)
    {
        $request->session()->forget(self::COUPON_KEY);

        return back();
    }

    public function order(Request $request, string $number)
    {
        $order = $request->user()->orders()->where('number', $number)
            ->with(['items.variant.artwork.media', 'items.returns.refunds', 'items.review', 'shipments.artist', 'shipments.statusHistory', 'payments'])->firstOrFail();
        $payment = $order->payments->sortByDesc('id')->first();
        $method = $order->payment_method;

        return inertia('OrderPlaced', [
            'order' => [
                'number' => $order->number,
                'placed_at' => $order->placed_at?->toIso8601String(),
                'status' => $order->status->value,
                'payment_status' => $order->payment_status->value,
                'payment_method' => $method,
                'subtotal' => (float) $order->subtotal,
                'gift_wrap_total' => (float) $order->gift_wrap_total,
                'discount_total' => (float) $order->discount_total,
                'coupon_code' => $order->coupon_id ? \App\Models\Coupon::whereKey($order->coupon_id)->value('code') : null,
                'shipping_total' => (float) $order->shipping_total,
                'insurance_total' => (float) $order->insurance_total,
                'grand_total' => (float) $order->grand_total,
                'deposit_total' => (float) $order->deposit_total,
                'transaction_id' => $payment?->transaction_id,
                'address' => $order->shipping_address + ['district_name' => Bangladesh::districtName($order->shipping_address['district'] ?? null)],
                'note' => $order->note,
                'parcels' => $order->shipments->map(fn ($s) => [
                    'id' => $s->id,
                    'artist' => $s->artist?->display_name,
                    'tier' => $s->delivery_tier,
                    'insurance' => (float) $s->insurance_fee,
                    'handover_at' => $s->handover_at?->toIso8601String(),
                    // Only the customer sees their own code, and only while the parcel is on its way.
                    'code' => in_array($s->status->value, ['picked_up', 'in_transit', 'out_for_delivery', 'delivery_failed'], true) ? $s->handover_code : null,
                    'can_confirm' => in_array($s->status->value, ['delivered', 'completed'], true) && !$s->customer_confirmed_at,
                    'confirmed_at' => $s->customer_confirmed_at?->toIso8601String(),
                    'status' => $s->status->value,
                    // When each step happened (no staff notes: those are for the team).
                    'steps' => $s->statusHistory->sortBy('id')->filter(fn ($h) => $h->from_status !== $h->to_status)->values()->map(fn ($h) => ['to' => $h->to_status, 'at' => $h->created_at?->toIso8601String()])->values(),
                    'courier' => $s->tracking_number ? $s->courier : null,
                    'tracking_number' => $s->tracking_number,
                    'charge' => (float) $s->shipping_fee + (float) $s->packaging_fee,
                    // Returns (step 4.3): until when, and each artwork's return if there is one.
                    'return_until' => in_array($s->status->value, ['delivered', 'completed'], true) ? ReturnDesk::windowEnds($s)?->toIso8601String() : null,
                    'items' => $order->items->where('shipment_id', $s->id)->map(fn ($i) => [
                        'id' => $i->id,
                        'can_return' => ReturnDesk::canReturn($i, $order, $s),
                        // Reviews (step 5.1): the buyer's own review and where it stands.
                        'can_review' => \App\Services\FeedbackDesk::canReview($i, $order, $s),
                        'review' => $i->review ? ['status' => $i->review->status, 'rating' => $i->review->rating, 'reason' => $i->review->hidden_reason] : null,
                        // Step 5.2: originals that arrived carry a Certificate of Authenticity.
                        'certificate' => ($c = \App\Services\Certificates::for($i)) && $c->isValid()
                            ? ['code' => $c->code, 'url' => route('orders.certificate', [$order->number, $i->id], false)] : null,
                        'return' => ($r = $i->returns->first()) ? [
                            'status' => $r->status->value,
                            'amount' => $r->refund_amount !== null ? (float) $r->refund_amount : null,
                            'needs_return' => $r->needs_return,
                            'note' => $r->decision_note,
                            'to' => $r->maskedRefundTo(),
                            'reference' => $r->refunds->last()?->gateway_refund_id,
                            'at' => $r->created_at?->toIso8601String(),
                        ] : null,
                        // The name in the page language while the artwork exists; the frozen copy otherwise.
                        'title' => $i->variant?->artwork
                            ? trim($i->variant->artwork->translated('title') . ($i->variant->label ? ' — ' . __($i->variant->label) : ''))
                            : $i->title,
                        'quantity' => $i->quantity,
                        'line_total' => (float) $i->line_total,
                        'image_url' => $i->variant?->artwork?->imageUrl('thumb'),
                    ])->values(),
                ])->values(),
            ],
            'canCancel' => CustomerOrderController::canCancel($order),
            // Paying online (step 6.2). "held": the money arrived and our team is looking at it.
            'online' => $method === OnlinePayments::METHOD ? [
                'can_pay' => OnlinePayments::canPay($order),
                'held' => OnlinePayments::hasHeld($order) && OnlinePayments::waiting($order),
                'until' => OnlinePayments::waiting($order) ? OnlinePayments::heldUntil($order)?->toIso8601String() : null,
                'tried' => $payment !== null && $payment->gateway === OnlinePayments::METHOD,
                'test' => (bool) ($payment?->gateway_payload['test'] ?? SslCommerz::testMode()),
            ] : null,
            'placed' => (bool) $request->session()->get('placed'),
            'number' => in_array($method, ['manual_bkash', 'manual_nagad'], true) ? Checkout::paymentNumbers()[$method] : null,
        ])->withViewData('seo', Seo::make(['title' => __('Order :number', ['number' => $order->number]), 'noindex' => true]));
    }
}
