<?php

namespace App\Services;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderUpdate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What the shop team does with a new order (step 3.4):
 *  - bKash/Nagad by hand: check the Transaction ID and amount against the statement, then mark it paid
 *    (the order goes ahead) or not found (the order is cancelled and the pieces go back on sale);
 *  - cash on delivery: confirm the order (usually after a call to the customer), or cancel it.
 *
 * Each action locks the order row and checks its state again inside the transaction, so two people (or two
 * taps) can't act on the same order twice. Nobody can act on their own order. Every change is written to
 * the order's history with who did it, and to the activity log.
 */
class OrderDesk
{
    public function __construct(private OrderMail $mail = new OrderMail) {}

    public function verifyPayment(Order $order, User $staff, string $amountReceived): void
    {
        $this->act($order, $staff, function (Order $order) use ($staff, $amountReceived) {
            $payment = $this->manualPaymentWaiting($order);
            if (bccomp(bcadd($amountReceived, '0', 2), bcadd((string) $payment->amount, '0', 2), 2) !== 0) {
                throw ValidationException::withMessages(['amount' => __('The amount received must be exactly :amount. If it is different, do not mark it paid.', ['amount' => number_format((float) $payment->amount, 2)])]);
            }
            $payment->update(['status' => PaymentStatus::Success, 'verified_by' => $staff->id, 'verified_at' => now(), 'paid_at' => now()]);
            $this->move($order, $staff, OrderStatus::Processing, OrderPaymentStatus::Paid,
                'Payment checked: ' . $payment->transaction_id);
            Fulfilment::startClock($order);
        });
        $this->mail->goingAhead($order, OrderUpdate::PAYMENT_RECEIVED);
    }

    public function rejectPayment(Order $order, User $staff, string $reason): void
    {
        $this->act($order, $staff, function (Order $order) use ($staff, $reason) {
            $payment = $this->manualPaymentWaiting($order);
            $payment->update(['status' => PaymentStatus::Failed, 'verified_by' => $staff->id, 'verified_at' => now()]);
            $this->release($order, $staff, 'Payment not found: ' . $reason);
        });
        $this->mail->cancelled($order, [], OrderUpdate::PAYMENT_NOT_FOUND, $reason);
    }

    public function confirmCod(Order $order, User $staff, ?string $note): void
    {
        $this->act($order, $staff, function (Order $order) use ($staff, $note) {
            if ($order->payment_method !== 'cod' || $order->status !== OrderStatus::Pending) {
                throw ValidationException::withMessages(['order' => __('Only a new cash-on-delivery order can be confirmed.')]);
            }
            $this->move($order, $staff, OrderStatus::Processing, null, trim('Cash on delivery confirmed. ' . ($note ?? '')));
            Fulfilment::startClock($order);
        });
        $this->mail->goingAhead($order, OrderUpdate::CONFIRMED);
    }

