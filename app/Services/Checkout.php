<?php

namespace App\Services;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Models\Address;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Cart;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a cart into an order (step 3.3). Cash on delivery, or bKash/Nagad sent by hand to the shop's number
 * with the Transaction ID typed in (an admin checks it against the statement before the order goes ahead).
 *
 * Everything is worked out again here, inside one database transaction, with the cart and every variant
 * locked: prices, stock, delivery and commission come from the database, never from the browser. The
 * browser only sends the total it showed, so a price that changed in between stops the order instead of
 * charging something the customer didn't see. Stock is taken at this moment, so two people can't buy the
 * same original.
 */
class Checkout
{
    public const METHODS = ['cod', 'manual_bkash', 'manual_nagad', OnlinePayments::METHOD];

    /** Shown until an admin enters the real numbers. 010 is not a mobile prefix in Bangladesh, so no money can reach it. */
    public const DEMO_NUMBER = '01000000000';

    public const NOTE_MAX = 500;

    public function __construct(private Shipping $shipping, private Commission $commission)
    {
    }

    /** bKash and Nagad numbers to send money to; `demo` while the real ones are not set. */
    public static function paymentNumbers(): array
    {
        $numbers = [];
        foreach (['manual_bkash' => 'payment.manual_bkash_number', 'manual_nagad' => 'payment.manual_nagad_number'] as $method => $key) {
            $number = Setting::get($key);
            $real = is_string($number) && Phone::isValid($number);
            $numbers[$method] = ['number' => $real ? $number : self::DEMO_NUMBER, 'demo' => !$real];
        }

        return $numbers;
    }

    public static function codLimit(): ?float
    {
        $limit = Setting::get('order.cod_max_amount');

        return is_numeric($limit) ? (float) $limit : null;
    }

    /**
     * @param  array{method: string, transaction_id?: ?string, sender_number?: ?string, note?: ?string, coupon?: ?string, expected_total: float|string}  $input
     */
    public function place(User $user, Cart $cart, Address $address, array $input): Order
    {
        abort_unless($address->user_id === $user->id && $cart->user_id === $user->id, 403);
        $zone = Shipping::zoneFor($address->district);
        if (!$zone) {
            throw ValidationException::withMessages(['address_id' => __('Choose a delivery address.')]);
        }

        return DB::transaction(function () use ($user, $cart, $address, $input, $zone) {
            Cart::whereKey($cart->id)->lockForUpdate()->first();
            $items = $cart->items()->oldest('id')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => __('Your cart is empty.')]);
            }

            $variants = ArtworkVariant::whereIn('id', $items->pluck('artwork_variant_id'))->lockForUpdate()->get()->keyBy('id');
            $artworks = Artwork::publishedFor($user->id)->with('artist')->whereIn('id', $variants->pluck('artwork_id'))->get()->keyBy('id');
            $giftFee = (float) Setting::get('order.gift_wrap_fee', 0);
            $defaultWeight = Shipping::defaultWeight();

            $lines = [];
            foreach ($items as $item) {
                $variant = $variants->get($item->artwork_variant_id);
                $artwork = $variant ? $artworks->get($variant->artwork_id) : null;
                if (!$artwork || !$variant->is_active || $variant->stock < 1 || !$artwork->artist?->isApproved()) {
                    throw ValidationException::withMessages(['cart' => __('Something in your cart is no longer available. Please check your cart.')]);
                }
                if ($variant->edition_size && $item->quantity > 1) {
                    throw ValidationException::withMessages(['cart' => __('Numbered prints are sold one copy per order.')]);
                }
                if ($item->quantity > $variant->stock) {
                    throw ValidationException::withMessages(['cart' => __('Only :count left of “:title”. Please check your cart.', ['count' => $variant->stock, 'title' => $artwork->title])]);
                }
                if ($artwork->artist->user_id === $user->id) {
                    throw ValidationException::withMessages(['cart' => __('You can\'t buy your own artwork.')]);
                }
                // An accepted price offer (step 3.9): bought at the offered price, once, by the person it was made for.
                $price = (float) $variant->price;
                $offer = null;
                if ($item->offer_id) {
                    $offer = Offer::whereKey($item->offer_id)->lockForUpdate()->first();
                    if (!$offer || !$offer->usableBy($user) || (int) $offer->artwork_variant_id !== (int) $variant->id || (int) $item->quantity !== 1) {
                        throw ValidationException::withMessages(['cart' => __('A price offer in your cart has ended. Please check your cart.')]);
                    }
                    $price = $offer->agreedPrice();
                }
                $lines[] = compact('item', 'variant', 'artwork', 'price', 'offer');
            }

