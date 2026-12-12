<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A plain-text task for the team (sales / support). No passwords or API keys. */
class StaffAlert extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $lines */
    public function __construct(public string $headline, public array $lines, public ?string $link = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->headline);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.staff-alert');
    }
}