    /** Cancels an order that hasn't been paid for and hasn't left any artist. Paid orders need a refund (later step). */
    public function cancel(Order $order, User $staff, string $reason): void
    {
        $open = [];
        $this->act($order, $staff, function (Order $order) use ($staff, $reason, &$open) {
            if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Completed], true)) {
                throw ValidationException::withMessages(['order' => __('This order is already closed.')]);
            }
            if (OnlinePayments::hasHeld($order)) {
                throw ValidationException::withMessages(['order' => __('Decide about the online payment that is waiting first.')]);
            }
            if ($order->payment_status === OrderPaymentStatus::Paid) {
                throw ValidationException::withMessages(['order' => __('This order is paid. It can only be cancelled with a refund.')]);
            }
            if ($order->shipments()->whereNotIn('status', [ShipmentStatus::Pending->value, ShipmentStatus::Confirmed->value, ShipmentStatus::Cancelled->value])->exists()) {
                throw ValidationException::withMessages(['order' => __('A parcel has already been packed or sent, so the order can\'t be cancelled here.')]);
            }
            // Artists only see parcels of orders that went ahead; theirs must not be sent now.
            if ($order->status === OrderStatus::Processing) {
                $open = $order->shipments()->where('status', '!=', ShipmentStatus::Cancelled->value)->pluck('id')->all();
            }
            $order->payments()->where('status', PaymentStatus::Initiated->value)->get()
                ->each(fn ($p) => $p->update(['status' => PaymentStatus::Cancelled]));
            $this->release($order, $staff, 'Cancelled: ' . $reason);
        });
        $this->mail->cancelled($order, $open, OrderUpdate::CANCELLED, $reason);
    }

    /**
     * The customer cancels their own cash-on-delivery order before the shop team has called them, or an online
     * order they haven't paid for (the caller has just asked SSLCommerz). Orders paid by bKash/Nagad are not cancelled here: money may already have been sent, so they ask the team.
     */
    public function cancelByCustomer(Order $order, User $customer): void
    {
        abort_unless($order->user_id === $customer->id, 404);
        DB::transaction(function () use ($order, $customer) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== OrderStatus::Pending || !($locked->payment_method === 'cod'
                || (OnlinePayments::waiting($locked) && !OnlinePayments::hasHeld($locked)))) {
                throw ValidationException::withMessages(['order' => __('This order can no longer be cancelled here. Please contact us.')]);
            }
            $locked->payments()->where('status', PaymentStatus::Initiated->value)->get()
                ->each(fn ($p) => $p->update(['status' => PaymentStatus::Cancelled]));
            $this->release($locked, $customer, 'Cancelled by the customer');
        });
        $order->refresh();
    }

    /** Paid online: the order goes ahead. Called with the order locked, by OnlinePayments or after a team member accepted it. */
    public function paidOnline(Order $order, ?User $staff, string $note): void
    {
        $this->move($order, $staff, OrderStatus::Processing, OrderPaymentStatus::Paid, $note);
        Fulfilment::startClock($order);
    }

    /** Money for an order already cancelled: marked paid, which puts its parcels on the refund list. Order locked by the caller. */
    public function paidAfterCancel(Order $order, string $note): void
    {
        $this->move($order, null, OrderStatus::Cancelled, OrderPaymentStatus::Paid, $note);
    }

    /** An online order nobody paid for in time. False when it was paid or closed in the meantime. */
    public function closeUnpaid(Order $order): bool
    {
        $closed = DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (!OnlinePayments::waiting($locked) || OnlinePayments::hasHeld($locked)) {
                return false;
            }
            $locked->payments()->where('status', PaymentStatus::Initiated->value)->get()
                ->each(fn ($p) => $p->update(['status' => PaymentStatus::Cancelled]));
            $this->release($locked, null, 'Not paid in time');

            return true;
        });
        $order->refresh();
        if ($closed) {
            $order->user?->notify(new OrderUpdate($order, OrderUpdate::UNPAID));
        }

        return $closed;
    }

    /** SSLCommerz flagged the payment; a team member checked it and lets the order go ahead. */
    public function acceptHeld(Order $order, User $staff): void
    {
        $this->act($order, $staff, function (Order $order) use ($staff) {
            $payment = $this->heldPayment($order, [OnlinePayments::RISK]);
            if (!OnlinePayments::waiting($order)) {
                throw ValidationException::withMessages(['order' => __('This payment has already been handled.')]);
            }
            $payment->update(['status' => PaymentStatus::Success, 'verified_by' => $staff->id, 'verified_at' => now(), 'paid_at' => now()]);
            $this->paidOnline($order, $staff, 'Risky online payment accepted: ' . $payment->transaction_id);
        });
        $this->mail->paidOnline($order);
    }

    /** The flagged payment is refused: the order is cancelled and the money goes on the refund list. */
    public function refuseHeld(Order $order, User $staff, string $reason): void
    {
        $this->act($order, $staff, function (Order $order) use ($staff, $reason) {
            $payment = $this->heldPayment($order, [OnlinePayments::RISK]);
            if (!OnlinePayments::waiting($order)) {
                throw ValidationException::withMessages(['order' => __('This payment has already been handled.')]);
            }
            $payment->update(['status' => PaymentStatus::Success, 'verified_by' => $staff->id, 'verified_at' => now(), 'paid_at' => now()]);
            $order->update(['payment_status' => OrderPaymentStatus::Paid]);
            $this->release($order, $staff, 'Online payment refused: ' . $reason);
        });
        $this->mail->cancelled($order, [], OrderUpdate::CANCELLED, $reason);
    }

    /** A second or wrong payment was sent back in the SSLCommerz panel. It never counted as money for the order. */
    public function heldSentBack(Order $order, User $staff, int $paymentId, string $reference): void
    {
        $this->act($order, $staff, function (Order $order) use ($staff, $paymentId, $reference) {
            $payment = $this->heldPayment($order, [OnlinePayments::TWICE, OnlinePayments::AMOUNT], $paymentId);
            $payment->update(['status' => PaymentStatus::Refunded, 'verified_by' => $staff->id, 'verified_at' => now(),
                'gateway_payload' => $payment->gateway_payload + ['refund_reference' => $reference]]);
            $order->statusHistory()->create(['from_status' => $order->status->value, 'to_status' => $order->status->value,
                'note' => "Extra online payment {$payment->transaction_id} sent back ({$reference})", 'changed_by' => $staff->id]);
        });
    }

    private function heldPayment(Order $order, array $issues, ?int $id = null): \App\Models\Payment
    {
        $payment = $order->payments()->where('status', PaymentStatus::Review->value)->when($id, fn ($q) => $q->whereKey($id))
            ->lockForUpdate()->get()->first(fn ($p) => in_array($p->gateway_payload['issue'] ?? null, $issues, true));
        if (!$payment) {
            throw ValidationException::withMessages(['order' => __('This payment has already been handled.')]);
        }

        return $payment;
    }

    private function act(Order $order, User $staff, callable $change): void
    {
        if ($order->user_id === $staff->id) {
            throw ValidationException::withMessages(['order' => __('You can\'t handle your own order. Ask another team member.')]);
        }
        DB::transaction(function () use ($order, $change) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $change($locked);
        });
        $order->refresh();
    }

    private function manualPaymentWaiting(Order $order)
    {
        $payment = $order->payments()->where('status', PaymentStatus::Initiated->value)->latest('id')->first();
        if (!in_array($order->payment_method, ['manual_bkash', 'manual_nagad'], true) || $order->status !== OrderStatus::Pending || !$payment) {
            throw ValidationException::withMessages(['order' => __('This payment has already been handled.')]);
        }

        return $payment;
    }

    private function move(Order $order, ?User $staff, OrderStatus $status, ?OrderPaymentStatus $payment, string $note): void
    {
        $from = $order->status->value;
        $order->update(array_filter(['status' => $status, 'payment_status' => $payment]));
        $order->statusHistory()->create(['from_status' => $from, 'to_status' => $status->value, 'note' => $note, 'changed_by' => $staff?->id]);
    }

    /** Cancels the order and its parcels, and puts every piece back on sale. */
    private function release(Order $order, ?User $staff, string $note): void
    {
        // Parcels already cancelled have given their pieces back.
        Fulfilment::restock($order->items()->whereHas('shipment', fn ($q) => $q->where('status', '!=', ShipmentStatus::Cancelled->value))->get());
        foreach ($order->shipments()->where('status', '!=', ShipmentStatus::Cancelled->value)->get() as $shipment) {
            $from = $shipment->status->value;
            $shipment->update(['status' => ShipmentStatus::Cancelled, 'cancel_reason' => $note]);
            $shipment->statusHistory()->create(['from_status' => $from, 'to_status' => ShipmentStatus::Cancelled->value, 'note' => $note, 'changed_by' => $staff?->id]);
        }
        $this->move($order, $staff, OrderStatus::Cancelled, null, $note);
        OrderCoupons::release($order); // the coupon can be used again
        if ($order->payment_status !== OrderPaymentStatus::Paid) {
            CommissionDesk::returnDeposits($order); // a paid order gets everything back as a refund instead
            if ($order->payment_method === OnlinePayments::METHOD) {
                // A payment that didn't work must not cost the customer the price they agreed with the artist.
                \App\Models\Offer::where('order_id', $order->id)->where('status', \App\Models\Offer::USED)->get()
                    ->each(fn ($o) => $o->update(['status' => \App\Models\Offer::ACCEPTED, 'order_id' => null]));
            }
        }
    }
}
