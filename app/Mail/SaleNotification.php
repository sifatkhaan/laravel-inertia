<?php

namespace App\Mail;

use App\Models\Item;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SaleNotification extends Mailable
{
    use Queueable, SerializesModels;

    public $item;
    public $quantity;

    public function __construct(Item $item, $quantity)
    {
        $this->item = $item;
        $this->quantity = $quantity;
    }

    public function envelope()
    {
        return new Envelope(
            subject: 'New Sale Notification',
        );
    }

    public function content()
    {
        return new Content(
            view: 'emails.sale_notification',
        );
    }

    public function attachments()
    {
        return [];
    }
}
