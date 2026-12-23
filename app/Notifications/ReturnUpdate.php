<?php

namespace App\Notifications;

use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Support\LocalNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Returns and refunds (step 4.3): the team hears of a new return, the artist of a return on their artwork and
 * how it ended, the customer of each decision and of the money sent back. Refund numbers are never in an
 * email, only their last 4 digits.
 */
class ReturnUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public const REQUESTED = 'requested';

    public const ARTIST_REQUESTED = 'artist_requested';

    public const APPROVED = 'approved';

    public const ARTIST_APPROVED = 'artist_approved';

    public const REJECTED = 'rejected';

    public const ARTIST_REJECTED = 'artist_rejected';

    public const REFUNDED = 'refunded';

    public const ARTIST_REFUNDED = 'artist_refunded';

    public const CANCELLED_REFUNDED = 'cancelled_refunded';

    public function __construct(public readonly string $event, public readonly ReturnRequest|Refund $subject)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->subject instanceof Refund) {
            $f = $this->subject->loadMissing('shipment.order');
            $order = $f->shipment->order;

            return (new MailMessage)
                ->subject(__('We sent back :amount for order :number', ['amount' => LocalNumber::taka($f->amount), 'number' => $order->number]))
                ->line(__('A parcel of your order was cancelled, so we sent back :amount to :account.', [
                    'amount' => LocalNumber::taka($f->amount), 'account' => ReturnRequest::mask($f->refund_to_type, $f->refund_to_number) ?? __('the way you paid')]))
                ->line(__('Transaction ID: :reference', ['reference' => $f->gateway_refund_id]))
                ->action(__('See your order'), route('orders.show', $order->number));
        }

        $r = $this->subject->loadMissing(['orderItem.order', 'refunds']);
        $item = $r->orderItem;
        $number = $item->order->number;
        $title = $item->title;
        $amount = LocalNumber::taka((float) $r->refund_amount);
        $toOrder = route('orders.show', $number);
        $toArtist = route('artist.orders.show', $item->shipment_id);

        return match ($this->event) {
            self::REQUESTED => (new MailMessage)
                ->subject(__('Return asked for: :title (:number)', ['title' => $title, 'number' => $number]))
                ->line(__('Reason: :note', ['note' => __(self::reason($r->reason))]))
                ->action(__('Open returns'), route('admin.returns.index')),
            self::ARTIST_REQUESTED => (new MailMessage)
                ->subject(__('A buyer wants to return :title', ['title' => $title]))
                ->line(__('Reason: :note', ['note' => __(self::reason($r->reason))]))
                ->line(__('Our team will look into it. Until then, the money for this sale is held.'))
                ->action(__('See the order'), $toArtist),
            self::APPROVED => (new MailMessage)
                ->subject(__('Your return of :title is accepted', ['title' => $title]))
                ->line(__('We will refund :amount to :account.', ['amount' => $amount, 'account' => $r->maskedRefundTo()]))
                ->line($r->needs_return
                    ? __('Please keep the artwork safe in its packing. Our team will call you to collect it, and we pay the courier; the money is sent once it is back.')
                    : __('You do not need to send it back. The money is sent soon.'))
                ->when($r->decision_note, fn ($m) => $m->line(__('Note from our team: :note', ['note' => $r->decision_note])))
                ->action(__('See your order'), $toOrder),
            self::ARTIST_APPROVED => (new MailMessage)
                ->subject(__('A return of :title was accepted', ['title' => $title]))
                ->line(__('The buyer will be refunded :amount.', ['amount' => $amount]))
                ->line($r->needs_return ? __('The artwork is being collected from the buyer.') : __('The artwork is not coming back.'))
                ->action(__('See the order'), $toArtist),
            self::REJECTED, self::ARTIST_REJECTED => (new MailMessage)
                ->subject(__('The return of :title was not accepted', ['title' => $title]))
                ->line(__('Reason: :note', ['note' => $r->decision_note]))
                ->when($this->event === self::ARTIST_REJECTED, fn ($m) => $m->line(__('The money for this sale is no longer held for the return.')))
                ->action($this->event === self::REJECTED ? __('See your order') : __('See the order'), $this->event === self::REJECTED ? $toOrder : $toArtist),
            self::REFUNDED => (new MailMessage)
                ->subject(__('We sent back :amount for :title', ['amount' => $amount, 'title' => $title]))
                ->line(__('The money was sent to :account.', ['account' => $r->maskedRefundTo()]))
                ->line(__('Transaction ID: :reference', ['reference' => $r->refunds->last()?->gateway_refund_id]))
                ->action(__('See your order'), $toOrder),
            default => (new MailMessage)
                ->subject(__('The buyer of :title was refunded', ['title' => $title]))
                ->line(__('The buyer was refunded :amount. Your share of it has come out of your earnings.', ['amount' => $amount]))
                ->action(__('See earnings'), route('artist.earnings')),
        };
    }

    public static function reason(?string $reason): string
    {
        return match ($reason) {
            'damaged' => 'It arrived damaged',
            'not_as_described' => 'It is not as described',
            'wrong_item' => 'I got the wrong artwork',
            default => 'Something else',
        };
    }
}
