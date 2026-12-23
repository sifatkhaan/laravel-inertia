<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells someone they were made a moderator, or no longer are. */
class TeamAccessChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly bool $added)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->added
            ? (new MailMessage)
                ->subject(__('You are now a moderator'))
                ->line(__('You can use the admin panel to check artworks, reviews, messages and pages. Each sign-in asks for a code sent to this email.'))
                ->action(__('Open the admin panel'), route('admin.dashboard'))
            : (new MailMessage)
                ->subject(__('You are no longer a moderator'))
                ->line(__('Your account stays, but the admin panel is closed to it.'));
    }
}
