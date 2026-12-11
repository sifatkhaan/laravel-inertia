<?php

namespace App\Notifications;

use App\Models\CopyrightReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Copyright reports (step 5.2). The claim is never copied into an email, and the artist is never told who
 * reported them.
 */
class CopyrightUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    /** To the team: a new report. */
    public const NEW = 'new';

    /** To the reporter: the outcome. */
    public const UPHELD = 'upheld';

    public const DISMISSED = 'dismissed';

    /** To the artist: their artwork was taken down. */
    public const TAKEN_DOWN = 'taken_down';

    public function __construct(public readonly string $event, public readonly CopyrightReport $report)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->report->loadMissing('artwork');
        $title = $r->artwork?->translated('title') ?? '';
        $number = 'CR-' . str_pad((string) $r->id, 5, '0', STR_PAD_LEFT);
        $mail = new MailMessage;

        return match ($this->event) {
            self::NEW => $mail->subject(__('New copyright report: :title', ['title' => $title]))
                ->line(__('Someone reported “:title” as a copy of their work (:number). Please look into it.', ['title' => $title, 'number' => $number]))
                ->action(__('See copyright reports'), route('admin.copyright.index')),
            self::UPHELD => $mail->subject(__('Your copyright report :number', ['number' => $number]))
                ->line(__('Thank you. We looked into your report about “:title” and took the artwork off the shop.', ['title' => $title]))
                ->line(__('Our note: :note', ['note' => $r->resolution_note])),
            self::DISMISSED => $mail->subject(__('Your copyright report :number', ['number' => $number]))
                ->line(__('We looked into your report about “:title” and did not find enough to take it down.', ['title' => $title]))
                ->line(__('Our note: :note', ['note' => $r->resolution_note]))
                ->line(__('If you have more proof, you can report it again.')),
            default => $mail->subject(__('Your artwork :title was taken down', ['title' => $title]))
                ->line(__('After a copyright report, our team found that “:title” is not your own work, and took it off the shop.', ['title' => $title]))
                ->line(__('Our note: :note', ['note' => $r->resolution_note]))
                ->line(__('If you think this is a mistake, please contact us with proof that the work is yours.')),
        };
    }
}
