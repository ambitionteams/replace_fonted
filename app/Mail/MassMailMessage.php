<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Custom / mass / resent plain-text email dispatched from the Admin panel. */
class MassMailMessage extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public bool $autoLog = false;

    public function __construct(
        public string $mailSubject,
        public string $mailBody,
        public ?int $sentById = null,
        public string $mailableName = 'MassMailMessage',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.plain-custom');
    }
}
