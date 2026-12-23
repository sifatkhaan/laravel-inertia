<?php

namespace App\Services;

use App\Enums\OrderPaymentStatus;
use App\Enums\Permission;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Enums\TransactionType;
use App\Models\ArtistTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\ReturnUpdate;
use App\Support\LocalNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Returns and refunds (step 4.3).
 *
 * A customer can ask to return a delivered, paid-for artwork within the return window, with photos and the
 * bKash/Nagad number to refund to. From that moment the artist's share of that sale is held in their ledger
 * (a "return hold" line), so it can't be withdrawn while the return is open. The team approves it (with the
 * amount to refund, and whether the artwork must come back) or turns it down, which releases the hold. Once
 * the artwork is back, or straight away when it needn't come back, the team sends the money by hand and
 * records the transaction ID: the hold is released and a refund line takes the artist's share out; the
 * platform gives back its commission on the refunded part. Paid parcels that were cancelled are refunded the
 * same way, to the number the customer paid from.
 */
class ReturnDesk
{
    public const MAX_PHOTOS = 4;

    /** Bangladeshi mobile numbers, as bKash and Nagad use them. */
    public const MOBILE = '/^01[3-9]\d{8}$/';

    public static function windowDays(): int
    {
        return max(0, (int) Setting::get('order.return_window_days', 7));
    }

    /** The last moment this parcel can be returned, or null when it hasn't been delivered. */
    public static function windowEnds(Shipment $shipment): ?\Illuminate\Support\Carbon
    {
        return $shipment->delivered_at?->copy()->addDays(self::windowDays());
    }

    /** Whether the customer may ask to return this line now (the checks are repeated under a lock when they do). */
    public static function canReturn(OrderItem $item, Order $order, Shipment $shipment): bool
    {
        $ends = self::windowEnds($shipment);
        $noReturnYet = $item->relationLoaded('returns') ? $item->returns->isEmpty() : !$item->returns()->exists();

        return in_array($order->payment_status, [OrderPaymentStatus::Paid, OrderPaymentStatus::PartiallyRefunded], true)
            && in_array($shipment->status, [ShipmentStatus::Delivered, ShipmentStatus::Completed], true)
            && $ends && $ends->isFuture()
            && $noReturnYet;
    }

    /** The most that can be refunded for a line: what was paid for the artwork and its gift wrap. */
    public static function maxRefund(OrderItem $item): float
    {
        return round((float) $item->line_total + (float) $item->gift_wrap_fee, 2);
    }

    /** What the artist was credited for this line: the sale and gift wrap, less the commission. */
    public static function artistNet(OrderItem $item): float
    {
        return round((float) $item->line_total + (float) $item->gift_wrap_fee - (float) $item->commission_amount, 2);
    }

    /** The line's share of the order's coupon. Checkout took the coupon off the artworks' price, so it is spread by price. */
    public static function couponShare(OrderItem $item, Order $order): float
    {
        $discount = (float) $order->discount_total;
        $subtotal = (float) $order->subtotal;

        return $discount > 0 && $subtotal > 0 ? round($discount * (float) $item->line_total / $subtotal, 2) : 0.0;
    }

    /**
     * The line's share of its parcel's charges, spread by price.
     *
     * @return array{delivery: float, packing: float, insurance: float}
     */
    public static function parcelShares(OrderItem $item, ?Shipment $shipment): array
    {
        $lines = $shipment ? (float) $shipment->items()->sum('line_total') : 0.0;
        $share = fn ($fee) => $lines > 0 && (float) $fee > 0 ? round((float) $fee * (float) $item->line_total / $lines, 2) : 0.0;

        return [
            'delivery' => $share($shipment?->shipping_fee),
            'packing' => $share($shipment?->packaging_fee),
            'insurance' => $share($shipment?->insurance_fee),
        ];
    }

    /** Money received for the order (bKash, Nagad, cash on delivery, an advance moved onto it). */
    public static function paidIn(Order $order): float
    {
        return round((float) $order->payments()->where('status', PaymentStatus::Success->value)->sum('amount'), 2);
    }

    /** Money already sent back on the order. */
    public static function paidBack(Order $order): float
    {
        return round((float) Refund::whereIn('payment_id', $order->payments()->select('id'))->sum('amount'), 2);
    }

