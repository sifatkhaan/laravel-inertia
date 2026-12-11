<?php

namespace App\Notifications;

use App\Models\Artwork;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To a follower: an artist they follow put new work on sale (step 5.3). */
class NewWorkFromArtist extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Artwork $artwork)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $artwork = $this->artwork->loadMissing('artist');
        $name = $artwork->artist?->display_name ?? '';
        $title = $artwork->translated('title');

        return (new MailMessage)
            ->subject(__('New work by :artist: :title', ['artist' => $name, 'title' => $title]))
            ->line(__(':artist, whom you follow, has a new artwork on sale: “:title”.', ['artist' => $name, 'title' => $title]))
            ->action(__('See the artwork'), $artwork->publicUrl())
            ->line(__('You get this because you follow :artist. You can stop these emails on your Following page.', ['artist' => $name]))
            ->line(route('following.index'));
    }
}
