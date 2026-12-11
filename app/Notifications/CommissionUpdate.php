<?php

namespace App\Notifications;

use App\Models\CommissionRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * News about a custom artwork request (step 5.5), to the customer or the artist. The request's text is not
 * copied into the email; the link opens it after sign-in.
 */
class CommissionUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public const REQUESTED = 'requested';      // to the artist

    public const QUOTED = 'quoted';            // to the customer

    public const DECLINED = 'declined';        // to the customer

    public const ACCEPTED = 'accepted';        // to the artist

    public const CANCELLED = 'cancelled';      // to the other side

    public const READY = 'ready';              // to the customer

    public const ACCEPTED_DEPOSIT = 'accepted_deposit'; // to the artist: accepted, advance not paid yet

    public const DEPOSIT_RECEIVED = 'deposit_received'; // to the customer

    public const DEPOSIT_NOT_FOUND = 'deposit_not_found'; // to the customer

    public const DEPOSIT_REFUNDED = 'deposit_refunded'; // to the customer

    public function __construct(public readonly CommissionRequest $request, public readonly string $event, public readonly bool $toArtist = false, public readonly ?string $reason = null)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->request->loadMissing('artist', 'artwork');
        $artist = $r->artist?->display_name ?? '';
        $url = $this->toArtist ? route('artist.commissions.index') : route('commissions.index');
        [$subject, $line] = match ($this->event) {
            self::REQUESTED => [__('New custom artwork request'), __('A customer has asked you to make an artwork for them. Read it and send a price, or say no.')],
            self::QUOTED => [__(':artist sent a price for your custom artwork', ['artist' => $artist]), __(':artist can make it for :price in about :days days. Accept the price to let them start.', ['artist' => $artist, 'price' => \App\Support\LocalNumber::taka((float) $r->quote_price), 'days' => $r->quote_days])],
            self::DECLINED => [__(':artist can\'t take your custom request', ['artist' => $artist]), __(':artist is not able to make this artwork.', ['artist' => $artist])],
            self::ACCEPTED => [__('Your price was accepted'), __('The customer accepted your price. You can start the artwork. When it is finished, add it as a new artwork and link it to this request.')],
            self::CANCELLED => [__('A custom artwork request was cancelled'), __('The request was cancelled.')],
            self::ACCEPTED_DEPOSIT => [__('Your price was accepted'), __('The customer accepted your price. Please wait: we will tell you when their advance is checked, and then you can start.')],
            self::DEPOSIT_RECEIVED => [__('We got your advance'), __('Your advance of :amount is checked. :artist can start your artwork now.', ['amount' => \App\Support\LocalNumber::taka((float) $r->deposit_amount), 'artist' => $artist])],
            self::DEPOSIT_NOT_FOUND => [__('We could not find your advance'), __('We could not find your advance payment. Reason: :reason. Please check it and send it again within 2 days.', ['reason' => $this->reason ?? '—'])],
            self::DEPOSIT_REFUNDED => [__('Your advance was sent back'), __('We sent your advance of :amount back to the number you paid from. The transaction ID is on the request page.', ['amount' => \App\Support\LocalNumber::taka((float) $r->deposit_amount)])],
            self::READY => [__('Your custom artwork is ready'), __(':artist has finished your artwork. Only you can see and buy it.', ['artist' => $artist])],
        };

        return (new MailMessage)->subject($subject)->line($line)
            ->action($this->event === self::READY && $r->artwork ? __('See the artwork') : __('Open the request'),
                $this->event === self::READY && $r->artwork ? $r->artwork->publicUrl() : $url);
    }
}