    /**
     * What a return pays back, worked out from the order rather than typed in. Start from what the customer paid
     * for this artwork (price and gift wrap, less its coupon share, plus its share of the parcel's delivery,
     * packing and insurance), then keep back the delivery and packing: those are the customer's cost. Insurance
     * is paid back. Each charge is counted once, added in and then taken off, never taken off a total that
     * didn't include it. It is never more than the money received on the order and not yet sent back.
     *
     * @return array{price: float, gift_wrap: float, coupon: float, delivery: float, packing: float, insurance: float,
     *     paid: float, artwork: float, full: float, order_total: float, received: float, refunded: float, left: float, max: float}
     */
    public static function quote(OrderItem $item): array
    {
        $order = $item->order;
        $price = round((float) $item->line_total, 2);
        $wrap = round((float) $item->gift_wrap_fee, 2);
        $coupon = self::couponShare($item, $order);
        ['delivery' => $delivery, 'packing' => $packing, 'insurance' => $insurance] = self::parcelShares($item, $item->shipment);
        $artwork = max(0, round($price + $wrap - $coupon, 2));
        $paid = round($artwork + $delivery + $packing + $insurance, 2);
        $full = max(0, round($paid - $delivery - $packing, 2));
        $received = self::paidIn($order);
        $refunded = self::paidBack($order);
        $left = max(0, round($received - $refunded, 2));

        return [
            'price' => $price, 'gift_wrap' => $wrap, 'coupon' => $coupon,
            'delivery' => $delivery, 'packing' => $packing, 'insurance' => $insurance,
            'paid' => $paid, 'artwork' => $artwork, 'full' => $full,
            'order_total' => round((float) $order->grand_total, 2), 'received' => $received, 'refunded' => $refunded,
            'left' => $left, 'max' => round(min($full, $left), 2),
        ];
    }

    /**
     * Who gives back what when a return pays back an amount. The part that covers the artwork comes back from
     * the artist (their share) and from us (our commission, and the coupon we paid for); the insurance part
     * comes from us, since we collected it.
     *
     * @return array{artist: float, commission: float, coupon: float}
     */
    public static function split(OrderItem $item, float $amount): array
    {
        $coupon = $item->order ? self::couponShare($item, $item->order) : 0.0;
        $artworkPaid = round((float) $item->line_total + (float) $item->gift_wrap_fee - $coupon, 2);
        $f = $artworkPaid > 0 ? min(1, max(0, $amount) / $artworkPaid) : 0;

        return [
            'artist' => round(self::artistNet($item) * $f, 2),
            'commission' => round((float) $item->commission_amount * $f, 2),
            'coupon' => round($coupon * $f, 2),
        ];
    }

    /**
     * @param  array{reason: string, details: string, refund_to_type: string, refund_to_number: string}  $data
     * @param  UploadedFile[]  $photos
     */
    public function request(OrderItem $item, User $customer, array $data, array $photos): ReturnRequest
    {
        if (count($photos) < 1 || count($photos) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photos' => __('Add 1 to :max photos that show the problem.', ['max' => self::MAX_PHOTOS])]);
        }
        $return = DB::transaction(function () use ($item, $customer, $data, $photos) {
            // The order is locked, so two requests at once can't both get through.
            $order = Order::whereKey($item->order_id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $order->user_id === (int) $customer->id, 404);
            $item = OrderItem::whereKey($item->id)->with('shipment')->firstOrFail();
            if (!self::canReturn($item, $order, $item->shipment)) {
                throw ValidationException::withMessages(['return' => __('This artwork can no longer be returned here. Please contact us.')]);
            }
            $return = ReturnRequest::create([
                'order_item_id' => $item->id, 'user_id' => $customer->id,
                'reason' => $data['reason'], 'details' => $data['details'],
                'refund_to_type' => $data['refund_to_type'], 'refund_to_number' => $data['refund_to_number'],
                'status' => ReturnStatus::Requested,
            ]);
            foreach ($photos as $photo) {
                $return->addMedia($photo)->toMediaCollection('photos');
            }
            $this->hold($return, $item, $order);
            $order->statusHistory()->create(['from_status' => $order->status->value, 'to_status' => $order->status->value,
                'note' => "Return asked for: {$item->title}", 'changed_by' => $customer->id]);

            return $return;
        });

        $staff = User::permission(Permission::ManageOrders->value)->where('status', 'active')->whereKeyNot($customer->id)->get();
        Notification::send($staff, new ReturnUpdate(ReturnUpdate::REQUESTED, $return));
        $item->artist?->user?->notify(new ReturnUpdate(ReturnUpdate::ARTIST_REQUESTED, $return));

        return $return;
    }

