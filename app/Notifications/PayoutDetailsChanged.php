<?php

namespace App\Notifications;

use App\Models\PayoutMethod;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent whenever payout details are added or changed, so the artist notices if it was not them. */
class PayoutDetailsChanged extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $methodName,
        private readonly string $maskedNumber,
        private readonly ?string $ip,
    ) {}

    public static function for(PayoutMethod $method, ?string $ip): self
    {
        return new self($method->type, $method->maskedNumber(), $ip);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your payout details were changed'))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('The account where Borno Bilash sends your money was just set to: :method :number.', [
                'method' => __(self::label($this->methodName)), 'number' => $this->maskedNumber,
            ]))
            ->line(__('Time: :time. IP address: :ip.', ['time' => now()->format('d M Y, H:i'), 'ip' => $this->ip ?? '—']))
            ->line(__('If you did not do this, change your password at once and contact us. No money will be sent to a new account until it is checked.'))
            ->action(__('Change password'), route('profile.edit'));
    }

    public static function label(string $type): string
    {
        return ['bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket', 'bank' => 'Bank account'][$type] ?? $type;
    }
}
