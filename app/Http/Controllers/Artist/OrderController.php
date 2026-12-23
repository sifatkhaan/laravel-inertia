<?php

namespace App\Http\Controllers\Artist;

use App\Enums\ShipmentStatus;
use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\Shipment;
use App\Services\DeliveryTier;
use App\Services\Fulfilment;
use App\Support\Bangladesh;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The artist's orders (step 3.5): one parcel per order, with the steps confirm → pack (photos) → send
 * (courier and tracking number). Every query is limited to this artist's own parcels of orders that are going
 * ahead. The customer's name, phone and address are only shown once the artist has confirmed the parcel,
 * and are hidden again once it is delivered or cancelled.
 */
class OrderController extends Controller
{
    private const TABS = [
        'to_confirm' => [ShipmentStatus::Pending],
        'to_pack' => [ShipmentStatus::Confirmed],
        'to_send' => [ShipmentStatus::Packed],
        'on_the_way' => [ShipmentStatus::PickedUp, ShipmentStatus::InTransit, ShipmentStatus::OutForDelivery, ShipmentStatus::DeliveryFailed],
        'delivered' => [ShipmentStatus::Delivered, ShipmentStatus::Completed],
        'cancelled' => [ShipmentStatus::Cancelled],
    ];

    public function __construct(private Fulfilment $fulfilment)
    {
    }

    public function index(Request $request)
    {
        $artist = $this->artist($request);
        $tab = array_key_exists($request->input('tab'), self::TABS) ? $request->input('tab') : 'to_confirm';
        $statuses = fn ($t) => array_map(fn ($s) => $s->value, self::TABS[$t]);

        $parcels = Fulfilment::visibleTo($artist->id)->whereIn('status', $statuses($tab))
            ->with(['order:id,number,placed_at,shipping_address', 'items.variant.artwork.media'])
            ->when(in_array($tab, ['to_confirm', 'to_pack', 'to_send'], true), fn ($q) => $q->oldest('id'), fn ($q) => $q->latest('id'))
            ->paginate(20)->withQueryString()
            ->through(fn (Shipment $s) => [
                'id' => $s->id,
                'number' => $s->order->number,
                'placed_at' => $s->order->placed_at?->toIso8601String(),
                'status' => $s->status->value,
                'district' => Bangladesh::districtName($s->order->shipping_address['district'] ?? null),
                'confirm_by' => $s->status === ShipmentStatus::Pending ? $s->confirm_by?->toIso8601String() : null,
                'count' => (int) $s->items->sum('quantity'),
                'earning' => (float) $s->items->sum('artist_earning'),
                'image_url' => $s->items->first()?->variant?->artwork?->imageUrl('thumb'),
                'title' => $s->items->first()?->variant?->artwork?->translated('title') ?? $s->items->first()?->title,
            ]);

        return inertia('ArtistPanel/Orders/Index', [
            'parcels' => $parcels,
            'tab' => $tab,
            'counts' => collect(self::TABS)->map(fn ($v, $t) => Fulfilment::visibleTo($artist->id)->whereIn('status', $statuses($t))->count()),
        ]);
    }

    public function show(Request $request, int $shipment)
    {
        $s = $this->parcel($request, $shipment);
        $s->load(['order', 'items.variant.artwork.media', 'items.returns', 'statusHistory']);
        $address = $s->order->shipping_address;
        $showAddress = self::showsAddress($s);

        return inertia('ArtistPanel/Orders/Show', [
            'parcel' => [
                'id' => $s->id,
                'number' => $s->order->number,
                'placed_at' => $s->order->placed_at?->toIso8601String(),
                'status' => $s->status->value,
                'confirm_by' => $s->confirm_by?->toIso8601String(),
                'is_fragile' => $s->is_fragile,
                'tier' => $s->delivery_tier,
                'handover_at' => $s->handover_at?->toIso8601String(),
                'courier' => $s->courier,
                'tracking_number' => $s->tracking_number,
                'consignment_id' => $s->consignment_id,
                'declared_value' => (float) $s->declared_value,
                'cod' => $s->order->payment_method === 'cod',
                // The courier collects this parcel's share.
                'cod_amount' => $s->codAmount(),
                'note' => $s->order->note,
                'cancel_reason' => $s->cancel_reason,
                'district' => Bangladesh::districtName($address['district'] ?? null),
                'address' => $showAddress ? $address + ['district_name' => Bangladesh::districtName($address['district'] ?? null)] : null,
                'items' => $s->items->map(fn ($i) => [
                    'title' => $i->variant?->artwork ? trim($i->variant->artwork->translated('title') . ($i->variant->label ? ' — ' . __($i->variant->label) : '')) : $i->title,
                    'image_url' => $i->variant?->artwork?->imageUrl('thumb'),
                    'quantity' => $i->quantity,
                    'gift_wrap' => (float) $i->gift_wrap_fee > 0,
                    'line_total' => (float) $i->line_total,
                    'commission_amount' => (float) $i->commission_amount,
                    'artist_earning' => (float) $i->artist_earning,
                    // A return on this artwork (step 4.3): its status and reason only, never the buyer's refund number.
                    'return' => ($r = $i->returns->first()) ? ['status' => $r->status->value, 'reason' => $r->reason, 'amount' => $r->refund_amount !== null ? (float) $r->refund_amount : null] : null,
                ]),
                'value' => (float) $s->items->sum('line_total'),
                'earning' => (float) $s->items->sum('artist_earning'),
                'photos' => $s->getMedia('packing')->map(fn (Media $m) => route('artist.orders.photo', [$s->id, $m->id])),
                'condition_photos' => $s->getMedia('condition')->map(fn (Media $m) => route('artist.orders.photo', [$s->id, $m->id])),
                'history' => $s->statusHistory->sortByDesc('id')->filter(fn ($h) => $h->from_status !== $h->to_status)->values()->map(fn ($h) => ['to' => $h->to_status, 'at' => $h->created_at?->toIso8601String()]),
            ],
            'suggestedCourier' => Fulfilment::suggestedCourier($s),
            'maxPhotos' => Fulfilment::MAX_PHOTOS,
            'conditionPhotos' => ['min' => Fulfilment::MIN_CONDITION_PHOTOS, 'max' => Fulfilment::MAX_CONDITION_PHOTOS],
            'securedMin' => DeliveryTier::securedMin(),
        ]);
    }

