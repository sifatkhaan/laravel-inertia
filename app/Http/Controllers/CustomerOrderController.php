<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Services\Fulfilment;
use App\Services\OnlinePayments;
use App\Services\OrderDesk;
use App\Services\ReturnDesk;
use Illuminate\Validation\Rule;
use App\Support\Bangladesh;
use App\Support\Seo;
use Illuminate\Http\Request;

/**
 * The customer's own orders (step 3.6): the list, a printable invoice and cancelling an order that hasn't
 * gone ahead yet. Every query starts from the signed-in user's orders, so nobody reaches someone else's.
 */
class CustomerOrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = $request->user()->orders()->latest('id')
            ->with(['items.variant.artwork.media', 'shipments:id,order_id,status'])
            ->paginate(10)
            ->through(fn (Order $o) => [
                'number' => $o->number,
                'placed_at' => $o->placed_at?->toIso8601String(),
                'status' => $o->status->value,
                'payment_status' => $o->payment_status->value,
                'grand_total' => (float) $o->grand_total,
                'count' => (int) $o->items->sum('quantity'),
                'parcels' => $o->shipments->pluck('status')->map->value->values(),
                'images' => $o->items->take(4)->map(fn ($i) => $i->variant?->artwork?->imageUrl('thumb'))->filter()->values(),
                'title' => $o->items->first()?->variant?->artwork?->translated('title') ?? $o->items->first()?->title,
            ]);

        return inertia('Account/Orders', ['orders' => $orders])
            ->withViewData('seo', Seo::make(['title' => __('My orders'), 'noindex' => true]));
    }

    /** A printable invoice; "Save as PDF" in the browser's print window makes the PDF. */
    public function invoice(Request $request, string $number)
    {
        $order = $request->user()->orders()->where('number', $number)
            ->with(['items.variant.artwork', 'items.shipment.artist', 'payments'])->firstOrFail();

        return response()->view('invoice', [
            'order' => $order,
            'address' => $order->shipping_address + ['district_name' => Bangladesh::districtName($order->shipping_address['district'] ?? null)],
            'customer' => $request->user(),
            'payment' => $order->payments->sortByDesc('id')->first(),
        ])->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'private, no-store');
    }

    /** The same invoice as a PDF file, made on the server. */
    public function invoicePdf(Request $request, string $number)
    {
        $order = $request->user()->orders()->where('number', $number)->firstOrFail();

        return response(\App\Services\Pdf::invoice($order, $request->user()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-' . $order->number . '.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function cancel(Request $request, string $number, OrderDesk $desk)
    {
        $order = $request->user()->orders()->where('number', $number)->firstOrFail();
        app(OnlinePayments::class)->checkBeforeCancel($order);
        $desk->cancelByCustomer($order, $request->user());

        return back()->with('success', __('Your order is cancelled.'));
    }

    /** The customer says a parcel arrived in good condition (step 3.8). */
    public function received(Request $request, string $number, int $shipment, Fulfilment $fulfilment)
    {
        $order = $request->user()->orders()->where('number', $number)->firstOrFail();
        $fulfilment->received($order->shipments()->findOrFail($shipment), $request->user());

        return back()->with('success', __('Thank you! We have noted that it arrived in good condition.'));
    }

    /** Asks to return one artwork of a delivered order (step 4.3), with photos and the number to refund to. */
    public function requestReturn(Request $request, string $number, int $item, ReturnDesk $desk)
    {
        $order = $request->user()->orders()->where('number', $number)->firstOrFail();
        $line = $order->items()->findOrFail($item);
        $data = $request->validate([
            'reason' => ['required', Rule::in(ReturnRequest::REASONS)],
            'details' => ['required', 'string', 'min:20', 'max:1000'],
            'refund_to_type' => ['required', Rule::in(['bkash', 'nagad'])],
            'refund_to_number' => ['required', 'string', 'regex:' . ReturnDesk::MOBILE],
            'photos' => ['required', 'array', 'min:1', 'max:' . ReturnDesk::MAX_PHOTOS],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'details.min' => __('Tell us a little more (at least 20 letters).'),
            'refund_to_number.regex' => __('Enter an 11-digit mobile number, like 01712345678.'),
            'photos.required' => __('Add at least one photo that shows the problem.'),
        ]);
        $desk->request($line, $request->user(), [
            'reason' => $data['reason'], 'details' => strip_tags($data['details']),
            'refund_to_type' => $data['refund_to_type'], 'refund_to_number' => $data['refund_to_number'],
        ], $data['photos']);

        return back()->with('success', __('Return asked for. Our team will look at it and email you within 2 working days.'));
    }

    /** Cash-on-delivery orders still waiting for our call, and online orders not paid yet: no money has moved. */
    public static function canCancel(Order $order): bool
    {
        return $order->status === OrderStatus::Pending && ($order->payment_method === 'cod'
            || (OnlinePayments::waiting($order) && !OnlinePayments::hasHeld($order)));
    }
}
