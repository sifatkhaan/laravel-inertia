<?php

namespace App\Notifications;

use App\Models\Shipment;
use App\Support\LocalNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an artist about a parcel they have to send (step 3.7): a new one, a reminder before the time runs out,
 * or that it was cancelled. Never includes the customer's name, phone or address: those stay in the panel.
 */
class ParcelForArtist extends Notification implements ShouldQueue
{
    use Queueable;

    public const NEW = 'new';

    public const REMINDER = 'reminder';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    public function __construct(public readonly Shipment $shipment, public readonly string $event)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $s = $this->shipment->fresh(['order', 'items']) ?? $this->shipment;
        $number = $s->order->number;
        $deadline = LocalNumber::date($s->confirm_by, 'j F, g:i A');
        $mail = (new MailMessage)->greeting(__('Hello :name,', ['name' => $notifiable->name]));

        $mail = match ($this->event) {
            self::NEW => $mail->subject(__('New order :number: please confirm', ['number' => $number]))
                ->line(__('Someone bought your work! Order :number: :count piece(s), you get :amount.', [
                    'number' => $number, 'count' => LocalNumber::digits($s->items->sum('quantity')), 'amount' => LocalNumber::taka($s->items->sum('artist_earning')),
                ]))
                ->line(__('Please confirm by :time that you can send it, or the order is cancelled.', ['time' => $deadline])),
            self::REMINDER => $mail->subject(__('Reminder: confirm order :number', ['number' => $number]))
                ->line(__('You have not confirmed order :number yet. Please confirm by :time, or it is cancelled.', ['number' => $number, 'time' => $deadline])),
            self::EXPIRED => $mail->subject(__('Order :number was cancelled', ['number' => $number]))
                ->line(__('Order :number was not confirmed in time, so it is cancelled and your artwork is on sale again.', ['number' => $number])),
            default => $mail->subject(__('Order :number was cancelled', ['number' => $number]))
                ->line(__('Order :number was cancelled. Please do not send it. If you already packed it, keep it safe; your artwork is on sale again.', ['number' => $number])),
        };

        return $mail->action(__('Open the order'), route('artist.orders.show', $s->id));
    }
}
