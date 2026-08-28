<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class TicketMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Vos billets - {$this->order->event->title}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.ticket',
            with: ['order' => $this->order],
        );
    }

    public function attachments(): array
    {
        return $this->order->tickets->map(
            fn ($ticket) => Attachment::fromStorageDisk('public', $ticket->pdf_path)
                ->as("billet-{$ticket->code}.pdf")
        )->all();
    }
}
