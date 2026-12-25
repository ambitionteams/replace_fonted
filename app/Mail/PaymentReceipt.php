<?php

namespace App\Mail;

use App\Enums\BillingCycle;
use App\Mail\Concerns\HasTitle;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Service;
use Carbon\CarbonInterface;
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
                str_replace(' | ', ' / ', $item->publicDescription()).$this->period($item), (float) $item->amount,
            ])->all(),
            'payment' => $this->invoice->payments->where('status', 'captured')->last(),
        ]);
    }

    /** " (25/12/2026 - 24/03/2027)" for what a line pays for, when it is known. */
    private function period(InvoiceItem $item): string
    {
        $meta = $item->meta ?? [];
        $paid = $this->invoice->paid_at ?? now();
        $service = $item->service_id ? Service::find($item->service_id) : null;
        $range = fn (CarbonInterface $from, CarbonInterface $until) => ' ('.$from->format('d/m/Y').' - '.$until->copy()->subDay()->format('d/m/Y').')';

        if ($item->kind === 'new_service' && ! ($meta['setup'] ?? false) && ($cycle = BillingCycle::tryFrom((string) ($meta['cycle'] ?? '')))) {
            return $range($paid, $paid->copy()->addMonthsNoOverflow($cycle->months()));
        }
        if ($item->kind === 'renew_service' && $service?->next_due_at) {
            return $range($service->next_due_at->copy()->subMonthsNoOverflow((int) ($meta['months'] ?? 1)), $service->next_due_at);
        }
        if ($item->kind === 'new_domain') {
            return $range($paid, $paid->copy()->addYears(max(1, (int) ($meta['years'] ?? 1))));
        }

        return '';
    }
}
