<?php

namespace App\Services;

use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Cart;
use App\Models\Offer;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\DealUpdate;
use App\Support\ContactMask;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Price offers (step 3.9, "Make an offer"): bargaining stays on the platform. A customer offers a price;
 * the artist has two days to accept or decline; an accepted offer can be bought once, at that price, by
 * that customer, within two days. Nothing is reserved: if someone else buys the piece first, it's gone.
 *
 * Instead of accepting or declining, the artist may answer once with a final price. The customer then accepts
 * it (and buys at that price) or declines it, and that ends the bargaining on that piece for that customer:
 * no further offers from them, no second final price from the artist. Offers are private to the two of them.
 */
class OfferDesk
{
    public const RESPOND_HOURS = 48;

    public const BUY_HOURS = 48;

    /** Offers one person may make on one piece in 30 days. */
    public const PER_PIECE = 3;

    /** The lowest offer, as a percentage of the price. */
    public static function minPercent(): int
    {
        return max(1, min(99, (int) Setting::get('offers.min_percent', 70)));
    }

    public static function minFor(float $price): int
    {
        return (int) ceil($price * self::minPercent() / 100);
    }

    public function make(User $customer, ArtworkVariant $variant, int $amount, ?string $note): Offer
    {
        $offer = DB::transaction(function () use ($customer, $variant, $amount, $note) {
            $v = ArtworkVariant::whereKey($variant->id)->lockForUpdate()->firstOrFail();
            $artwork = Artwork::published()->with('artist')->find($v->artwork_id);
            if (!$artwork || !$v->is_active || $v->stock < 1 || !$artwork->artist?->isApproved()) {
                throw ValidationException::withMessages(['amount' => __('This artwork is not available any more.')]);
            }
            if ((int) $artwork->artist->user_id === (int) $customer->id) {
                throw ValidationException::withMessages(['amount' => __('You can\'t buy your own artwork.')]);
            }
            $price = (float) $v->price;
            if ($amount < self::minFor($price) || $amount >= $price) {
                throw ValidationException::withMessages(['amount' => __('Offer between :min and :max.', [
                    'min' => number_format(self::minFor($price)), 'max' => number_format(ceil($price) - 1)])]);
            }
            $mine = Offer::where('user_id', $customer->id)->where('artwork_variant_id', $v->id);
            if ((clone $mine)->whereNotNull('countered_at')->exists()) {
                throw ValidationException::withMessages(['amount' => __('The artist has already given you a final price for this artwork, so you can\'t make another offer on it.')]);
            }
            if ((clone $mine)->whereIn('status', Offer::OPEN)->where('expires_at', '>', now())->exists()) {
                throw ValidationException::withMessages(['amount' => __('You already have an open offer on this artwork.')]);
            }
            if ((clone $mine)->where('created_at', '>', now()->subDays(30))->count() >= self::PER_PIECE) {
                throw ValidationException::withMessages(['amount' => __('You have made :count offers on this artwork this month. Please buy it at its price or try later.', ['count' => self::PER_PIECE])]);
            }
            $clean = filled($note) ? ContactMask::apply(trim($note)) : null;
            if ($clean['flagged'] ?? false) {
                User::whereKey($customer->id)->increment('contact_flags');
            }

            return Offer::create([
                'artwork_variant_id' => $v->id,
                'user_id' => $customer->id,
                'artist_profile_id' => $artwork->artist_profile_id,
                'list_price' => $price,
                'amount' => $amount,
                'status' => Offer::PENDING,
                'note' => $clean['text'] ?? null,
                'expires_at' => now()->addHours(self::RESPOND_HOURS),
            ]);
        });
        $offer->artist->user?->notify(new DealUpdate(DealUpdate::OFFER_NEW, $offer));

        return $offer;
    }

    public function accept(Offer $offer, User $artistUser): void
    {
        $this->answer($offer, $artistUser, function (Offer $o) {
            $v = ArtworkVariant::whereKey($o->artwork_variant_id)->lockForUpdate()->first();
            if (!$v || !$v->is_active || $v->stock < 1) {
                throw ValidationException::withMessages(['offer' => __('This artwork is not available any more.')]);
            }
            $o->update(['status' => Offer::ACCEPTED, 'responded_at' => now(), 'expires_at' => now()->addHours(self::BUY_HOURS)]);
        });
        $offer->user->notify(new DealUpdate(DealUpdate::OFFER_ACCEPTED, $offer));
    }

    public function reject(Offer $offer, User $artistUser, ?string $note): void
    {
        $this->answer($offer, $artistUser, function (Offer $o) use ($note, $artistUser) {
            $clean = filled($note) ? ContactMask::apply(trim($note)) : null;
            if ($clean['flagged'] ?? false) {
                User::whereKey($artistUser->id)->increment('contact_flags');
            }
            $o->update(['status' => Offer::REJECTED, 'responded_at' => now(), 'note' => $clean['text'] ?? null]);
        });
        $offer->user->notify(new DealUpdate(DealUpdate::OFFER_REJECTED, $offer));
    }

