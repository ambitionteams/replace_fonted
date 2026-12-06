<?php

namespace App\Mail;

use App\Models\Inquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Notifies the team of a new enquiry. Reply-To is the customer. */
class InquiryReceived extends Mailable
{
    use Queueable;

    public function __construct(public Inquiry $inquiry) {}

    public function envelope(): Envelope
    {
        $dept = config('ambition.contact.departments')[$this->inquiry->department] ?? $this->inquiry->department;

        return new Envelope(
            replyTo: [new Address($this->inquiry->email, $this->inquiry->name)],
            subject: "[{$dept}] {$this->inquiry->subject} (#{$this->inquiry->id})",
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.inquiry-received');
    }
}
