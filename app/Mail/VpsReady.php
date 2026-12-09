<?php

namespace App\Mail;

use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent when a paid VPS has been built. It carries no password (CLAUDE.md: root passwords are shown only in the
 * response to the POST that set them): the client opens the panel and uses "Reset root password", or reinstalls
 * with their SSH keys.
 */
class VpsReady extends Mailable
{
    use Queueable;

    public function __construct(public Service $service) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your server is ready: '.($this->service->domain ?: $this->service->name()));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.vps-ready');
    }
}
