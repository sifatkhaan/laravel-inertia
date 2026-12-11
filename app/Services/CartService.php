<?php

namespace App\Services;

use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Offer;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The shopping cart (step 3.1).
 *
 * A guest's cart is found through a random token kept in their server-side session (never in a cookie or
 * the page); when they sign in it is merged into their own cart. The cart keeps no prices: every total is
 * worked out again from the current price and stock, so a changed price or a sold piece shows up at once.
 * Stock is only reserved at checkout, never by putting something in a cart.
 */
class CartService
{
    public const MAX_LINES = 30;

    public const MAX_QUANTITY = 10;

    /** Guest carts untouched this long are removed (carts:prune). */
    public const GUEST_DAYS = 30;

    private const SESSION_KEY = 'cart_token';

    /** The visitor's cart; with $create a new one is made when there is none. */
    public function current(Request $request, bool $create = false): ?Cart
    {
        $user = $request->user();
        $token = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        if ($user) {
            $cart = $user->cart ?? ($create || $token ? Cart::create(['user_id' => $user->id]) : null);
            $user->setRelation('cart', $cart);
            if ($token) {
                $this->mergeGuestCart($token, $cart, $user);
                $request->session()->forget(self::SESSION_KEY);
            }

            return $cart;
        }

        if ($token && ($cart = Cart::whereNull('user_id')->where('session_id', $token)->first())) {
            return $cart;
        }
        if (!$create || !$request->hasSession()) {
            return null;
        }
        $token = Str::random(64);
        $request->session()->put(self::SESSION_KEY, $token);

        return Cart::create(['session_id' => $token]);
    }

    /** How many pieces are in the cart, for the header. */
    public function count(Request $request): int
    {
        return (int) ($this->current($request)?->items()->sum('quantity') ?? 0);
    }

    /** Puts a piece in the cart, or adds to the quantity already there (never past the stock). */
    public function add(Cart $cart, ArtworkVariant $variant, int $quantity, ?User $user): CartItem
    {
        $this->assertBuyable($variant, $user);

        return DB::transaction(function () use ($cart, $variant, $quantity) {
            // Lock the cart so two quick taps can't pass the line limit together.
            Cart::whereKey($cart->id)->lockForUpdate()->first();
            $item = $cart->items()->firstOrNew(['artwork_variant_id' => $variant->id]);
            if (!$item->exists && $cart->items()->count() >= self::MAX_LINES) {
                throw ValidationException::withMessages(['cart' => __('Your cart is full. Remove something first.')]);
            }
            if ($item->offer_id) {
                throw ValidationException::withMessages(['quantity' => __('This artwork is already in your cart at your offer price.')]);
            }
            $wanted = ($item->exists ? $item->quantity : 0) + $quantity;
            // A numbered print is sold one copy at a time, so each order gets its own number.
            if ($variant->edition_size && $wanted > 1) {
                throw ValidationException::withMessages(['quantity' => __('Numbered prints are sold one copy per order.')]);
            }
            if ($wanted > $variant->stock) {
                throw ValidationException::withMessages(['quantity' => $variant->stock <= ($item->quantity ?? 0)
                    ? __('All available copies are already in your cart.')
                    : __('Only :count left.', ['count' => $variant->stock])]);
            }
            $item->quantity = min($wanted, self::MAX_QUANTITY);
            $item->save();
            $cart->touch();

            return $item;
        });
    }

    public function update(CartItem $item, array $changes, ?User $user): void
    {
        if (isset($changes['quantity'])) {
            $variant = $item->variant;
            if ($item->offer_id && (int) $changes['quantity'] !== 1) {
                throw ValidationException::withMessages(['quantity' => __('An offer price is for one piece.')]);
            }
            $this->assertBuyable($variant, $user);
            if ($changes['quantity'] > $variant->stock) {
                throw ValidationException::withMessages(['quantity' => __('Only :count left.', ['count' => $variant->stock])]);
            }
        }
        $item->fill(array_intersect_key($changes, array_flip(['quantity', 'gift_wrap'])))->save();
        $item->cart->touch();
    }

