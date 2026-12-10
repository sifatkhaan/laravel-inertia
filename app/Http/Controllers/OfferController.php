<?php

namespace App\Http\Controllers;

use App\Models\ArtworkVariant;
use App\Models\Offer;
use App\Notifications\DealUpdate;
use App\Services\CartService;
use App\Services\OfferDesk;
use App\Support\Seo;
use Illuminate\Http\Request;

/** Price offers (step 3.9): the customer's list (/offers) and the artist's (/artist/offers). */
class OfferController extends Controller
{
    public function __construct(private OfferDesk $desk) {}

    public function index(Request $request)
    {
        $offers = Offer::where('user_id', $request->user()->id)->with(['variant.artwork.media', 'artist'])->latest('id')->paginate(20);

        return inertia('Account/Offers', ['offers' => $offers->through(fn (Offer $o) => $this->row($o, false))])
            ->withViewData('seo', Seo::make(['title' => __('My offers'), 'noindex' => true]));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $this->desk->make($request->user(), ArtworkVariant::findOrFail($data['variant_id']), (int) $data['amount'], $data['note'] ?? null);

        return back()->with('success', __('Offer sent. The artist has two days to answer; we will email you.'));
    }

    public function withdraw(Request $request, Offer $offer)
    {
        $this->desk->withdraw($offer, $request->user());

        return back()->with('success', __('Offer withdrawn.'));
    }

    public function cart(Request $request, Offer $offer, CartService $carts)
    {
        abort_unless((int) $offer->user_id === (int) $request->user()->id, 404);
        $this->desk->addToCart($offer, $request->user(), $carts->current($request, true));

        return redirect('/cart')->with('success', __('Added to your cart at your offer price.'));
    }

    public function artistIndex(Request $request)
    {
        $artistId = $request->attributes->get('artistProfile')->id;
        $offers = Offer::where('artist_profile_id', $artistId)->with(['variant.artwork.media', 'user:id,name'])
            ->orderByRaw("CASE WHEN status = 'pending' AND expires_at > ? THEN 0 ELSE 1 END", [now()])->latest('id')->paginate(20);

        return inertia('ArtistPanel/Offers', [
            'offers' => $offers->through(fn (Offer $o) => $this->row($o, true)),
            'minPercent' => OfferDesk::minPercent(),
        ]);
    }

    public function accept(Request $request, Offer $offer)
    {
        $this->desk->accept($offer, $request->user());

        return back()->with('success', __('Offer accepted. The customer has two days to buy it at this price.'));
    }

    public function reject(Request $request, Offer $offer)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        $this->desk->reject($offer, $request->user(), $data['note'] ?? null);

        return back()->with('success', __('Offer declined.'));
    }

    /** The artist's one final price. */
    public function counter(Request $request, Offer $offer)
    {
        $data = $request->validate([
            'counter_amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $this->desk->counter($offer, $request->user(), (int) $data['counter_amount'], $data['note'] ?? null);

        return back()->with('success', __('Final price sent. The customer has two days to accept or decline it. You can\'t send another price for this piece.'));
    }

    public function acceptCounter(Request $request, Offer $offer)
    {
        $this->desk->acceptCounter($offer, $request->user());

        return back()->with('success', __('You accepted the artist\'s final price. Buy it within two days.'));
    }

    public function declineCounter(Request $request, Offer $offer)
    {
        $this->desk->declineCounter($offer, $request->user());

        return back()->with('success', __('You declined the final price. You can still buy the artwork at its price.'));
    }

    private function row(Offer $o, bool $forArtist): array
    {
        $artwork = $o->variant?->artwork;

        return [
            'id' => $o->id,
            'status' => $o->currentStatus(),
            'amount' => (float) $o->amount,
            'counter_amount' => $o->counter_amount !== null ? (float) $o->counter_amount : null,
            'agreed' => $o->agreedPrice(),
            'list_price' => (float) $o->list_price,
            'note' => $o->note,
            'expires_at' => $o->expires_at->toIso8601String(),
            'created_at' => $o->created_at->toIso8601String(),
            'artwork' => $artwork ? [
                'title' => $artwork->translated('title') . ($o->variant->label && $o->variant->type !== 'original' ? ' — ' . __($o->variant->label) : ''),
                'url' => $artwork->publicUrl(false),
                'image_url' => $artwork->imageUrl('thumb'),
            ] : null,
            'who' => $forArtist ? DealUpdate::shortName($o->user?->name) : $o->artist?->display_name,
        ];
    }
}