    /**
     * The team agrees: the amount to refund, and whether the artwork has to come back first. When it doesn't
     * (damaged beyond use, not worth the trip), the return is ready to refund straight away.
     */
    public function approve(ReturnRequest $return, User $by, float $amount, bool $needsReturn, ?string $note): void
    {
        $amount = round($amount, 2);
        $this->settle($return, $by, [ReturnStatus::Requested], function (ReturnRequest $r) use ($by, $amount, $needsReturn, $note) {
            $max = self::quote($r->orderItem)['max'];
            if ($amount < 1 || $amount > $max) {
                throw ValidationException::withMessages(['amount' => __('Choose an amount from :min to :max.', ['min' => LocalNumber::taka(1), 'max' => LocalNumber::taka($max)])]);
            }
            $r->update([
                'status' => $needsReturn ? ReturnStatus::Approved : ReturnStatus::Received,
                'refund_amount' => $amount, 'needs_return' => $needsReturn, 'decision_note' => $note, 'resolved_by' => $by->id,
            ]);
        });
        $this->tell($return->fresh(), ReturnUpdate::APPROVED, ReturnUpdate::ARTIST_APPROVED);
    }

    /** The artwork is back. Original pieces can go back on sale if they are in good condition. */
    public function received(ReturnRequest $return, User $by, bool $restock, ?float $courierCost = null): void
    {
        $this->settle($return, $by, [ReturnStatus::Approved], function (ReturnRequest $r) use ($restock, $courierCost) {
            $r->update(['status' => ReturnStatus::Received, 'received_at' => now(), 'return_courier_cost' => $courierCost]);
            if ($restock) {
                Fulfilment::restock([$r->orderItem]);
            }
        });
    }

    /** What we paid the courier to bring it back (we bear it). The bill may come late, so it can be set after the refund too. */
    public function courierCost(ReturnRequest $return, User $by, ?float $cost): void
    {
        $this->settle($return, $by, [ReturnStatus::Received, ReturnStatus::Refunded], function (ReturnRequest $r) use ($cost) {
            abort_unless($r->received_at !== null, 404); // nothing came back
            $r->update(['return_courier_cost' => $cost]);
        });
    }

    /** Not accepted (outside the policy, no sign of a problem): the artist's money is released. */
    public function reject(ReturnRequest $return, User $by, string $note): void
    {
        $this->settle($return, $by, [ReturnStatus::Requested, ReturnStatus::Approved], function (ReturnRequest $r) use ($by, $note) {
            $r->update(['status' => ReturnStatus::Rejected, 'decision_note' => $note, 'resolved_by' => $by->id, 'resolved_at' => now()]);
            $this->release($r);
        });
        $this->tell($return->fresh(), ReturnUpdate::REJECTED, ReturnUpdate::ARTIST_REJECTED);
    }

    /** The money has been sent back to the customer: record the transaction ID and settle the artist's ledger. */
    public function refund(ReturnRequest $return, User $by, string $reference, ?float $amount = null): Refund
    {
        $reference = $this->reference($reference);
        $refund = null;
        $this->settle($return, $by, [ReturnStatus::Received], function (ReturnRequest $r) use ($by, $reference, $amount, &$refund) {
            $item = $r->orderItem;
            $order = Order::whereKey($item->order_id)->lockForUpdate()->firstOrFail();
            $agreed = (float) $r->refund_amount;
            $amount = round($amount ?? $agreed, 2);
            $max = self::quote($item)['max'];
            if ($amount < 1 || $amount > $max) {
                throw ValidationException::withMessages(['amount' => __('Choose an amount from :min to :max.', ['min' => LocalNumber::taka(1), 'max' => LocalNumber::taka($max)])]);
            }
            $this->roomToRefund($order, $amount);
            if (abs($amount - $agreed) >= 0.01) {
                $r->update(['refund_amount' => $amount]);
                $order->statusHistory()->create(['from_status' => $order->status->value, 'to_status' => $order->status->value,
                    'note' => 'Refund amount changed from ' . LocalNumber::taka($agreed) . ' to ' . LocalNumber::taka($amount) . " for: {$item->title}",
                    'changed_by' => $by->id]);
            }
            $refund = Refund::create([
                'payment_id' => $this->paymentOf($order)->id, 'return_id' => $r->id, 'amount' => $amount,
                'refund_to_type' => $r->refund_to_type, 'refund_to_number' => $r->refund_to_number,
                'gateway_refund_id' => $reference, 'status' => 'done', 'processed_by' => $by->id, 'processed_at' => now(),
            ]);
            $r->update(['status' => ReturnStatus::Refunded, 'resolved_by' => $by->id, 'resolved_at' => now()]);
            $this->release($r);
            // The artist gives back their share of the refunded artwork; we give back our commission, the coupon
            // and the insurance.
            $artist = $item->artist;
            $share = self::split($item, $amount)['artist'];
            if ($artist && $share > 0 && $this->wasCredited($item)) {
                ArtistTransaction::record($artist, TransactionType::Refund, -$share, [
                    'entry_key' => "refund:return:{$r->id}",
                    'reference_type' => $r->getMorphClass(), 'reference_id' => $r->id,
                    // Dated like the sale, so a sale still waiting for its date doesn't show as "held" once refunded.
                    'available_at' => $this->saleRelease($item),
                    'description' => mb_substr("{$item->title} ({$order->number})", 0, 255),
                ]);
            }
            $this->markRefunded($order, $by, "Refunded " . LocalNumber::taka($amount) . " for a return ({$reference})");
        });
        $this->tell($return->fresh(), ReturnUpdate::REFUNDED, ReturnUpdate::ARTIST_REFUNDED);

        return $refund;
    }

