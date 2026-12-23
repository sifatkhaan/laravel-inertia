<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Emails about deleting an account: to the person, and to the team (without saying who; that is in the admin panel). */
class AccountDeletionUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public const ASKED = 'asked';

    public const FOR_TEAM = 'for_team';

    public const DONE = 'done';

    public function __construct(public readonly string $event)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return match ($this->event) {
            self::ASKED => (new MailMessage)
                ->subject(__('You asked us to delete your account'))
                ->line(__('We got your request. We delete the account once nothing is open on it, such as an order or a refund.'))
                ->line(__('If this wasn\'t you, take the request back on your profile and change your password.'))
                ->action(__('My profile'), route('profile.edit')),
            self::FOR_TEAM => (new MailMessage)
                ->subject(__('Someone asked for their account to be deleted'))
                ->action(__('Open the requests'), route('admin.deletions.index')),
            default => (new MailMessage)
                ->subject(__('Your account is deleted'))
                ->line(__('Your profile, addresses, saved artworks and messages to our team are removed. Order and payment records stay as long as the law asks.')),
        };
    }
}
