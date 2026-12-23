<?php

namespace App\Notifications;

use App\Models\Order;
use App\Services\OnlinePayments;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Online money that needs a person (step 6.2): flagged as risky, paid twice, the wrong amount, or too late. */
class OnlinePaymentForStaff extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Order $order, public readonly string $issue)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('An online payment for :number needs you', ['number' => $this->order->number]))
            ->line(match ($this->issue) {
                OnlinePayments::RISK => __('SSLCommerz marked this payment as risky. Check with the customer, then accept or refuse it. The order waits until then.'),
                OnlinePayments::TWICE => __('The customer paid twice for this order. Send the second payment back.'),
                OnlinePayments::AMOUNT => __('The amount that arrived is not the amount we asked for. Look at it in the SSLCommerz panel.'),
                default => __('The money arrived after the order was cancelled. Send it back from “Returns and refunds”.'),
            })
            ->action(__('Open the order'), route('admin.orders.show', $this->order->id));
    }
}