            // One shipment per artist, priced like the cart shows it.
            $groups = collect($lines)->groupBy(fn ($l) => $l['artwork']->artist_profile_id);
            $parcels = $groups->map(function ($group) use ($zone, $defaultWeight) {
                $weight = $group->sum(fn ($l) => ((float) $l['artwork']->weight_kg ?: $defaultWeight) * $l['item']->quantity);
                $fragile = $group->contains(fn ($l) => (bool) $l['artwork']->is_fragile);

                $value = round($group->sum(fn ($l) => $l['price'] * $l['item']->quantity), 2);
                $tier = DeliveryTier::for($value);

                return ['fragile' => $fragile, 'tier' => $tier, 'insurance' => DeliveryTier::insurance($value, $tier)]
                    + $this->shipping->parcel($zone, round($weight, 2), $fragile);
            });

            $subtotal = round(collect($lines)->sum(fn ($l) => $l['price'] * $l['item']->quantity), 2);
            $giftWrap = round(collect($lines)->filter(fn ($l) => $l['item']->gift_wrap)->sum(fn ($l) => $l['item']->quantity) * $giftFee, 2);
            $shippingTotal = round($parcels->sum('total'), 2);
            $insuranceTotal = round($parcels->sum('insurance'), 2);
            // A customer coupon (step 5.3) comes off the artworks only; checked again here with the coupon row locked.
            $coupon = filled($input['coupon'] ?? null) ? OrderCoupons::couponFor((string) $input['coupon'], $user, $subtotal, lock: true) : null;
            $discount = $coupon ? OrderCoupons::discount($coupon, $subtotal) : 0.0;
            $grand = round($subtotal + $giftWrap + $shippingTotal + $insuranceTotal - $discount, 2);

            if (abs($grand - (float) $input['expected_total']) > 0.009) {
                throw ValidationException::withMessages(['total' => __('The total has changed (a price, stock or delivery charge changed). Please check it and place the order again.')]);
            }
            // Advances already paid for custom pieces in this cart come off what is paid now.
            $depositDue = CommissionDesk::depositsFor($user, collect($lines)->map(fn ($l) => $l['artwork']->id)->all());
            $toPay = round($grand - $depositDue, 2);
            $method = $input['method'];
            if ($method === 'cod' && $parcels->contains(fn ($p) => $p['tier'] !== DeliveryTier::STANDARD)) {
                throw ValidationException::withMessages(['method' => __('Valuable artworks are sent with secured delivery, so they cannot be paid on delivery. Please pay with bKash or Nagad.')]);
            }
            if ($method === 'cod' && ($limit = self::codLimit()) !== null && $toPay > $limit) {
                throw ValidationException::withMessages(['method' => __('Cash on delivery is for orders up to :amount. Please pay with bKash or Nagad.', ['amount' => number_format($limit)])]);
            }

            $online = $method === OnlinePayments::METHOD;
            if ($online && !OnlinePayments::offeredFor($toPay)) {
                throw ValidationException::withMessages(['method' => SslCommerz::available()
                    ? __('Online payment is for :min to :max. Please choose another way to pay.', ['min' => \App\Support\LocalNumber::taka(SslCommerz::MIN), 'max' => \App\Support\LocalNumber::taka(SslCommerz::MAX)])
                    : __('Online payment is not available right now. Please choose another way to pay.')]);
            }
            // The cart row is locked above, so two orders at once are counted one after the other.
            if ($online && $user->orders()->where('payment_method', $method)->where('status', OrderStatus::Pending->value)->count() >= OnlinePayments::MAX_OPEN) {
                throw ValidationException::withMessages(['method' => __('You have unpaid orders already. Pay for them or cancel them first, from “My orders”.')]);
            }