    /** Paid parcels that were cancelled (artist declined or didn't confirm) and haven't been paid back yet. */
    public static function cancelledToRefund()
    {
        return Shipment::where('status', ShipmentStatus::Cancelled->value)
            ->whereHas('order', fn ($q) => $q->whereIn('payment_status', [OrderPaymentStatus::Paid->value, OrderPaymentStatus::PartiallyRefunded->value]))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('refunds')->whereColumn('refunds.shipment_id', 'shipments.id'));
    }

    /** What a cancelled parcel cost the customer: its artworks and gift wrap less their share of any coupon, plus delivery, packing and insurance. */
    public static function parcelTotal(Shipment $shipment): float
    {
        $order = $shipment->order;
        $lines = (float) $shipment->items()->sum('line_total');
        $coupon = $order && (float) $order->discount_total > 0 && (float) $order->subtotal > 0
            ? round((float) $order->discount_total * $lines / (float) $order->subtotal, 2) : 0.0;

        return max(0, round((float) $shipment->items()->sum(DB::raw('line_total + gift_wrap_fee')) - $coupon
            + (float) $shipment->shipping_fee + (float) $shipment->packaging_fee + (float) $shipment->insurance_fee, 2));
    }

    /** Pays back a cancelled parcel, to the number the customer paid from. The artist was never credited for it. */
    public function refundCancelled(Shipment $shipment, User $by, float $amount, string $reference): Refund
    {
        $reference = $this->reference($reference);
        $amount = round($amount, 2);
        $refund = DB::transaction(function () use ($shipment, $by, $amount, $reference) {
            $order = Order::whereKey($shipment->order_id)->lockForUpdate()->firstOrFail();
            $this->notOwnOrder($order, $by);
            $s = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            if ($s->status !== ShipmentStatus::Cancelled
                || !in_array($order->payment_status, [OrderPaymentStatus::Paid, OrderPaymentStatus::PartiallyRefunded], true)
                || Refund::where('shipment_id', $s->id)->exists()) {
                throw ValidationException::withMessages(['refund' => __('This has already been refunded. Reload the page.')]);
            }
            $max = min(self::parcelTotal($s), $this->refundable($order));
            if ($amount < 1 || $amount > $max) {
                throw ValidationException::withMessages(['amount' => __('Choose an amount from :min to :max.', ['min' => LocalNumber::taka(1), 'max' => LocalNumber::taka($max)])]);
            }
            $payment = $this->paymentOf($order);
            $refund = Refund::create([
                'payment_id' => $payment->id, 'shipment_id' => $s->id, 'amount' => $amount,
                'refund_to_type' => self::walletOf($payment), 'refund_to_number' => $payment->sender_number,
                'gateway_refund_id' => $reference, 'status' => 'done', 'processed_by' => $by->id, 'processed_at' => now(),
            ]);
            $this->markRefunded($order, $by, 'Refunded ' . LocalNumber::taka($amount) . " for a cancelled parcel ({$reference})");

            return $refund;
        });
        $shipment->order->user?->notify(new ReturnUpdate(ReturnUpdate::CANCELLED_REFUNDED, $refund));

        return $refund;
    }

    /** The full refund number, for the team member about to send the money. Open cases only; every look is logged. */
    public function revealNumber(ReturnRequest|Shipment $case, User $by): string
    {
        if ($case instanceof ReturnRequest) {
            abort_unless($case->isOpen() && $case->status !== ReturnStatus::Requested && $case->refund_to_number, 404);
            $number = $case->refund_to_number;
        } else {
            abort_unless(self::cancelledToRefund()->whereKey($case->id)->exists(), 404);
            $number = $this->paymentOf($case->order)->sender_number;
            abort_unless($number, 404);
        }
        activity()->performedOn($case)->causedBy($by)->event('refund-number-viewed')->log('Refund number viewed');

        return (string) $number;
    }

    public static function walletOf(Payment $payment): ?string
    {
        return match ($payment->gateway) {
            'manual_bkash', 'bkash' => 'bkash',
            'manual_nagad' => 'nagad',
            default => null,
        };
    }

    /** The return-hold line: the artist's share of this sale can't be withdrawn while the return is open. */
    private function hold(ReturnRequest $r, OrderItem $item, Order $order): void
    {
        if (!$item->artist || !$this->wasCredited($item) || self::artistNet($item) <= 0) {
            return;
        }
        ArtistTransaction::record($item->artist, TransactionType::Refund, -self::artistNet($item), [
            'entry_key' => "returnhold:{$r->id}",
            'reference_type' => $r->getMorphClass(), 'reference_id' => $r->id,
            // Same date as the sale, so the hold sits with the held sale rather than taking free money.
            'available_at' => $this->saleRelease($item),
            'description' => mb_substr("{$item->title} ({$order->number})", 0, 255),
        ]);
    }

    /** Ends the hold: rejected returns give the money back; refunds take the artist's share separately. */
    private function release(ReturnRequest $r): void
    {
        $hold = ArtistTransaction::where('entry_key', "returnhold:{$r->id}")->first();
        if (!$hold) {
            return;
        }
        ArtistTransaction::record($hold->artist, TransactionType::Refund, -1 * (float) $hold->amount, [
            'entry_key' => "returnback:{$r->id}",
            'reference_type' => $r->getMorphClass(), 'reference_id' => $r->id,
            'available_at' => $hold->available_at,
            'description' => $hold->description,
        ]);
    }

    private function wasCredited(OrderItem $item): bool
    {
        return ArtistTransaction::where('entry_key', "sale:item:{$item->id}")->exists();
    }

    private function saleRelease(OrderItem $item)
    {
        return ArtistTransaction::where('entry_key', "sale:item:{$item->id}")->value('available_at');
    }

    private function paymentOf(Order $order): Payment
    {
        $payment = $order->payments()->where('status', PaymentStatus::Success->value)->latest('id')->first();
        if (!$payment) {
            throw ValidationException::withMessages(['refund' => __('No payment was received for this order.')]);
        }

        return $payment;
    }

    /** What has been paid and not yet refunded. */
    private function refundable(Order $order): float
    {
        return max(0, round(self::paidIn($order) - self::paidBack($order), 2));
    }

    private function roomToRefund(Order $order, float $amount): void
    {
        if ($amount > $this->refundable($order)) {
            throw ValidationException::withMessages(['refund' => __('That is more than is left to refund on this order.')]);
        }
    }

    private function markRefunded(Order $order, User $by, string $note): void
    {
        $status = $this->refundable($order) <= 0 ? OrderPaymentStatus::Refunded : OrderPaymentStatus::PartiallyRefunded;
        $order->update(['payment_status' => $status]);
        $order->statusHistory()->create(['from_status' => $order->status->value, 'to_status' => $order->status->value, 'note' => $note, 'changed_by' => $by->id]);
    }

    private function reference(string $reference): string
    {
        $reference = strtoupper(trim($reference));
        if (!preg_match(PayoutDesk::REFERENCE, $reference)) {
            throw ValidationException::withMessages(['reference' => __('Enter the transaction ID: letters, digits and dashes.')]);
        }
        if (Refund::where('gateway_refund_id', $reference)->exists()) {
            throw ValidationException::withMessages(['reference' => __('This transaction ID is already used for another refund.')]);
        }

        return $reference;
    }

    private function notOwnOrder(Order $order, User $by): void
    {
        if ((int) $order->user_id === (int) $by->id) {
            throw ValidationException::withMessages(['return' => __('You can\'t handle your own order. Ask another team member.')]);
        }
    }

    /** @param  list<ReturnStatus>  $from */
    private function settle(ReturnRequest $return, User $by, array $from, callable $change): void
    {
        DB::transaction(function () use ($return, $by, $from, $change) {
            $locked = ReturnRequest::whereKey($return->id)->lockForUpdate()->firstOrFail();
            $locked->load('orderItem.order');
            $this->notOwnOrder($locked->orderItem->order, $by);
            if (!in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['return' => __('This return has already moved on. Reload the page.')]);
            }
            $change($locked);
        });
    }

    private function tell(ReturnRequest $r, string $customerEvent, string $artistEvent): void
    {
        $r->customer?->notify(new ReturnUpdate($customerEvent, $r));
        $r->orderItem->artist?->user?->notify(new ReturnUpdate($artistEvent, $r));
    }
}
