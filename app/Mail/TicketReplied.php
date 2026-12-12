<?php

namespace App\Mail;

use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells a client that support answered their ticket (or opened one for them: $opened). Reply-To is the support desk. */
class TicketReplied extends Mailable
{
    use Queueable;

    public function __construct(public Ticket $ticket, public TicketMessage $reply, public bool $opened = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address(config('ambition.contact.support_email'), config('ambition.brand').' support')],
            subject: "[Ticket #{$this->ticket->number}] {$this->ticket->subject}",
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.ticket-replied');
    }
}
