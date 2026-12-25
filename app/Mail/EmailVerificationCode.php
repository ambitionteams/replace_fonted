<?php

namespace App\Mail;

use App\Mail\Concerns\HasTitle;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The 6-digit code that verifies a new account's email address (App\Services\Auth\EmailCode). */
class EmailVerificationCode extends Mailable
{
    use HasTitle, Queueable;

    public function __construct(public User $user, public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->code} is your ".config('ambition.brand').' verification code');
    }

    protected function title(): string
    {
        return 'Please verify your email, '.$this->user->name;
    }

    public function content(): Content
    {
        return new Content(text: 'mail.email-verification-code');
    }
}
