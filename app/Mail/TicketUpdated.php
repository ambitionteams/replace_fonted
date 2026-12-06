<?php

namespace App\Mail;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells the support desk a client opened or replied to a ticket. Reply-To is the client. */
class TicketUpdated extends Mailable
{
    use Queueable;

    public function __construct(public Ticket $ticket, public string $event) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->ticket->user->email, $this->ticket->user->name)],
            subject: "[Ticket #{$this->ticket->number}] {$this->ticket->subject} ({$this->event})",
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.ticket-updated');
    }
}
