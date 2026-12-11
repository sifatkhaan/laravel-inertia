<?php

namespace App\Notifications;

use App\Models\CommissionRequest;
use App\Support\LocalNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the team: an advance for a custom artwork to check in the statement, or one to send back. */
class CommissionDepositForStaff extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly CommissionRequest $request, public readonly bool $refund = false)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $amount = LocalNumber::taka((float) $this->request->deposit_amount);

        return (new MailMessage)
            ->subject($this->refund ? __('Send back an advance (:amount)', ['amount' => $amount]) : __('Check an advance payment (:amount)', ['amount' => $amount]))
            ->line($this->refund ? __('A custom artwork request ended and its advance must go back to the customer.') : __('A customer says they sent the advance for a custom artwork. Check it in the statement.'))
            ->action(__('Open advances'), route('admin.deposits.index'));
    }
}
