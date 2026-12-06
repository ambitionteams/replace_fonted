<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Renewal invoice raised by billing:generate-renewals, or an overdue reminder. */
class InvoiceRaised extends Mailable
{
    use Queueable;

    public function __construct(public Invoice $invoice, public bool $reminder = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->reminder ? 'Payment overdue: ' : 'Renewal invoice: ').$this->invoice->displayNumber());
    }

    public function content(): Content
    {
        return new Content(text: 'mail.invoice-raised');
    }
}
