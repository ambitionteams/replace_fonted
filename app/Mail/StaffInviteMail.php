<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A new staff account was added without a password: tell them how to choose one (owner 2026-12-19).
 * No link and no password: they use "Forgot password?" on the staff login page and get a 6-digit code.
 */
class StaffInviteMail extends Mailable
{
    public string $mailableName = 'StaffInviteMail';

    public function __construct(public string $staffName, public string $email, public string $roleName) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your '.config('ambition.brand').' staff account is ready');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.staff-invite');
    }
}
