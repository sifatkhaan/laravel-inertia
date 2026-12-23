<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\NewOrderForStaff;
use App\Notifications\OrderUpdate;
use App\Notifications\ParcelForArtist;
use Illuminate\Support\Facades\Notification;

/**
 * Who hears about each order step (step 3.7). One place, so adding SMS later means changing the notifications'
 * channels, not every service. Emails go through the queue and only after the change is saved.
 */
class OrderMail
{
    public function placed(Order $order): void
    {
        $order->user?->notify(new OrderUpdate($order, OrderUpdate::PLACED));
        // The shop team acts on every new order. Nobody is told about their own order.
        $staff = User::permission(Permission::ManageOrders->value)->where('status', 'active')->whereKeyNot($order->user_id)->get();
        Notification::send($staff, new NewOrderForStaff($order));
    }

    /** Paid online (step 6.2): the order is placed and goes ahead at once, so nobody has to check anything. */
    public function paidOnline(Order $order): void
    {
        $this->goingAhead($order, OrderUpdate::PAYMENT_RECEIVED);
        $staff = User::permission(Permission::ManageOrders->value)->where('status', 'active')->whereKeyNot($order->user_id)->get();
        Notification::send($staff, new NewOrderForStaff($order));
    }

    /** The order goes ahead: the customer hears, and every artist gets their parcel to confirm. */
    public function goingAhead(Order $order, string $event): void
    {
        $order->user?->notify(new OrderUpdate($order, $event));
        $order->shipments()->where('status', ShipmentStatus::Pending->value)->with('artist.user')->get()
            ->each(fn (Shipment $s) => $s->artist?->user?->notify(new ParcelForArtist($s, ParcelForArtist::NEW)));
    }

    /**
     * The whole order is cancelled. Artists whose parcel was open in their panel (the order had gone ahead)
     * are told not to send it: pass those parcels' ids.
     */
    public function cancelled(Order $order, array $openParcels = [], string $event = OrderUpdate::CANCELLED, ?string $reason = null): void
    {
        $order->user?->notify(new OrderUpdate($order, $event, null, $reason));
        Shipment::whereKey($openParcels)->with('artist.user')->get()
            ->each(fn (Shipment $s) => $s->artist?->user?->notify(new ParcelForArtist($s, ParcelForArtist::CANCELLED)));
    }

    public function parcel(Shipment $shipment, string $event): void
    {
        $shipment->order->user?->notify(new OrderUpdate($shipment->order, $event, $shipment));
    }

    /** An artist's parcel was cancelled (they declined it or let the time run out). */
    public function parcelCancelled(Shipment $shipment, bool $expired): void
    {
        $order = $shipment->order->fresh();
        if ($expired) {
            $shipment->artist?->user?->notify(new ParcelForArtist($shipment, ParcelForArtist::EXPIRED));
        }
        $order->status === OrderStatus::Cancelled
            ? $order->user?->notify(new OrderUpdate($order, OrderUpdate::CANCELLED, null, __('The artist could not send it.')))
            : $order->user?->notify(new OrderUpdate($order, OrderUpdate::PARCEL_CANCELLED, $shipment));
    }

    public function reminder(Shipment $shipment): void
    {
        $shipment->artist?->user?->notify(new ParcelForArtist($shipment, ParcelForArtist::REMINDER));
    }
}
