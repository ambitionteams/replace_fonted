<?php

namespace App\Services\Billing;

use App\Mail\MassMailMessage;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Custom sales quotes with GST/export calculation and idempotent conversion to a payable Proforma Invoice.
 */
class QuoteService
{
    public function __construct(private readonly TaxCalculator $tax, private readonly BillingService $billing) {}

    /**
     * @param  list<array{description:string, sac?:?string, amount:float|string}>  $rawItems
     */
    public function create(
        User $client,
        User $staff,
        string $subject,
        array $rawItems,
        string $validUntil,
        ?string $currency = null,
        ?string $notes = null,
        bool $markSent = false,
    ): Quote {
        $defaultSac = (string) config('billing.sac', '998315');
        $items = [];
        foreach ($rawItems as $row) {
            $desc = trim((string) ($row['description'] ?? ''));
            $amt = round((float) ($row['amount'] ?? 0), 2);
            if ($desc === '' || $amt <= 0) {
                continue;
            }
            $sac = trim((string) ($row['sac'] ?? '')) ?: $defaultSac;
            $items[] = ['description' => $desc, 'sac' => $sac, 'amount' => $amt];
        }

        $subtotal = round(array_sum(array_column($items, 'amount')), 2);
        $taxed = $this->tax->compute($subtotal, $this->tax->regimeFor($client));
        $cur = strtoupper($currency ?: $this->billing->currencyFor($client));

        $quote = Quote::create([
            'number' => $this->nextNumber(),
            'user_id' => $client->id,
            'created_by_id' => $staff->id,
            'subject' => trim($subject),
            'status' => $markSent ? 'sent' : 'draft',
            'currency' => $cur,
            'tax_type' => $taxed['type'],
            'tax_rate' => $taxed['rate'],
            'subtotal' => $taxed['subtotal'],
            'cgst' => $taxed['cgst'],
            'sgst' => $taxed['sgst'],
            'igst' => $taxed['igst'],
            'total' => $taxed['total'],
            'items' => $items,
            'notes' => $notes ? trim($notes) : null,
            'valid_until' => Carbon::parse($validUntil)->toDateString(),
        ]);

        Audit::log('quote.created', $quote, [
            'client_id' => $client->id,
            'status' => $quote->status,
            'total' => (float) $quote->total,
            'currency' => $quote->currency,
        ]);

        if ($markSent) {
            $this->sendToClient($quote, $staff);
        }

        return $quote;
    }

    public function sendToClient(Quote $quote, User $staff): void
    {
        $quote->loadMissing('user');
        if ($quote->status === 'draft') {
            $quote->update(['status' => 'sent']);
        }

        $brand = (string) config('ambition.brand', 'AmbitionHost');
        $subj = "Quote {$quote->number}: {$quote->subject} | {$brand}";
        $body = "Hi {$quote->user->name},\n\n"
            ."We have prepared quote {$quote->number} ({$quote->subject}) for {$quote->currency} ".number_format((float) $quote->total, 2).".\n"
            ."Valid until: ".$quote->valid_until->format('j M Y')."\n\n"
            ."Review and accept this quote in your client area:\n"
            .route('dashboard.quotes.show', $quote)."\n\n"
            ."Regards,\n{$brand}";

        Mail::to($quote->user->email)->send(new MassMailMessage($subj, $body, $staff->id, 'QuoteSent'));

        EmailLog::create([
            'user_id' => $quote->user_id,
            'to_email' => strtolower($quote->user->email),
            'subject' => $subj,
            'body' => $body,
            'mailable' => 'QuoteSent',
            'status' => 'queued',
            'sent_by_id' => $staff->id,
            'created_at' => now(),
        ]);

        Audit::log('quote.sent', $quote);
    }

    public function convertToInvoice(Quote $quote, ?User $actor = null): Invoice
    {
        return DB::transaction(function () use ($quote, $actor) {
            /** @var Quote $locked */
            $locked = Quote::lockForUpdate()->with('user', 'invoice')->findOrFail($quote->id);

            if ($locked->invoice_id && $locked->invoice) {
                return $locked->invoice;
            }

            $regime = $this->tax->regimeFor($locked->user);
            $taxed = $this->tax->compute((float) $locked->subtotal, $regime);

            $invoice = Invoice::create([
                'user_id' => $locked->user_id,
                'status' => 'unpaid',
                'type' => 'tax',
                'currency' => $locked->currency,
                'tax_type' => $taxed['type'],
                'tax_rate' => $taxed['rate'],
                'subtotal' => $taxed['subtotal'],
                'cgst' => $taxed['cgst'],
                'sgst' => $taxed['sgst'],
                'igst' => $taxed['igst'],
                'total' => $taxed['total'],
                'place_of_supply' => $taxed['place_of_supply'],
                'billing' => $locked->user->billingSnapshot(),
                'due_at' => today()->addDays((int) config('billing.due_days', 7)),
            ]);

            foreach ((array) $locked->items as $item) {
                $invoice->items()->create([
                    'kind' => 'quote',
                    'description' => (string) $item['description'],
                    'sac' => (string) ($item['sac'] ?? config('billing.sac', '998315')),
                    'amount' => round((float) $item['amount'], 2),
                    'meta' => ['quote_id' => $locked->id, 'quote_number' => $locked->number],
                ]);
            }

            $locked->update([
                'status' => 'converted',
                'invoice_id' => $invoice->id,
                'accepted_at' => $locked->accepted_at ?? now(),
            ]);

            Audit::log('quote.converted', $locked, [
                'invoice_id' => $invoice->id,
                'actor_id' => $actor?->id,
            ]);

            return $invoice;
        });
    }

    private function nextNumber(): string
    {
        $prefix = 'Q-'.now()->year.'-';
        $last = Quote::where('number', 'like', $prefix.'%')
            ->orderByDesc('number')
            ->value('number');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
