<?php

namespace App\Mail;

use App\Mail\Concerns\HasTitle;
use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent when a hosting account has been created. No password in it: the client opens it in the client area. */
class HostingReady extends Mailable
{
    use HasTitle, Queueable;

    public function __construct(public Service $service) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your hosting is ready: '.($this->service->domain ?: $this->service->name()));
    }

    protected function title(): string
    {
        return 'Your hosting is ready';
    }

    public function content(): Content
    {
        return new Content(text: 'mail.hosting-ready');
    }
}