    /**
     * The artist's one final price, instead of accepting or declining. It must be above the customer's offer and
     * below the artwork's price. The customer has the usual two days to accept or decline it.
     */
    public function counter(Offer $offer, User $artistUser, int $amount, ?string $note): void
    {
        $this->answer($offer, $artistUser, function (Offer $o) use ($amount, $note, $artistUser) {
            $v = ArtworkVariant::whereKey($o->artwork_variant_id)->lockForUpdate()->first();
            if (!$v || !$v->is_active || $v->stock < 1) {
                throw ValidationException::withMessages(['offer' => __('This artwork is not available any more.')]);
            }
            $price = (float) $v->price;
            $lowest = (int) floor((float) $o->amount) + 1;
            if ($amount < $lowest || $amount >= $price) {
                throw ValidationException::withMessages(['counter_amount' => __('Your final price must be between :min and :max.', [
                    'min' => number_format($lowest), 'max' => number_format(ceil($price) - 1)])]);
            }
            $clean = filled($note) ? ContactMask::apply(trim($note)) : null;
            if ($clean['flagged'] ?? false) {
                User::whereKey($artistUser->id)->increment('contact_flags');
            }
            $o->update([
                'status' => Offer::COUNTERED, 'counter_amount' => $amount, 'countered_at' => now(), 'responded_at' => now(),
                'note' => $clean['text'] ?? null, 'expires_at' => now()->addHours(self::RESPOND_HOURS),
            ]);
        });
        $offer->user->notify(new DealUpdate(DealUpdate::OFFER_COUNTERED, $offer));
    }

    /** The customer takes the artist's final price: they can buy the piece at it for two days. */
    public function acceptCounter(Offer $offer, User $customer): void
    {
        $this->answerCounter($offer, $customer, function (Offer $o) {
            $v = ArtworkVariant::whereKey($o->artwork_variant_id)->lockForUpdate()->first();
            if (!$v || !$v->is_active || $v->stock < 1) {
                throw ValidationException::withMessages(['offer' => __('This artwork is not available any more.')]);
            }
            $o->update(['status' => Offer::ACCEPTED, 'expires_at' => now()->addHours(self::BUY_HOURS)]);
        });
        $offer->artist->user?->notify(new DealUpdate(DealUpdate::OFFER_COUNTER_ACCEPTED, $offer));
    }

    /** The customer turns down the artist's final price. This ends the bargaining on this piece. */
    public function declineCounter(Offer $offer, User $customer): void
    {
        $this->answerCounter($offer, $customer, fn (Offer $o) => $o->update(['status' => Offer::COUNTER_DECLINED]));
        $offer->artist->user?->notify(new DealUpdate(DealUpdate::OFFER_COUNTER_DECLINED, $offer));
    }

    public function withdraw(Offer $offer, User $customer): void
    {
        abort_unless((int) $offer->user_id === (int) $customer->id, 404);
        $updated = Offer::whereKey($offer->id)->whereIn('status', [Offer::PENDING, Offer::ACCEPTED])->update(['status' => Offer::WITHDRAWN]);
        if ($updated !== 1) {
            throw ValidationException::withMessages(['offer' => __('This offer has already moved on. Reload the page.')]);
        }
        DB::table('cart_items')->where('offer_id', $offer->id)->update(['offer_id' => null]);
        $offer->refresh();
    }

    /** Puts the piece in the customer's cart at the offered price. */
    public function addToCart(Offer $offer, User $customer, Cart $cart): void
    {
        abort_unless((int) $offer->user_id === (int) $customer->id && (int) $cart->user_id === (int) $customer->id, 404);
        if (!$offer->usableBy($customer)) {
            throw ValidationException::withMessages(['offer' => __('This offer has ended.')]);
        }
        DB::transaction(function () use ($offer, $cart) {
            Cart::whereKey($cart->id)->lockForUpdate()->first();
            $item = $cart->items()->firstOrNew(['artwork_variant_id' => $offer->artwork_variant_id]);
            if (!$item->exists && $cart->items()->count() >= CartService::MAX_LINES) {
                throw ValidationException::withMessages(['offer' => __('Your cart is full. Remove something first.')]);
            }
            $item->fill(['quantity' => 1, 'offer_id' => $offer->id])->save();
            $cart->touch();
        });
    }

    /** Marks offers past their time as expired (the scheduler runs it; pages also treat them as expired). */
    public static function expire(): int
    {
        return Offer::whereIn('status', Offer::OPEN)->where('expires_at', '<=', now())->update(['status' => Offer::EXPIRED]);
    }

    /** The piece is gone: its open offers end, and each customer hears. Call inside the change that took it off sale. */
    public static function closeFor(ArtworkVariant $variant): void
    {
        Offer::where('artwork_variant_id', $variant->id)->whereIn('status', Offer::OPEN)->where('expires_at', '>', now())->lockForUpdate()->with('user')->get()
            ->each(function (Offer $o) {
                $o->update(['status' => Offer::REJECTED]);
                $o->user?->notify(new DealUpdate(DealUpdate::OFFER_REJECTED, $o));
            });
    }

    private function answerCounter(Offer $offer, User $customer, callable $change): void
    {
        DB::transaction(function () use ($offer, $customer, $change) {
            $o = Offer::whereKey($offer->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $o->user_id === (int) $customer->id, 404);
            if ($o->currentStatus() !== Offer::COUNTERED) {
                throw ValidationException::withMessages(['offer' => __('This offer has already moved on. Reload the page.')]);
            }
            $change($o);
        });
        $offer->refresh();
    }

    private function answer(Offer $offer, User $artistUser, callable $change): void
    {
        DB::transaction(function () use ($offer, $artistUser, $change) {
            $o = Offer::whereKey($offer->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $o->artist?->user_id === (int) $artistUser->id, 404);
            if ($o->currentStatus() !== Offer::PENDING) {
                throw ValidationException::withMessages(['offer' => __('This offer has already moved on. Reload the page.')]);
            }
            $change($o);
        });
        $offer->refresh();
    }
}
