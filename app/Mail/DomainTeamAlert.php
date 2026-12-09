<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A task for the domain team (EPP code requested, automatic registration failed). Plain text, no EPP codes or
 * credentials. Reply-To is the client when given.
 */
class DomainTeamAlert extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $lines */
    public function __construct(
        public string $headline,
        public array $lines,
        public ?string $link = null,
        public ?string $clientEmail = null,
        public ?string $clientName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: $this->clientEmail ? [new Address($this->clientEmail, $this->clientName ?: null)] : [],
            subject: '[Domains] '.$this->headline,
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.domain-team-alert');
    }
}
