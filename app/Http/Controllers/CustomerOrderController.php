<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Fulfilment;
use App\Services\OrderDesk;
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

    public function cancel(Request $request, string $number, OrderDesk $desk)
    {
        $order = $request->user()->orders()->where('number', $number)->firstOrFail();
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

    /** Only cash-on-delivery orders still waiting for our call: no money has moved, so nothing needs refunding. */
    public static function canCancel(Order $order): bool
    {
        return $order->status === OrderStatus::Pending && $order->payment_method === 'cod';
    }
}
