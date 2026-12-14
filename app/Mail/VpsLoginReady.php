<?php

namespace App\Mail;

use App\Models\Service;
use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Staff handed over a VPS by hand (owner 2026-12-14): tells the client the server is ready and that the login details
 * are in their support ticket. Never carries the password itself.
 */
class VpsLoginReady extends Mailable
{
    use Queueable;

    public function __construct(public Service $service, public Ticket $ticket) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your server is ready: '.$this->service->name());
    }

    public function content(): Content
    {
        return new Content(text: 'mail.vps-login-ready');
    }
}
