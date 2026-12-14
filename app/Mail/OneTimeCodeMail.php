<?php

namespace App\Mail;

use App\Models\User;
use App\Services\Auth\OneTimeCode;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A 6-digit sign-in or transfer code (App\Services\Auth\OneTimeCode). The code is not in the subject, so logs never hold it. */
class OneTimeCodeMail extends Mailable
{
    use Queueable;

    public function __construct(public User $user, public string $code, public string $purpose, public array $context = []) {}

    public function envelope(): Envelope
    {
        $what = match ($this->purpose) {
            'login' => 'login code',
            'transfer_in' => 'code to receive a transfer',
            'password_reset' => 'password reset code',
            'email_change' => 'code to confirm your new email',
            default => 'transfer verification code',
        };

        return new Envelope(subject: 'Your '.config('ambition.brand').' '.$what);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.one-time-code', with: [
            'ttl' => OneTimeCode::TTL_MINUTES,
            'what' => OneTimeCode::PURPOSES[$this->purpose] ?? $this->purpose,
        ]);
    }
}
