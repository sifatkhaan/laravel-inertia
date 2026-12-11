<?php

namespace App\Notifications;

use App\Models\ArtworkQuestion;
use App\Models\Review;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reviews and questions (step 5.1). Emails never copy what was written (it is read on the site, where contact
 * details are hidden), and never show a buyer's full name.
 */
class FeedbackUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    /** To the team: a review to check. */
    public const REVIEW_NEW = 'review_new';

    /** To the buyer: their review is shown, or hidden (with the reason). */
    public const REVIEW_PUBLISHED = 'review_published';

    public const REVIEW_HIDDEN = 'review_hidden';

    /** To the artist: a review of their work is shown. */
    public const REVIEW_FOR_ARTIST = 'review_for_artist';

    /** To the buyer: the artist replied. */
    public const REVIEW_REPLIED = 'review_replied';

    /** To the artist: a question to answer. */
    public const QUESTION_NEW = 'question_new';

    /** To the asker: the artist answered. */
    public const QUESTION_ANSWERED = 'question_answered';

    public function __construct(public readonly string $event, public readonly Review|ArtworkQuestion $subject)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $s = $this->subject->loadMissing('artwork');
        $title = $s->artwork?->translated('title') ?? '';
        $url = $s->artwork?->publicUrl() ?? route('index');
        $mail = new MailMessage;

        return match ($this->event) {
            self::REVIEW_NEW => $mail->subject(__('New review to check: :title', ['title' => $title]))
                ->line(__('A buyer reviewed “:title” (:stars of 5). Please check it before it is shown.', ['title' => $title, 'stars' => $s->rating]))
                ->action(__('Check reviews'), route('admin.feedback.index')),
            self::REVIEW_PUBLISHED => $mail->subject(__('Your review of :title is shown', ['title' => $title]))
                ->line(__('Thank you! Your review of “:title” is now on the artwork page.', ['title' => $title]))
                ->action(__('See the artwork'), $url),
            self::REVIEW_HIDDEN => $mail->subject(__('Your review of :title is not shown', ['title' => $title]))
                ->line(__('We could not show your review of “:title”.', ['title' => $title]))
                ->line(__('Reason: :note', ['note' => $s->hidden_reason]))
                ->line(__('If you think this is a mistake, please contact us.')),
            self::REVIEW_FOR_ARTIST => $mail->subject(__('New review of :title', ['title' => $title]))
                ->line(__('A buyer reviewed “:title”: :stars of 5. You can reply on your dashboard.', ['title' => $title, 'stars' => $s->rating]))
                ->action(__('See reviews'), route('artist.feedback.index')),
            self::REVIEW_REPLIED => $mail->subject(__('The artist replied to your review of :title', ['title' => $title]))
                ->line(__('The artist replied to your review of “:title”.', ['title' => $title]))
                ->action(__('Read the reply'), $url . '#reviews'),
            self::QUESTION_NEW => $mail->subject(__('New question about :title', ['title' => $title]))
                ->line(__('Someone asked a question about “:title”. Your answer will show on the artwork page.', ['title' => $title]))
                ->action(__('Answer the question'), route('artist.feedback.index', ['tab' => 'questions'])),
            default => $mail->subject(__('Your question about :title was answered', ['title' => $title]))
                ->line(__('The artist answered your question about “:title”.', ['title' => $title]))
                ->action(__('Read the answer'), $url . '#questions'),
        };
    }
}
