<?php

namespace App\Notifications;

use App\Models\Order;
use App\Support\LocalNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A new order the shop team has to act on: check a bKash/Nagad payment or call to confirm cash on delivery. */
class NewOrderForStaff extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Order $order)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $o = $this->order;
        $cod = $o->payment_method === 'cod';

        return (new MailMessage)
            ->subject(__('New order :number (:total)', ['number' => $o->number, 'total' => LocalNumber::taka($o->grand_total)]))
            ->line($cod ? __('Cash on delivery: call the customer to confirm it.') : ($o->payment_method === \App\Services\OnlinePayments::METHOD
                ? __('Paid online. There is nothing to check; the artists have been told.') : __('Paid by :wallet: check the payment in the statement.', [
                'wallet' => ['manual_bkash' => 'bKash', 'manual_nagad' => 'Nagad'][$o->payment_method] ?? $o->payment_method,
            ])))
            ->action(__('Open the order'), route('admin.orders.show', $o->id));
    }
}
