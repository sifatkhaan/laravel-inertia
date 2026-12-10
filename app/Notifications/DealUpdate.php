<?php

namespace App\Notifications;

use App\Models\Conversation;
use App\Models\Offer;
use App\Models\ViewingAppointment;
use App\Support\LocalNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails about talking and dealing on the platform (step 3.9): a new message, a price offer and its answer,
 * a viewing request and its answer. Messages are never copied into the email (they could hold what was
 * hidden, and email is outside the platform): it only says there is one, with a link.
 */
class DealUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public const MESSAGE = 'message';

    public const OFFER_NEW = 'offer_new';

    public const OFFER_ACCEPTED = 'offer_accepted';

    public const OFFER_REJECTED = 'offer_rejected';

    /** To the customer: the artist answered with one final price. */
    public const OFFER_COUNTERED = 'offer_countered';

    /** To the artist: the customer took the final price, or turned it down. */
    public const OFFER_COUNTER_ACCEPTED = 'offer_counter_accepted';

    public const OFFER_COUNTER_DECLINED = 'offer_counter_declined';

    public const VIEWING_NEW = 'viewing_new';

    public const VIEWING_CONFIRMED = 'viewing_confirmed';

    public const VIEWING_DECLINED = 'viewing_declined';

    public const VIEWING_CANCELLED = 'viewing_cancelled';

    public function __construct(public readonly string $event, public readonly Model $subject)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting(__('Hello :name,', ['name' => $notifiable->name]));

        return match (true) {
            $this->subject instanceof Conversation => $this->message($mail, $this->subject->fresh(['artist', 'customer']) ?? $this->subject, $notifiable),
            $this->subject instanceof Offer => $this->offer($mail, $this->subject->fresh(['variant.artwork']) ?? $this->subject),
            default => $this->viewing($mail, $this->subject->fresh(['artwork', 'artist']) ?? $this->subject),
        };
    }

    private function message(MailMessage $mail, Conversation $c, object $to): MailMessage
    {
        $toCustomer = (int) $to->id === (int) $c->user_id;
        $from = $toCustomer ? $c->artist?->display_name : self::shortName($c->customer?->name);

        return $mail->subject(__('New message from :name', ['name' => $from]))
            ->line(__(':name sent you a message on Borno Bilash.', ['name' => $from]))
            ->line(__('Please reply on the site. For your safety, keep talking and paying on Borno Bilash.'))
            ->action(__('Read the message'), $toCustomer ? route('messages.show', $c->id) : route('artist.messages.show', $c->id));
    }

    private function offer(MailMessage $mail, Offer $o): MailMessage
    {
        $title = $o->variant?->artwork?->translated('title') ?? '';
        $amount = LocalNumber::taka($o->amount);

        return match ($this->event) {
            self::OFFER_NEW => $mail->subject(__('New offer of :amount for :title', ['amount' => $amount, 'title' => $title]))
                ->line(__('A customer offered :amount for “:title” (your price is :price).', ['amount' => $amount, 'title' => $title, 'price' => LocalNumber::taka($o->list_price)]))
                ->line(__('Please accept or decline it by :time.', ['time' => LocalNumber::date($o->expires_at, 'j F, g:i A')]))
                ->action(__('See the offer'), route('artist.offers.index')),
            self::OFFER_COUNTERED => $mail->subject(__('The artist\'s final price for :title', ['title' => $title]))
                ->line(__('You offered :amount for “:title”. The artist can\'t go that low, but offers a final price of :final.', [
                    'amount' => $amount, 'title' => $title, 'final' => LocalNumber::taka($o->counter_amount)]))
                ->when($o->note, fn ($m) => $m->line(__('The artist wrote: :note', ['note' => $o->note])))
                ->line(__('Accept or decline it by :time. This is the artist\'s only final price, and you can\'t make another offer on this artwork.', ['time' => LocalNumber::date($o->expires_at, 'j F, g:i A')]))
                ->action(__('Answer the final price'), route('offers.index')),
            self::OFFER_COUNTER_ACCEPTED => $mail->subject(__('Your final price for :title was accepted', ['title' => $title]))
                ->line(__('The customer accepted your final price of :final for “:title”. They have two days to buy it.', ['final' => LocalNumber::taka($o->counter_amount), 'title' => $title]))
                ->action(__('See the offer'), route('artist.offers.index')),
            self::OFFER_COUNTER_DECLINED => $mail->subject(__('Your final price for :title was declined', ['title' => $title]))
                ->line(__('The customer declined your final price of :final for “:title”. The bargaining on this piece has ended; it stays in the shop at its price.', ['final' => LocalNumber::taka($o->counter_amount), 'title' => $title]))
                ->action(__('See the offer'), route('artist.offers.index')),
            self::OFFER_ACCEPTED => $mail->subject(__('Your offer for :title was accepted', ['title' => $title]))
                ->line(__('Good news! The artist accepted your offer of :amount for “:title”.', ['amount' => $amount, 'title' => $title]))
                ->line(__('Buy it at this price by :time. After that the offer ends.', ['time' => LocalNumber::date($o->expires_at, 'j F, g:i A')]))
                ->action(__('Buy at this price'), route('offers.index')),
            default => $mail->subject(__('Your offer for :title was declined', ['title' => $title]))
                ->line(__('The artist could not accept your offer of :amount for “:title”.', ['amount' => $amount, 'title' => $title]))
                ->when($o->note, fn ($m) => $m->line(__('The artist wrote: :note', ['note' => $o->note])))
                ->action(__('See the artwork'), $o->variant?->artwork?->publicUrl() ?? route('index')),
        };
    }

    private function viewing(MailMessage $mail, ViewingAppointment $v): MailMessage
    {
        $title = $v->artwork?->translated('title') ?? '';

        return match ($this->event) {
            self::VIEWING_NEW => $mail->subject(__('Viewing request for :title', ['title' => $title]))
                ->line(__('A customer would like to see “:title” in person, around :time.', ['title' => $title, 'time' => LocalNumber::date($v->preferred_at, 'j F, g:i A')]))
                ->action(__('Answer the request'), route('artist.viewings.index')),
            self::VIEWING_CONFIRMED => $mail->subject(__('Your viewing of :title is confirmed', ['title' => $title]))
                ->line(__('See “:title” on :time.', ['title' => $title, 'time' => LocalNumber::date($v->scheduled_at, 'j F, g:i A')]))
                ->line(__('Place: :place', ['place' => $v->place]))
                ->line(__('If you like it, buy it on Borno Bilash: your money is held safely until you have it.'))
                ->action(__('See your viewings'), route('viewings.index')),
            self::VIEWING_DECLINED => $mail->subject(__('Your viewing of :title could not be arranged', ['title' => $title]))
                ->when($v->reply, fn ($m) => $m->line(__('The artist wrote: :note', ['note' => $v->reply])))
                ->line(__('You can still ask a question or buy it on the site.'))
                ->action(__('See the artwork'), $v->artwork?->publicUrl() ?? route('index')),
            default => $mail->subject(__('Viewing of :title cancelled', ['title' => $title]))
                ->line(__('The customer cancelled the viewing of “:title”.', ['title' => $title]))
                ->action(__('See your viewings'), route('artist.viewings.index')),
        };
    }

    /** "Nila Rahman" → "Nila R.", so artists don't get customers' full names. */
    public static function shortName(?string $name): string
    {
        $parts = preg_split('/\s+/u', trim((string) $name)) ?: [];
        if (!$parts || $parts[0] === '') {
            return __('A customer');
        }

        return count($parts) > 1 ? $parts[0] . ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : $parts[0];
    }
}