    /** Confirmed and not yet delivered: only then the artist needs the customer's name, phone and address. */
    private static function showsAddress(Shipment $s): bool
    {
        return in_array($s->status, [ShipmentStatus::Confirmed, ShipmentStatus::Packed, ShipmentStatus::PickedUp,
            ShipmentStatus::InTransit, ShipmentStatus::OutForDelivery, ShipmentStatus::DeliveryFailed], true);
    }

    /** Label and packing list to print. */
    public function slip(Request $request, int $shipment)
    {
        $s = $this->parcel($request, $shipment);
        abort_unless(self::showsAddress($s), 404);

        return response(\App\Services\Pdf::packingSlip($s), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="packing-slip-' . $s->order->number . '.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function confirm(Request $request, int $shipment)
    {
        $this->fulfilment->confirm($this->parcel($request, $shipment), $request->user());

        return back()->with('success', __('Confirmed. Pack it carefully and add photos of the packed parcel.'));
    }

    public function decline(Request $request, int $shipment)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->fulfilment->decline($this->parcel($request, $shipment), $request->user(), $data['reason']);

        return redirect()->route('artist.orders.index')->with('success', __('The order is cancelled and your artwork is on sale again.'));
    }

    public function pack(Request $request, int $shipment)
    {
        $parcel = $this->parcel($request, $shipment);
        $data = $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:' . Fulfilment::MAX_PHOTOS],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'declared_value' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'condition_photos' => ['nullable', 'array', 'max:' . Fulfilment::MAX_CONDITION_PHOTOS],
            'condition_photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], ['photos.required' => __('Add at least one photo of the packed parcel.')]);
        $this->fulfilment->pack($parcel, $request->user(), $data['photos'], (float) $data['declared_value'], $data['condition_photos'] ?? []);

        return back()->with('success', __('Packed. Hand it to the courier, then enter the tracking number.'));
    }

    public function ship(Request $request, int $shipment)
    {
        $parcel = $this->parcel($request, $shipment);
        $data = $request->validate([
            'courier' => ['required', Rule::in([...Fulfilment::COURIERS, ...DeliveryTier::HAND_CARRIERS])],
            'tracking_number' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{4,40}$/'],
            'consignment_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{3,60}$/'],
            'handover_at' => ['nullable', 'date', 'before:+30 days'],
        ], ['tracking_number.regex' => __('A tracking number has 4 to 40 letters, numbers or dashes.')]);
        $this->fulfilment->ship($parcel, $request->user(), $data['courier'], isset($data['tracking_number']) ? strtoupper($data['tracking_number']) : null,
            $data['consignment_id'] ?? null, isset($data['handover_at']) ? Carbon::parse($data['handover_at']) : null);

        return back()->with('success', __('Sent. The customer can follow the parcel with the tracking number.'));
    }

    /** A white-glove parcel the artist hands over in person: they enter the customer's code. */
    public function handover(Request $request, int $shipment)
    {
        $parcel = $this->parcel($request, $shipment);
        abort_unless($parcel->delivery_tier === DeliveryTier::WHITE_GLOVE && $parcel->courier === 'artist', 403);
        $data = $request->validate(['code' => ['required', 'string']]);
        $this->fulfilment->delivered($parcel, $request->user(), $data['code']);

        return back()->with('success', __('Handed over. Thank you!'));
    }

    public function photo(Request $request, int $shipment, int $media)
    {
        $parcel = $this->parcel($request, $shipment);
        $file = $parcel->getMedia('packing')->merge($parcel->getMedia('condition'))->firstWhere('id', $media);
        abort_unless($file, 404);

        return response()->file($file->getPath(), ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function artist(Request $request): ArtistProfile
    {
        return $request->attributes->get('artistProfile');
    }

    private function parcel(Request $request, int $id): Shipment
    {
        return Fulfilment::visibleTo($this->artist($request)->id)->whereKey($id)->firstOrFail();
    }
}
