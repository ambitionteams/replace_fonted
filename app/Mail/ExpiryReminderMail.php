<?php

namespace App\Mail;

use App\Mail\Concerns\HasTitle;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Expiry email for a domain or service (App\Services\Billing\ExpiryReminders), text from the admin email templates. */
class ExpiryReminderMail extends Mailable implements ShouldQueue
{
    use HasTitle, Queueable;

    public string $mailableName = 'ExpiryReminderMail';

    public function __construct(public string $mailSubject, public string $mailBody, public string $mailTitle) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    protected function title(): string
    {
        return $this->mailTitle;
    }

    public function content(): Content
    {
        return new Content(text: 'mail.plain-custom');
    }
}
