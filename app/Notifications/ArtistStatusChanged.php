<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the artist what the team decided about their application or account. Sent through the queue. */
class ArtistStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const SUSPENDED = 'suspended';

    public const REINSTATED = 'reinstated';

    public function __construct(
        public readonly string $event,
        public readonly ?string $reason = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting(__('Hello :name,', ['name' => $notifiable->name]));

        return match ($this->event) {
            self::APPROVED => $mail->subject(__('Welcome to Borno Bilash as an artist'))
                ->line(__('Good news: your artist application has been approved.'))
                ->line(__('You will be able to add your artworks from your artist dashboard.'))
                ->action(__('See your application'), route('artist.apply.status')),
            self::REJECTED => $mail->subject(__('About your artist application'))
                ->line(__('Your artist application was not approved this time. The reason:'))
                ->line($this->reason ?? '')
                ->line(__('You can update your application and send it again.'))
                ->action(__('Update your application'), route('artist.apply.resume')),
            self::SUSPENDED => $mail->subject(__('Your artist account is suspended'))
                ->line(__('Your artist account on Borno Bilash has been suspended. The reason:'))
                ->line($this->reason ?? '')
                ->line(__('Please reply to this email if you think this is a mistake.')),
            default => $mail->subject(__('Your artist account is active again'))
                ->line(__('Your artist account on Borno Bilash is active again.'))
                ->action(__('See your application'), route('artist.apply.status')),
        };
    }
}
