<?php

namespace App\Services;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\OrderUpdate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A parcel's road from the artist to the customer (step 3.5).
 *
 *   pending → confirmed (artist, within the time limit) → packed (artist, with photos of the packed parcel)
 *   → picked_up (artist hands it to the courier and enters the tracking number) → delivered (shop team)
 *   side roads: cancelled (artist declines, or doesn't confirm in time), delivery_failed (shop team)
 *
 * Artists only ever see parcels of orders that are going ahead (paid, or cash on delivery confirmed). Each
 * step locks the parcel and checks its state again, writes the history (who and when) and the activity log.
 */
class Fulfilment
{
    public const COURIERS = ['pathao', 'steadfast', 'other'];

    public const MAX_PHOTOS = 4;

    /** Valuable parcels: photos of the artwork itself before packing, as a record of its condition. */
    public const MIN_CONDITION_PHOTOS = 2;

    public const MAX_CONDITION_PHOTOS = 6;

    /** Wrong handover codes allowed before a new code has to be sent. */
    public const CODE_TRIES = 5;

    /** Artists get one reminder when this many hours are left to confirm. */
    public const REMIND_HOURS = 12;

    public function __construct(private OrderMail $mail = new OrderMail) {}

    /** The parcels an artist works on: only orders that are going ahead. */
    public static function visibleTo(int $artistId)
    {
        return Shipment::where('artist_profile_id', $artistId)
            ->whereHas('order', fn ($q) => $q->whereIn('status', [OrderStatus::Processing->value, OrderStatus::Completed->value]));
    }

    /** Fragile parcels go with Pathao, the rest with Steadfast (the plan's defaults); the artist can change it. */
    public static function suggestedCourier(Shipment $shipment): string
    {
        return $shipment->is_fragile || ($shipment->order->shipping_address['zone'] ?? null) === 'inside_dhaka' ? 'pathao' : 'steadfast';
    }

    /** When an order goes ahead, each artist gets the full time to confirm from that moment. */
    public static function startClock(Order $order): void
    {
        $hours = (int) Setting::get('order.confirm_hours', 48);
        $order->shipments()->where('status', ShipmentStatus::Pending->value)->update(['confirm_by' => now()->addHours($hours)]);
    }

    public function confirm(Shipment $shipment, User $by): void
    {
        $this->step($shipment, ShipmentStatus::Pending, function (Shipment $s) use ($by) {
            $this->move($s, ShipmentStatus::Confirmed, $by, null, ['confirmed_at' => now()]);
        });
    }

    /**
     * @param  UploadedFile[]  $photos  the packed parcel
     * @param  UploadedFile[]  $conditionPhotos  the artwork itself before packing (valuable parcels only)
     */
    public function pack(Shipment $shipment, User $by, array $photos, float $declaredValue, array $conditionPhotos = []): void
    {
        $this->step($shipment, ShipmentStatus::Confirmed, function (Shipment $s) use ($by, $photos, $declaredValue, $conditionPhotos) {
            if (count($photos) < 1 || count($photos) > self::MAX_PHOTOS) {
                throw ValidationException::withMessages(['photos' => __('Add 1 to :max photos of the packed parcel.', ['max' => self::MAX_PHOTOS])]);
            }
            $valuable = $s->delivery_tier !== DeliveryTier::STANDARD;
            if ($valuable && (count($conditionPhotos) < self::MIN_CONDITION_PHOTOS || count($conditionPhotos) > self::MAX_CONDITION_PHOTOS)) {
                throw ValidationException::withMessages(['condition_photos' => __('Add :min to :max photos of the artwork itself before packing: front, back and corners.', [
                    'min' => self::MIN_CONDITION_PHOTOS, 'max' => self::MAX_CONDITION_PHOTOS])]);
            }
            $s->clearMediaCollection('packing');
            foreach ($photos as $photo) {
                $s->addMedia($photo)->toMediaCollection('packing');
            }
            if ($valuable) {
                $s->clearMediaCollection('condition');
                foreach ($conditionPhotos as $photo) {
                    $s->addMedia($photo)->toMediaCollection('condition');
                }
            }
            $this->move($s, ShipmentStatus::Packed, $by, null, ['packed_at' => now(), 'declared_value' => round($declaredValue, 2)]);
        });
    }

    /**
     * Hands the parcel over for delivery. Standard and secured parcels go with a courier and a tracking number;
     * a white-glove parcel is carried by the artist or our own person at an agreed time. Valuable parcels get a
     * handover code that only the customer receives.
     */
    public function ship(Shipment $shipment, User $by, string $courier, ?string $tracking, ?string $consignment, ?\DateTimeInterface $handoverAt = null): void
    {
        $this->step($shipment, ShipmentStatus::Packed, function (Shipment $s) use ($by, $courier, $tracking, $consignment, $handoverAt) {
            $byHand = $s->delivery_tier === DeliveryTier::WHITE_GLOVE;
            if ($byHand ? !in_array($courier, DeliveryTier::HAND_CARRIERS, true) : !in_array($courier, self::COURIERS, true)) {
                throw ValidationException::withMessages(['courier' => $byHand
                    ? __('This artwork is handed over in person, not sent with a courier.')
                    : __('Choose a courier.')]);
            }
            if (!$byHand && blank($tracking)) {
                throw ValidationException::withMessages(['tracking_number' => __('Enter the tracking number.')]);
            }
            if ($byHand && (!$handoverAt || $handoverAt < now()->subHour())) {
                throw ValidationException::withMessages(['handover_at' => __('Choose when it will be handed over.')]);
            }
            $this->move($s, ShipmentStatus::PickedUp, $by, null, [
                'courier' => $courier, 'tracking_number' => $tracking, 'consignment_id' => $consignment, 'shipped_at' => now(),
                'handover_at' => $byHand ? $handoverAt : null,
            ] + (DeliveryTier::needsCode($s->delivery_tier) ? $this->freshCode() : []));
        });
        $this->mail->parcel($shipment, OrderUpdate::SHIPPED);
    }

    /** The artist can't send it: the parcel is cancelled and its pieces go back on sale. */
    public function decline(Shipment $shipment, User $by, string $reason): void
    {
        $this->step($shipment, [ShipmentStatus::Pending, ShipmentStatus::Confirmed], function (Shipment $s) use ($by, $reason) {
            $this->cancel($s, $by, 'Artist could not send it: ' . $reason);
        });
        $this->mail->parcelCancelled($shipment, false);
    }

    /**
     * Marks a parcel delivered. A valuable parcel needs the customer's handover code: they give it only after
     * opening and checking the artwork. Wrong codes count, and after a few a new code has to be sent.
     */
    public function delivered(Shipment $shipment, User $by, ?string $code = null): void
    {
        if (DeliveryTier::needsCode($shipment->delivery_tier)) {
            $this->checkCode($shipment, (string) $code);
        }
        $this->step($shipment, [ShipmentStatus::PickedUp, ShipmentStatus::InTransit, ShipmentStatus::OutForDelivery, ShipmentStatus::DeliveryFailed],
            function (Shipment $s) use ($by) {
                $this->move($s, ShipmentStatus::Delivered, $by, null, ['delivered_at' => now()]
                    + (DeliveryTier::needsCode($s->delivery_tier) ? ['handover_verified_at' => now(), 'handover_code' => null] : []));
                $this->settleCashOnDelivery($s->order, $by);
                // The artist's sale and our commission go into their ledger, held until the return window ends (step 4.1).
                (new Ledger)->delivered($s->fresh());
                // Originals get their Certificate of Authenticity (step 5.2).
                Certificates::forShipment($s);
            });
        $this->mail->parcel($shipment, OrderUpdate::DELIVERED);
    }

    /** Sends the customer a new handover code (the old one stops working). */
    public function newCode(Shipment $shipment, User $by): void
    {
        $this->step($shipment, [ShipmentStatus::PickedUp, ShipmentStatus::InTransit, ShipmentStatus::OutForDelivery, ShipmentStatus::DeliveryFailed],
            function (Shipment $s) use ($by) {
                if (!DeliveryTier::needsCode($s->delivery_tier)) {
                    throw ValidationException::withMessages(['shipment' => __('This parcel does not use a handover code.')]);
                }
                $s->update($this->freshCode());
                $s->statusHistory()->create(['from_status' => $s->status->value, 'to_status' => $s->status->value, 'note' => 'New handover code sent', 'changed_by' => $by->id]);
            });
        $this->mail->parcel($shipment, OrderUpdate::NEW_CODE);
    }

    /** The customer says the artwork arrived in good condition (the stricter release of the artist's money needs it). */
    public function received(Shipment $shipment, User $customer): void
    {
        abort_unless((int) $shipment->order->user_id === (int) $customer->id, 404);
        $updated = Shipment::whereKey($shipment->id)->whereNull('customer_confirmed_at')
            ->whereIn('status', [ShipmentStatus::Delivered->value, ShipmentStatus::Completed->value])
            ->update(['customer_confirmed_at' => now()]);
        if ($updated !== 1) {
            throw ValidationException::withMessages(['shipment' => __('This parcel has already moved on. Reload the page.')]);
        }
        $shipment->statusHistory()->create(['from_status' => $shipment->status->value, 'to_status' => $shipment->status->value,
            'note' => 'Customer confirmed it arrived in good condition', 'changed_by' => $customer->id]);
        $shipment->refresh();
    }

    private function freshCode(): array
    {
        return ['handover_code' => (string) random_int(100000, 999999), 'handover_attempts' => 0];
    }

    /** Checked before the delivery step, so a wrong try is counted even though the step does not happen. */
    private function checkCode(Shipment $shipment, string $code): void
    {
        // Each try is claimed before the code is compared, so parallel guesses can't go past the limit.
        $claimed = Shipment::whereKey($shipment->id)->whereNotNull('handover_code')
            ->where('handover_attempts', '<', self::CODE_TRIES)->increment('handover_attempts');
        $s = Shipment::findOrFail($shipment->id);
        if ($claimed !== 1) {
            throw ValidationException::withMessages(['code' => __('Too many wrong codes. Send the customer a new code.')]);
        }
        if (!preg_match('/^\d{6}$/', $code) || !hash_equals((string) $s->handover_code, $code)) {
            $left = self::CODE_TRIES - $s->handover_attempts;
            throw ValidationException::withMessages(['code' => $left > 0
                ? __('That code is not right. :count tries left.', ['count' => $left])
                : __('Too many wrong codes. Send the customer a new code.')]);
        }
    }

    /** Cash on delivery: once every parcel still going has been delivered, the money has been collected. */
    private function settleCashOnDelivery(Order $order, ?User $by): void
    {
        if ($order->payment_status !== OrderPaymentStatus::CodPending) {
            return;
        }
        $open = $order->shipments()->whereNotIn('status', [ShipmentStatus::Delivered->value, ShipmentStatus::Completed->value, ShipmentStatus::Cancelled->value])->exists();
        if ($open) {
            return;
        }
        $order->payments()->where('status', PaymentStatus::Initiated->value)->get()
            ->each->update(['status' => PaymentStatus::Success->value, 'paid_at' => now(), 'verified_by' => $by?->id, 'verified_at' => now()]);
        $order->update(['payment_status' => OrderPaymentStatus::Paid]);
        $order->statusHistory()->create(['from_status' => $order->status->value, 'to_status' => $order->status->value,
            'note' => 'Cash collected on delivery', 'changed_by' => $by?->id]);
    }

    public function failed(Shipment $shipment, User $by, string $reason): void
    {
        $this->step($shipment, [ShipmentStatus::PickedUp, ShipmentStatus::InTransit, ShipmentStatus::OutForDelivery],
            fn (Shipment $s) => $this->move($s, ShipmentStatus::DeliveryFailed, $by, $reason));
        $this->mail->parcel($shipment, OrderUpdate::DELIVERY_FAILED);
    }

    /** One reminder to artists whose time to confirm runs out soon (run hourly). Returns how many. */
    public function remindSoon(): int
    {
        $due = Shipment::where('status', ShipmentStatus::Pending->value)->whereNull('reminded_at')
            ->whereBetween('confirm_by', [now(), now()->addHours(self::REMIND_HOURS)])
            ->whereHas('order', fn ($q) => $q->where('status', OrderStatus::Processing->value))->get();
        foreach ($due as $s) {
            // Claim it first, so two runs at once never send two reminders.
            if (Shipment::whereKey($s->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) === 1) {
                $this->mail->reminder($s);
            }
        }

        return $due->count();
    }

    /** Parcels not confirmed in time are cancelled (run hourly). Returns how many. */
    public function expireUnconfirmed(): int
    {
        $count = 0;
        Shipment::where('status', ShipmentStatus::Pending->value)->where('confirm_by', '<', now())
            ->whereHas('order', fn ($q) => $q->where('status', OrderStatus::Processing->value))
            ->pluck('id')->each(function ($id) use (&$count) {
                try {
                    $this->step(Shipment::findOrFail($id), ShipmentStatus::Pending, function (Shipment $s) {
                        if ($s->confirm_by && $s->confirm_by->isFuture()) {
                            return;
                        }
                        $this->cancel($s, null, 'Not confirmed in time');
                    });
                    $shipment = Shipment::findOrFail($id);
                    if ($shipment->status === ShipmentStatus::Cancelled) {
                        $count++;
                        $this->mail->parcelCancelled($shipment, true);
                    }
                } catch (ValidationException) {
                    // Confirmed or cancelled in the meantime.
                }
            });

        return $count;
    }

    /** Puts the pieces of these order lines back on sale. */
    public static function restock(iterable $items): void
    {
        foreach ($items as $item) {
            if ($item->artwork_variant_id && ($variant = ArtworkVariant::whereKey($item->artwork_variant_id)->lockForUpdate()->first())) {
                $variant->increment('stock', $item->quantity);
                $variant->forceFill(['editions_sold' => max(0, $variant->editions_sold - $item->quantity)])->save();
                Artwork::whereKey($variant->artwork_id)->where('sold_count', '>=', $item->quantity)->decrement('sold_count', $item->quantity);
            }
        }
    }

    /** @param  ShipmentStatus|ShipmentStatus[]  $from */
    private function step(Shipment $shipment, ShipmentStatus|array $from, callable $change): void
    {
        DB::transaction(function () use ($shipment, $from, $change) {
            $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            $order = Order::whereKey($locked->order_id)->lockForUpdate()->firstOrFail();
            $allowed = is_array($from) ? $from : [$from];
            if ($order->status !== OrderStatus::Processing || !in_array($locked->status, $allowed, true)) {
                throw ValidationException::withMessages(['shipment' => __('This parcel has already moved on. Reload the page.')]);
            }
            $locked->setRelation('order', $order);
            $change($locked);
        });
        $shipment->refresh();
    }

    private function move(Shipment $s, ShipmentStatus $to, ?User $by, ?string $note, array $fields = []): void
    {
        $from = $s->status->value;
        $s->update(['status' => $to] + $fields);
        $s->statusHistory()->create(['from_status' => $from, 'to_status' => $to->value, 'note' => $note, 'changed_by' => $by?->id]);
    }

    private function cancel(Shipment $s, ?User $by, string $note): void
    {
        self::restock($s->items()->get());
        $s->update(['cancel_reason' => $note]);
        $this->move($s, ShipmentStatus::Cancelled, $by, $note);

        // When every parcel is cancelled, so is the order. A paid order then needs a refund (refund step).
        $order = $s->order;
        if (!$order->shipments()->where('status', '!=', ShipmentStatus::Cancelled->value)->exists()) {
            $paid = $order->payment_status === OrderPaymentStatus::Paid;
            $order->update(['status' => OrderStatus::Cancelled]);
            OrderCoupons::release($order);
            $order->statusHistory()->create(['from_status' => OrderStatus::Processing->value, 'to_status' => OrderStatus::Cancelled->value,
                'note' => 'All parcels cancelled' . ($paid ? ' — refund needed' : ''), 'changed_by' => $by?->id]);
        }
    }
}
