<?php

namespace App\Mail;

use App\Mail\Concerns\HasTitle;
use App\Models\Invoice;
use App\Services\Billing\InvoicePdf;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** An invoice staff send to the client by hand, with its PDF (Admin\ManualInvoiceController). */
class InvoiceMail extends Mailable
{
    use HasTitle;

    public string $mailableName = 'InvoiceMail';

    public function __construct(public Invoice $invoice, public ?int $sentById = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Invoice '.self::number($this->invoice).' from '.config('ambition.brand'));
    }

    /** The number without the word Proforma: "Invoice P-000001" reads better in a sentence. */
    public static function number(Invoice $invoice): string
    {
        return str_replace('Proforma ', '', $invoice->displayNumber());
    }

    protected function title(): string
    {
        return $this->invoice->isPaid() ? 'Your invoice' : 'Your invoice is ready';
    }

    public function content(): Content
    {
        $this->invoice->loadMissing('items', 'user');

        return new Content(text: 'mail.invoice');
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $pdf = app(InvoicePdf::class);

        return [Attachment::fromData(fn () => $pdf->render($this->invoice), $pdf->filename($this->invoice))->withMime('application/pdf')];
    }
}
