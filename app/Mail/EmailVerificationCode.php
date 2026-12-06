<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The 6-digit code that verifies a new account's email address (App\Services\Auth\EmailCode). */
class EmailVerificationCode extends Mailable
{
    use Queueable;

    public function __construct(public User $user, public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->code} is your ".config('ambition.brand').' verification code');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.email-verification-code');
    }
}
