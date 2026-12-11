<?php

namespace App\Notifications;

use App\Support\LocalNumber;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The 6-digit code a team member types after the password (step 6.4). Sent at once, never queued. */
class StaffLoginCode extends Notification
{
    public function __construct(public readonly string $code, public readonly int $minutes, public readonly ?string $ip) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your sign-in code for the admin panel'))
            ->line(__('Someone signed in to your team account with the right password. To finish, type this code:'))
            ->line('**' . $this->code . '**')
            ->line(__('It works for :minutes minutes. Never share it with anyone, not even with our team.', ['minutes' => LocalNumber::digits($this->minutes)]))
            ->line(__('Sign-in from IP address :ip.', ['ip' => $this->ip ?? '—']))
            ->line(__('If this was not you, change your password at once and tell the site owner.'));
    }
}
