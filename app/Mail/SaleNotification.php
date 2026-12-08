<?php

namespace App\Mail;

use App\Models\Artwork;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SaleNotification extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Artwork $artwork, public int $quantity)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New Sale Notification');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.sale_notification');
    }
}
