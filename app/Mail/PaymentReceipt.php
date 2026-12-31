<?php

namespace App\Mail;

use App\Mail\Concerns\HasTitle;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Payment receipt for a paid invoice (App\Listeners\SendPaymentReceipt): lines with their period, tax, total, payment. */
class PaymentReceipt extends Mailable
{
    use HasTitle, Queueable;

    public function __construct(public Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Payment receipt for invoice '.$this->invoice->displayNumber());
    }

    protected function title(): string
    {
        return 'Payment received, thank you';
    }

    public function content(): Content
    {
        $this->invoice->loadMissing('items', 'payments', 'user');

        return new Content(text: 'mail.payment-receipt', with: [
            'lines' => $this->invoice->billedItems()->map(fn (InvoiceItem $item) => [
                str_replace(' | ', ' / ', $item->publicDescription()), (float) $item->amount,
            ])->all(),
            'payments' => $this->invoice->payments->where('status', 'captured')->values(),
        ]);
    }
}
