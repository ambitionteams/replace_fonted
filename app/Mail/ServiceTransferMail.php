<?php

namespace App\Mail;

use App\Models\ServiceTransfer;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Service / domain transfer notices: requested, accepted, received, declined, cancelled, review (staff finishing), rejected (by staff). */
class ServiceTransferMail extends Mailable
{
    use Queueable;

    public const SUBJECTS = [
        'requested' => 'A service is waiting for you to accept',
        'accepted' => 'Your transfer was accepted',
        'received' => 'A service was moved to your account',
        'declined' => 'Your transfer was declined',
        'cancelled' => 'A transfer to you was cancelled',
        'review' => 'Transfer accepted, our team is completing it',
        'rejected' => 'Transfer could not be completed',
    ];

    public function __construct(public ServiceTransfer $transfer, public string $event, public User $recipient) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (self::SUBJECTS[$this->event] ?? 'Service transfer').': '.$this->transfer->item_label);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.service-transfer');
    }
}
