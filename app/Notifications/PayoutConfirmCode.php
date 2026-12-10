<?php

namespace App\Notifications;

use App\Models\Payout;
use App\Services\PayoutDesk;
use App\Support\LocalNumber;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An automatic withdrawal was set up: where it will be sent, the code that sends it at once, and how to stop it.
 * Not queued on purpose: the code would otherwise sit in the jobs table. It is never put in a link either.
 */
class PayoutConfirmCode extends Notification
{
    public function __construct(public readonly Payout $payout, private readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->payout->loadMissing('method');
        $account = $p->method ? strtoupper($p->method->type) . ' ' . $p->method->maskedNumber() : '';

        return (new MailMessage)
            ->subject(__('Withdrawal of :amount set up for you', ['amount' => LocalNumber::taka($p->amount)]))
            ->line(__(':amount is free to withdraw, so we have set it aside to send to your account :account.', [
                'amount' => LocalNumber::taka($p->amount), 'account' => $account]))
            ->line(__('Your code: :code', ['code' => $this->code]))
            ->line(__('Enter this code on your Earnings page to have it sent sooner. If you do nothing, it goes ahead on :time.', [
                'time' => LocalNumber::date($p->release_at, 'j F, g:i A')]))
            ->line(__('If you want it sent to a different account, choose "Change account" on the Earnings page before then. The money stays in your balance.'))
            ->action(__('Open Earnings'), route('artist.earnings'))
            ->line(__('Never share this code. Borno Bilash staff will never ask you for it. The code only works for :tries tries.', ['tries' => PayoutDesk::CODE_TRIES]));
    }
}
