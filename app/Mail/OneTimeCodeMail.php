<?php

namespace App\Mail;

use App\Mail\Concerns\HasTitle;
use App\Models\User;
use App\Services\Auth\OneTimeCode;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A 6-digit sign-in or transfer code (App\Services\Auth\OneTimeCode). The code is not in the subject, so logs never hold it. */
class OneTimeCodeMail extends Mailable
{
    use HasTitle, Queueable;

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

    protected function title(): string
    {
        return match ($this->purpose) {
            'login' => 'Please verify your login, '.$this->user->name,
            'transfer_in' => 'Someone wants to move a service to you',
            'password_reset' => 'Reset your password, '.$this->user->name,
            'email_change' => 'Confirm your new email address',
            default => 'Please verify it is you, '.$this->user->name,
        };
    }

    public function content(): Content
    {
        return new Content(text: 'mail.one-time-code', with: [
            'ttl' => OneTimeCode::TTL_MINUTES,
            'what' => OneTimeCode::PURPOSES[$this->purpose] ?? $this->purpose,
        ]);
    }
}