    /**
     * Everything the cart page needs, priced now. Lines that can no longer be bought are kept but marked
     * (and not counted); a quantity above what is left is lowered to the stock.
     */
    public function summary(?Cart $cart, ?string $district = null): array
    {
        $items = $cart ? $cart->items()->with(['offer', 'variant.artwork' => fn ($q) => $q->with(['media', 'artist'])])->oldest('id')->get() : collect();
        $publishedIds = Artwork::publishedFor($cart?->user_id)->whereIn('id', $items->pluck('variant.artwork_id')->filter())->pluck('id')->all();
        $giftFee = (float) Setting::get('order.gift_wrap_fee', 0);

        $lines = $items->map(function (CartItem $item) use ($publishedIds, $cart) {
            $variant = $item->variant;
            $artwork = $variant?->artwork;
            $available = $artwork && in_array($artwork->id, $publishedIds, true) && $variant->is_active && $variant->stock > 0;
            $note = null;
            // An accepted price offer (step 3.9): one piece at the offered price, while the offer lasts.
            $offer = $item->offer;
            if ($item->offer_id && !($offer && (int) $offer->user_id === (int) $cart->user_id
                && (int) $offer->artwork_variant_id === (int) $item->artwork_variant_id && $offer->currentStatus() === Offer::ACCEPTED)) {
                $item->update(['offer_id' => null]);
                $offer = null;
                $note = 'offer_ended';
            }
            if (($offer || $variant?->edition_size) && $item->quantity !== 1) {
                $item->update(['quantity' => 1]);
            }
            $price = $offer ? $offer->agreedPrice() : $variant?->price;
            if ($available && $item->quantity > $variant->stock) {
                $item->update(['quantity' => $variant->stock]);
                $note = 'lowered';
            }

            return [
                'id' => $item->id,
                'available' => $available,
                'note' => $available ? $note : 'unavailable',
                'quantity' => $item->quantity,
                'max' => $available ? ($offer || $variant->edition_size ? 1 : min($variant->stock, self::MAX_QUANTITY)) : 0,
                'offer' => $offer ? ['amount' => $offer->agreedPrice(), 'list_price' => (float) $offer->list_price, 'expires_at' => $offer->expires_at->toIso8601String()] : null,
                'gift_wrap' => $item->gift_wrap,
                'price' => $price,
                'line_total' => $available ? round($price * $item->quantity, 2) : 0,
                'variant' => $variant?->label,
                'artwork' => $artwork ? [
                    'title' => $artwork->translated('title'),
                    'url' => $artwork->publicUrl(false),
                    'image_url' => $artwork->imageUrl('thumb'),
                    'artist' => $artwork->artist?->display_name,
                ] : null,
            ];
        })->values();

        $buyable = $lines->where('available', true);
        $subtotal = round($buyable->sum('line_total'), 2);
        $giftWrap = round($buyable->where('gift_wrap', true)->sum('quantity') * $giftFee, 2);

        // One parcel per artist (each artist sends their own work): total weight, and fragile if any piece is.
        $buyableIds = $buyable->pluck('id')->all();
        $defaultWeight = Shipping::defaultWeight();
        $parcels = $items->filter(fn (CartItem $item) => in_array($item->id, $buyableIds, true))
            ->groupBy(fn (CartItem $item) => $item->variant->artwork->artist_profile_id)
            ->map(fn ($group) => [
                'artist' => $group->first()->variant->artwork->artist?->display_name,
                'count' => (int) $group->sum('quantity'),
                'weight' => round($group->sum(fn (CartItem $i) => ((float) $i->variant->artwork->weight_kg ?: $defaultWeight) * $i->quantity), 2),
                'fragile' => $group->contains(fn (CartItem $i) => (bool) $i->variant->artwork->is_fragile),
                'value' => round($group->sum(fn (CartItem $i) => ($i->offer_id ? $i->offer->agreedPrice() : (float) $i->variant->price) * $i->quantity), 2),
            ])->values()->all();
        $delivery = $district && $parcels ? app(Shipping::class)->quote($parcels, $district) : null;

        return [
            'lines' => $lines,
            'count' => $buyable->sum('quantity'),
            'subtotal' => $subtotal,
            'gift_wrap_fee' => $giftFee,
            'gift_wrap_total' => $giftWrap,
            'parcels' => count($parcels),
            'delivery' => $delivery,
            'insurance' => $delivery['insurance'] ?? 0,
            // Valuable parcels can't be paid on delivery (step 3.8).
            'cod_allowed' => !collect($delivery['parcels'] ?? [])->contains(fn ($p) => $p['tier'] !== DeliveryTier::STANDARD),
            'total' => round($subtotal + $giftWrap + ($delivery['total'] ?? 0) + ($delivery['insurance'] ?? 0), 2),
        ];
    }

    /** Only published work that is on sale and in stock, and never an artist's own piece. */
    private function assertBuyable(?ArtworkVariant $variant, ?User $user): void
    {
        $artwork = $variant?->artwork;
        $published = $artwork && Artwork::publishedFor($user?->id)->whereKey($artwork->id)->exists();
        if (!$published || !$variant->is_active || $variant->stock < 1) {
            throw ValidationException::withMessages(['cart' => __('This artwork is not available any more.')]);
        }
        if ($user && $artwork->artist?->user_id === $user->id) {
            throw ValidationException::withMessages(['cart' => __('You can\'t buy your own artwork.')]);
        }
    }

    /** After sign-in the guest cart joins the account's cart; the guest cart is then removed. */
    private function mergeGuestCart(string $token, Cart $cart, User $user): void
    {
        $guest = Cart::whereNull('user_id')->where('session_id', $token)->with('items.variant.artwork.artist')->first();
        if (!$guest) {
            return;
        }
        DB::transaction(function () use ($guest, $cart, $user) {
            foreach ($guest->items as $item) {
                if ($item->variant?->artwork?->artist?->user_id === $user->id || $cart->items()->count() >= self::MAX_LINES) {
                    continue;
                }
                $line = $cart->items()->firstOrNew(['artwork_variant_id' => $item->artwork_variant_id]);
                $line->quantity = min(max($line->quantity ?? 0, $item->quantity), self::MAX_QUANTITY);
                $line->gift_wrap = $line->gift_wrap || $item->gift_wrap;
                $line->save();
            }
            $guest->delete();
            $cart->touch();
        });
    }
}