            $order = Order::create([
                'number' => 'NEW-' . bin2hex(random_bytes(8)),
                'user_id' => $user->id,
                'email' => $user->email,
                'phone' => $address->phone,
                'status' => OrderStatus::Pending,
                'payment_status' => $method === 'cod' ? OrderPaymentStatus::CodPending : OrderPaymentStatus::Unpaid,
                'payment_method' => $method,
                'subtotal' => $subtotal,
                'coupon_id' => $coupon?->id,
                'discount_total' => $discount,
                'gift_wrap_total' => $giftWrap,
                'shipping_total' => $shippingTotal,
                'insurance_total' => $insuranceTotal,
                'grand_total' => $grand,
                'shipping_address' => $address->toSnapshot() + ['zone' => $zone],
                'note' => $input['note'] ?? null,
                'placed_at' => now(),
            ]);
            $order->forceFill(['number' => sprintf('ART-%s-%05d', now()->format('ym'), $order->id)])->save();
            if ($coupon) {
                OrderCoupons::redeem($coupon, $order, $user, $discount);
            }
            if ($depositDue > 0) {
                $applied = CommissionDesk::applyDeposits($order, $user, collect($lines)->map(fn ($l) => $l['artwork']->id)->all());
                if (abs($applied - $depositDue) > 0.009) {
                    throw ValidationException::withMessages(['total' => __('The total has changed (a price, stock or delivery charge changed). Please check it and place the order again.')]);
                }
                $order->forceFill(['deposit_total' => $applied])->save();
            }

            $confirmHours = (int) Setting::get('order.confirm_hours', 48);
            foreach ($groups as $artistId => $group) {
                $parcel = $parcels[$artistId];
                $shipment = $order->shipments()->create([
                    'artist_profile_id' => $artistId,
                    'status' => ShipmentStatus::Pending,
                    'declared_value' => round($group->sum(fn ($l) => $l['price'] * $l['item']->quantity), 2),
                    'is_fragile' => $parcel['fragile'],
                    'packaging_fee' => $parcel['fragile_surcharge'],
                    'shipping_fee' => $parcel['fee'],
                    'delivery_tier' => $parcel['tier'],
                    'insurance_fee' => $parcel['insurance'],
                    'confirm_by' => now()->addHours($confirmHours),
                ]);
                foreach ($group as $l) {
                    $qty = $l['item']->quantity;
                    $cut = $this->commission->forSale($l['artwork']->artist, $l['price']);
                    $lineTotal = round($l['price'] * $qty, 2);
                    $commission = round((float) $cut['commission'] * $qty, 2);
                    $edition = $l['variant']->edition_size ? Editions::nextNumber($l['variant']) : null;
                    $order->items()->create([
                        'shipment_id' => $shipment->id,
                        'artwork_variant_id' => $l['variant']->id,
                        'offer_id' => $l['offer']?->id,
                        'artist_profile_id' => $artistId,
                        'title' => mb_substr(trim($l['artwork']->title . ($l['variant']->label ? ' — ' . $l['variant']->label : '')
                            . ($edition ? " ({$edition}/{$l['variant']->edition_size})" : '')), 0, 255),
                        'edition_number' => $edition,
                        'unit_price' => $l['price'],
                        'quantity' => $qty,
                        'line_total' => $lineTotal,
                        'gift_wrap_fee' => $l['item']->gift_wrap ? round($giftFee * $qty, 2) : 0,
                        'commission_rate' => $cut['rate'],
                        'commission_amount' => $commission,
                        'artist_earning' => round($lineTotal - $commission, 2),
                    ]);
                    $l['offer']?->update(['status' => Offer::USED, 'order_id' => $order->id]);
                    // Taken now, so nobody else can buy the same piece.
                    $l['variant']->decrement('stock', $qty);
                    $l['variant']->increment('editions_sold', $qty);
                    $l['artwork']->increment('sold_count', $qty);
                }
                $shipment->statusHistory()->create(['to_status' => ShipmentStatus::Pending->value, 'changed_by' => $user->id]);
            }

            // An online payment gets its row when the payment page is opened (OnlinePayments::start).
            if (!$online) {
                $order->payments()->create([
                    'gateway' => $method,
                    'transaction_id' => $method === 'cod' ? null : $input['transaction_id'],
                    'sender_number' => $method === 'cod' ? null : $input['sender_number'],
                    'amount' => $toPay,
                    'status' => PaymentStatus::Initiated,
                ]);
            }
            $order->statusHistory()->create(['to_status' => OrderStatus::Pending->value, 'changed_by' => $user->id,
                'note' => match (true) { $method === 'cod' => 'Cash on delivery', $online => 'Waiting for the online payment', default => 'Waiting for the payment to be checked' }]);
            $cart->items()->delete();
            $cart->touch();

            return $order;
        });
    }
}
