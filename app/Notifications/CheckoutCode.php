<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The 6-digit code that proves a guest owns the email they want to order with. Sent at once, not queued. */
class CheckoutCode extends Notification
{
    public function __construct(public readonly string $code, public readonly int $minutes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your code to finish the order'))
            ->line(__('Use this code to finish your order on :site:', ['site' => config('app.name')]))
            ->line('**' . $this->code . '**')
            ->line(__('It works for :minutes minutes. Never share it with anyone, not even with our team.', [
                'minutes' => app()->getLocale() === 'bn' ? strtr((string) $this->minutes, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']) : $this->minutes,
            ]))
            ->line(__('If you did not ask for it, you can ignore this email.'));
    }
}
