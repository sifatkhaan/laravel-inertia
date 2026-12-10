<?php

namespace App\Notifications;

use App\Models\Payout;
use App\Support\LocalNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Withdrawals (step 4.2): the team hears of a new request; the artist hears when it is sent or turned down.
 * The account number is never in an email, only its last 4 digits.
 */
class PayoutUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public const REQUESTED = 'requested';

    public const PAID = 'paid';

    public const REJECTED = 'rejected';

    public function __construct(public readonly string $event, public readonly Payout $payout)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->payout->loadMissing(['artist', 'method']);
        $amount = LocalNumber::taka($p->amount);
        $account = $p->method ? strtoupper($p->method->type) . ' ' . $p->method->maskedNumber() : '';

        return match ($this->event) {
            self::REQUESTED => (new MailMessage)
                ->subject(__('Withdrawal request: :amount for :artist', ['amount' => $amount, 'artist' => $p->artist->display_name]))
                ->line(__(':artist asked to withdraw :amount to :account.', ['artist' => $p->artist->display_name, 'amount' => $amount, 'account' => $account]))
                ->action(__('Open withdrawals'), route('admin.payouts.index')),
            self::PAID => (new MailMessage)
                ->subject(__('We sent you :amount', ['amount' => $amount]))
                ->line(__('Your withdrawal of :amount was sent to :account.', ['amount' => $amount, 'account' => $account]))
                ->line(__('Transaction ID: :reference', ['reference' => $p->external_reference]))
                ->action(__('See earnings'), route('artist.earnings')),
            default => (new MailMessage)
                ->subject(__('Your withdrawal of :amount was not sent', ['amount' => $amount]))
                ->line(__('The money is back in your balance.'))
                ->line(__('Reason: :note', ['note' => $p->note]))
                ->action(__('See earnings'), route('artist.earnings')),
        };
    }
}
