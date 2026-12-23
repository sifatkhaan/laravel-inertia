<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\Shipment;
use App\Support\LocalNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the customer where their order is (step 3.7): placed, payment checked, going ahead, a parcel sent,
 * delivered or not, cancelled. Sent through the queue, only after the change is saved. Email only for now;
 * SMS joins later through via().
 */
class OrderUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public const PLACED = 'placed';

    public const PAYMENT_RECEIVED = 'payment_received';

    public const PAYMENT_NOT_FOUND = 'payment_not_found';

    public const CONFIRMED = 'confirmed';

    public const SHIPPED = 'shipped';

    public const DELIVERED = 'delivered';

    public const DELIVERY_FAILED = 'delivery_failed';

    public const PARCEL_CANCELLED = 'parcel_cancelled';

    public const CANCELLED = 'cancelled';

    public const NEW_CODE = 'new_code';

    public const UNPAID = 'unpaid';

    public const PAID_LATE = 'paid_late';

    public function __construct(
        public readonly Order $order,
        public readonly string $event,
        public readonly ?Shipment $shipment = null,
        public readonly ?string $reason = null,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** The message without the PDF; the bell uses its subject and link. */
    public function notice(object $notifiable): MailMessage
    {
        $order = $this->order->fresh(['items', 'shipments.artist']) ?? $this->order;
        $number = $order->number;
        $total = LocalNumber::taka($order->grand_total);
        $artist = $this->shipment?->artist?->display_name;
        $mail = (new MailMessage)->greeting(__('Hello :name,', ['name' => $notifiable->name]));

        $mail = match ($this->event) {
            self::PLACED => $mail->subject(__('We got your order :number', ['number' => $number]))
                ->line(__('Thank you! Your order :number for :total is placed.', ['number' => $number, 'total' => $total]))
                ->line($order->payment_method === 'cod'
                    ? __('We will call you soon to confirm it. Please keep the money ready for the delivery person.')
                    : __('We are checking your payment. Once it matches our statement, the artists are asked to send your order.')),
            self::PAYMENT_RECEIVED => $mail->subject(__('Payment received for :number', ['number' => $number]))
                ->line(__('Your payment of :total is received. The artists are now preparing your order.', ['total' => $total])),
            self::PAYMENT_NOT_FOUND => $mail->subject(__('We could not find your payment for :number', ['number' => $number]))
                ->line(__('We could not find your payment in our statement, so the order is cancelled.'))
                ->when(filled($this->reason), fn ($m) => $m->line(__('Reason: :reason', ['reason' => $this->reason])))
                ->line(__('If you did send the money, reply to this email with the Transaction ID and we will sort it out.')),
            self::UNPAID => $mail->subject(__('Your order :number was not paid', ['number' => $number]))
                ->line(__('We did not get an online payment for your order :number in time, so it is cancelled and the artworks are on sale again.', ['number' => $number]))
                ->line(__('If you still want them, you can order again. If money was taken from your account, it is found automatically and sent back.')),
            self::PAID_LATE => $mail->subject(__('We got your payment for :number too late', ['number' => $number]))
                ->line(__('Your online payment arrived after the order was cancelled, so we will send all of it back. You don\'t have to do anything.')),
            self::CONFIRMED => $mail->subject(__('Your order :number is confirmed', ['number' => $number]))
                ->line(__('Your order is confirmed. The artists are now preparing it.')),
            self::SHIPPED => ($this->shipment?->delivery_tier === 'white_glove'
                ? $mail->subject(__('A parcel of :number is coming by hand', ['number' => $number]))
                    ->line(__('The artwork from :artist will be handed to you in person on :time.', [
                        'artist' => $artist, 'time' => LocalNumber::date($this->shipment->handover_at, 'j F, g:i A')]))
                : $mail->subject(__('A parcel of :number is on the way', ['number' => $number]))
                    ->line(__('The parcel from :artist is with the courier.', ['artist' => $artist]))
                    ->line(__('Courier: :courier · Tracking number: :tracking', [
                        'courier' => $this->courierName($this->shipment?->courier), 'tracking' => $this->shipment?->tracking_number,
                    ])))
                ->when($this->code(), fn ($m) => $this->codeLines($m))
                ->when($order->payment_method === 'cod', fn ($m) => $m->line(__('Please keep the money ready for the delivery person.'))),
            self::NEW_CODE => $this->codeLines($mail->subject(__('Your new handover code for :number', ['number' => $number]))
                ->line(__('Here is a new handover code for the parcel from :artist. The old one no longer works.', ['artist' => $artist]))),
            self::DELIVERED => $mail->subject(__('A parcel of :number is delivered', ['number' => $number]))
                ->line(__('The parcel from :artist has been delivered. We hope you love it!', ['artist' => $artist]))
                ->line(__('If anything arrived damaged, reply to this email within 3 days with photos.')),
            self::DELIVERY_FAILED => $mail->subject(__('The courier could not deliver a parcel of :number', ['number' => $number]))
                ->line(__('The courier could not deliver the parcel from :artist. They will try again or call you.', ['artist' => $artist]))
                ->line(__('Please keep your phone on, or reply to this email if the address needs a change.')),
            self::PARCEL_CANCELLED => $mail->subject(__('A parcel of :number is cancelled', ['number' => $number]))
                ->line(__('Sorry, the artist :artist could not send their part of your order, so that parcel is cancelled. The rest of your order is still coming.', ['artist' => $artist]))
                ->when($order->payment_status->value === 'paid', fn ($m) => $m->line(__('We will send back the money for that parcel; the team will contact you.'))),
            default => $mail->subject(__('Your order :number is cancelled', ['number' => $number]))
                ->line(__('Your order :number is cancelled.', ['number' => $number]))
                ->when(filled($this->reason), fn ($m) => $m->line(__('Reason: :reason', ['reason' => $this->reason])))
                ->when($order->payment_status->value === 'paid', fn ($m) => $m->line(__('We will send your money back; the team will contact you.'))),
        };

        return $mail->action(__('See your order'), route('orders.show', $number));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->notice($notifiable);
        $order = $this->order->fresh() ?? $this->order;

        // Once the order goes ahead, the invoice comes with the email as a PDF (only ever to the order's own customer).
        if (in_array($this->event, [self::PAYMENT_RECEIVED, self::CONFIRMED], true) && (int) $notifiable->getKey() === (int) $order->user_id) {
            try {
                $mail->attachData(\App\Services\Pdf::invoice($order, $notifiable), "invoice-{$order->number}.pdf", ['mime' => 'application/pdf']);
            } catch (\Throwable $e) {
                report($e); // the email still goes; the invoice is on the order page
            }
        }

        return $mail;
    }

    private function courierName(?string $courier): string
    {
        return ['pathao' => 'Pathao', 'steadfast' => 'Steadfast'][$courier] ?? __('Other courier');
    }

    /** The handover code of a valuable parcel, read when the email is written (it may have been renewed). */
    private function code(): ?string
    {
        return $this->shipment ? Shipment::whereKey($this->shipment->id)->first()?->handover_code : null;
    }

    private function codeLines(MailMessage $mail): MailMessage
    {
        return $mail->line(__('Your handover code: **:code**', ['code' => $this->code()]))
            ->line(__('Open the parcel and check the artwork first. Give this code only when you are happy with it. Our team will never ask for it on the phone.'));
    }
}
