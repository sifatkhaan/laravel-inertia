<?php

namespace App\Http\Controllers;

use App\Http\Resources\ArtworkResource;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\CartItem;
use App\Services\CartService;
use App\Support\Bangladesh;
use Illuminate\Http\Request;

/** The cart page and its buttons (step 3.1). Guests may use a cart; checkout will ask them to sign in. */
class CartController extends Controller
{
    private const RECENT = 8;

    public function __construct(private CartService $carts)
    {
    }

    public function index(Request $request)
    {
        [$destination, $addresses] = $this->destination($request);
        $summary = $this->carts->summary($this->carts->current($request), $destination['district'] ?? null);

        // Recently viewed, newest first, without what is already in the cart.
        $recentIds = array_reverse($request->session()->get(ArtworkController::RECENT_KEY, []));
        $recent = $recentIds ? Artwork::published()->with(ArtworkController::LIST_WITH)->whereIn('id', $recentIds)->get()
            ->sortBy(fn ($artwork) => array_search($artwork->id, $recentIds, true))
            ->reject(fn ($artwork) => $summary['lines']->contains(fn ($line) => $line['artwork']['url'] === $artwork->publicUrl(false)))
            ->take(self::RECENT)->values() : collect();

        return inertia('Cart', [
            'cart' => $summary,
            'recent' => ArtworkResource::collection($recent)->resolve(),
            'destination' => $destination,
            'addresses' => $addresses,
            'districts' => Bangladesh::options(),
        ])->withViewData('seo', \App\Support\Seo::make(['title' => __('Your cart'), 'noindex' => true]));
    }

    /**
     * Where the delivery charge is worked out for: a saved address of the visitor's own (?address=id), a district
     * picked on the page (?district=…), the last choice (kept in the session), or the default address.
     */
    private function destination(Request $request): array
    {
        $user = $request->user();
        $addresses = $user ? $user->addresses()->orderByDesc('is_default')->latest('id')
            ->get(['id', 'label', 'recipient_name', 'district', 'upazila', 'area', 'is_default'])
            ->map(fn ($a) => $a->only('id', 'label', 'recipient_name', 'district', 'upazila', 'area', 'is_default')
                + ['district_name' => Bangladesh::districtName($a->district)])->values() : collect();
        $districts = Bangladesh::districts();

        $choice = null;
        if ($request->filled('address') && ($address = $addresses->firstWhere('id', (int) $request->query('address')))) {
            $choice = ['address_id' => $address['id'], 'district' => $address['district']];
        } elseif (in_array($request->query('district'), $districts, true)) {
            $choice = ['address_id' => null, 'district' => $request->query('district')];
        }
        if ($choice) {
            $request->session()->put('cart.destination', $choice);
        } else {
            $saved = $request->session()->get('cart.destination');
            $savedOk = is_array($saved) && in_array($saved['district'] ?? null, $districts, true)
                && (empty($saved['address_id']) || $addresses->contains('id', $saved['address_id']));
            $default = $addresses->first();
            $choice = $savedOk ? $saved : ($default ? ['address_id' => $default['id'], 'district' => $default['district']] : null);
        }

        return [$choice, $addresses->all()];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:' . CartService::MAX_QUANTITY],
        ]);
        $variant = ArtworkVariant::with('artwork.artist')->find($data['variant_id']);
        $this->carts->add($this->carts->current($request, create: true), $variant ?? new ArtworkVariant(), $data['quantity'] ?? 1, $request->user());

        return back()->with('success', __('Added to your cart.'));
    }

    public function update(Request $request, int $item)
    {
        $data = $request->validate([
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:' . CartService::MAX_QUANTITY],
            'gift_wrap' => ['sometimes', 'boolean'],
        ]);
        $this->carts->update($this->line($request, $item), $data, $request->user());

        return back();
    }

    public function destroy(Request $request, int $item)
    {
        $this->line($request, $item)->delete();

        return back()->with('success', __('Removed from your cart.'));
    }

    /** A line of the visitor's own cart; anyone else's line is simply "not found". */
    private function line(Request $request, int $id): CartItem
    {
        $cart = $this->carts->current($request);
        abort_unless($cart, 404);

        return $cart->items()->with('variant.artwork.artist')->findOrFail($id);
    }
}
