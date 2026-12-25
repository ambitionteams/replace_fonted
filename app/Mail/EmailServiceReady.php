<?php

namespace App\Mail;

use App\Mail\Concerns\HasTitle;
use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The client's business email is live. No password in the email: the dashboard shows the login details. */
class EmailServiceReady extends Mailable
{
    use HasTitle, Queueable;

    public function __construct(public Service $service) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your business email is ready: '.($this->service->domain ?: $this->service->name()));
    }

    protected function title(): string
    {
        return 'Your business email is ready';
    }

    public function content(): Content
    {
        return new Content(text: 'mail.email-service-ready');
    }
}
