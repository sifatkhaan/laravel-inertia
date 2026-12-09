<?php

namespace App\Notifications;

use App\Models\Artwork;
use App\Services\ArtworkReview;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the artist what the team decided about an artwork (step 2.5). Sent through the queue. */
class ArtworkReviewed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Artwork $artwork,
        public readonly string $event,
        public readonly ?string $message = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $title = $this->artwork->translated('title');
        $mail = (new MailMessage)->greeting(__('Hello :name,', ['name' => $notifiable->name]));

        return match ($this->event) {
            ArtworkReview::APPROVED => $mail->subject(__('":title" is now on sale', ['title' => $title]))
                ->line(__('Good news: your artwork ":title" has been approved and is now in the shop.', ['title' => $title]))
                ->when(filled($this->message), fn ($m) => $m->line(__('A note from our team:'))->line($this->message))
                ->action(__('See it in the shop'), route('items.show', $this->artwork->id)),
            ArtworkReview::CHANGES => $mail->subject(__('Please change a few things in ":title"', ['title' => $title]))
                ->line(__('Our team looked at ":title" and asks for some changes before it can go on sale:', ['title' => $title]))
                ->line($this->message ?? '')
                ->line(__('Make the changes, then send it for review again.'))
                ->action(__('Open the artwork'), route('artist.artworks.edit', $this->artwork->id)),
            default => $mail->subject(__('About your artwork ":title"', ['title' => $title]))
                ->line(__('Your artwork ":title" was not accepted for the shop. The reason:', ['title' => $title]))
                ->line($this->message ?? '')
                ->line(__('Please reply to this email if you think this is a mistake.')),
        };
    }
}
