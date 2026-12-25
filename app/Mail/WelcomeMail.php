<?php

namespace App\Mail;

use App\Mail\Concerns\HasTitle;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Welcome email for a new client (text from the "welcome_client" template; sent at once, logged in email_logs). */
class WelcomeMail extends Mailable
{
    use HasTitle;

    public string $mailableName = 'WelcomeMail';

    public function __construct(public string $mailSubject, public string $mailBody) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    protected function title(): string
    {
        return 'Welcome to '.config('ambition.brand');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.plain-custom');
    }
}
