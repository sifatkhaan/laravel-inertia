<?php

namespace App\Notifications;

use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the team a message came from the Contact page. The message itself stays in the admin panel. */
class NewContactMessage extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ContactMessage $message)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('New message from the Contact page'))
            ->line(__('Someone wrote to the team about: :topic.', ['topic' => __(ucfirst($this->message->topic))]))
            ->action(__('Read it'), route('admin.contact.index'));
    }
}
