<?php

namespace App\Models;

use App\Services\Billing\TaxCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A GST invoice. Unpaid invoices are proforma (no tax invoice number); the sequential tax invoice number is
 * assigned when payment is received (App\Services\Billing\BillingService::markPaid()).
 */
class Invoice extends Model
{
    protected $fillable = [
        'user_id', 'order_id', 'number', 'status', 'type', 'currency', 'tax_type', 'tax_rate', 'subtotal', 'cgst', 'sgst',
        'igst', 'total', 'place_of_supply', 'billing', 'due_at', 'paid_at', 'reminder_stage', 'reminders_sent',
        'overdue_notified_at', 'overdue_alerted_at', 'notes',
    ];

    protected $casts = [
        'billing' => 'array',
        'tax_rate' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'cgst' => 'decimal:2',
        'sgst' => 'decimal:2',
        'igst' => 'decimal:2',
        'total' => 'decimal:2',
        'due_at' => 'date',
        'paid_at' => 'datetime',
        'reminder_stage' => 'integer',
        'reminders_sent' => 'array',
        'overdue_notified_at' => 'datetime',
        'overdue_alerted_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /**
     * The lines a client sees (owner 2026-12-15): a WHMCS line that held only a web address and no amount (a payment
     * screenshot link and the like) is a staff note, listed apart by staffLinks(), never on the invoice.
     *
     * @return \Illuminate\Support\Collection<int, InvoiceItem>
     */
    public function billedItems(): \Illuminate\Support\Collection
    {
        $self = $this->withoutRelations(); // the lines work out their period from the invoice dates
        $this->items->each(fn (InvoiceItem $item) => $item->setRelation('invoice', $self));

        return $this->items->reject(fn (InvoiceItem $item) => $item->isStaffNote())->values();
    }

    /** The note staff wrote, printed on normal invoices only, never on a GST invoice (owner 2026-12-30). */
    public function printedNotes(): ?string
    {
        return filled($this->notes) && ! $this->isGst() && $this->type === 'tax' ? trim((string) $this->notes) : null;
    }

    /** @return list<string> every web address written on this invoice's lines (staff only) */
    public function staffLinks(): array
    {
        return $this->items->flatMap(fn (InvoiceItem $item) => $item->links())->unique()->values()->all();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->latest('id');
    }

    public function refundedTotal(): float
    {
        return round((float) ($this->relationLoaded('creditNotes')
            ? $this->creditNotes->sum('total')
            : $this->creditNotes()->sum('total')), 2);
    }

    public function refundableRemaining(): float
    {
        return max(0.0, round((float) $this->total - $this->refundedTotal(), 2));
    }

    /** Real GST invoices only: leaves out "mass_pay" combined payments (they would count their invoices twice) and wallet "topup" invoices (an advance, not a sale). */
    public function scopeBillable(Builder $query): Builder
    {
        return $query->where('type', 'tax');
    }

    public function isMassPay(): bool
    {
        return $this->type === 'mass_pay';
    }

    /** Funds a client added to the wallet (owner 2026-12-25): paid at once, no GST, never a sale (left out of billable()). */
    public function isTopUp(): bool
    {
        return $this->type === 'topup';
    }

    /** The wallet line of a top-up invoice: method, transaction ID and time of the payment. */
    public function topUp(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(WalletTransaction::class)->where('source', 'topup');
    }

    /** The id in "W-000123", "Proforma P-000042", "C-12" or plain "42"; null when the text is not such a number. */
    public static function idFromNumber(string $q): ?int
    {
        return preg_match('/^(?:proforma\s*|combined payment\s*|wallet invoice\s*)?#?\s*(?:[pcw]-?)?0*(\d{1,9})$/i', trim($q), $m) ? (int) $m[1] : null;
    }

    /** Invoices whose payment (online, bank, WHMCS or wallet funds) has this transaction ID. */
    public function scopeOrPaidWith(Builder $query, string $reference): Builder
    {
        $reference = trim($reference);
        if (mb_strlen($reference) < 6) {
            return $query;
        }
        $like = '%'.addcslashes($reference, '%_\\').'%';

        return $query->orWhereIn('id', Payment::query()->select('invoice_id')->where('status', 'captured')->where(fn ($w) => $w->where('gateway_payment_id', 'like', $like)
            ->orWhere('payload->transaction_id', 'like', $like)->orWhere('payload->reference', 'like', $like)))
            ->orWhereIn('id', WalletTransaction::query()->select('invoice_id')->whereNotNull('invoice_id')->where('source', 'topup')->where('reference', 'like', $like));
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /**
     * "AH/2026-27/00001" once paid, "Proforma P-000042" before, "Combined payment C-000042" for a mass payment.
     * An unpaid invoice brought from WHMCS keeps its WHMCS invoice number (as WHMCS and the client see it).
     */
    public function displayNumber(): string
    {
        if ($this->isMassPay() && ! $this->legacy_whmcs_invoice_id) {
            return 'Combined payment C-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
        }
        if ($this->isTopUp()) {
            return 'Wallet invoice W-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
        }
        if ($this->number === null && $this->legacy_whmcs_invoice_id) {
            return (string) $this->legacy_whmcs_invoice_id;
        }

        return $this->number ?? 'Proforma P-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** A renewal invoice (service or domain): raised only when the client presses Renew or staff create it. */
    public function isRenewal(): bool
    {
        return $this->items->contains(fn (InvoiceItem $i) => in_array($i->kind, ['renew_service', 'renew_domain'], true));
    }

    /** Pays for a renewal: a renewal invoice, or a combined payment with one in it. */
    public function paysRenewal(): bool
    {
        if (! $this->isMassPay()) {
            return $this->isRenewal();
        }
        $ids = $this->items->map(fn (InvoiceItem $i) => $i->meta['invoice_id'] ?? null)->filter()->all();

        return InvoiceItem::whereIn('invoice_id', $ids)->whereIn('kind', ['renew_service', 'renew_domain'])->exists();
    }

    public function taxTotal(): float
    {
        return round((float) $this->cgst + (float) $this->sgst + (float) $this->igst, 2);
    }

    /** No GST on it: paid from the wallet (or a combined payment). It is printed as a plain invoice, not a tax invoice. */
    public function withoutTax(): bool
    {
        return $this->tax_type === 'none';
    }

    /**
     * GST invoice or normal invoice (owner 2026-12-30): a client whose billing address has a GSTIN gets a GST invoice from our
     * registered company; everyone else a normal invoice in the brand's name. Paid from the wallet (no GST) = normal invoice.
     */
    public function isGst(): bool
    {
        return $this->type !== 'mass_pay' && ! $this->isTopUp() && ! $this->withoutTax()
            && filled($this->billing['gstin'] ?? null) && filled(config('ambition.gstin'));
    }

    /**
     * Who the invoice comes from.
     *
     * @return array{name: string, lines: list<string>, gstin: ?string}
     */
    public function seller(): array
    {
        $brand = (string) config('ambition.brand');
        $lines = fn (string $key) => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) config($key)))));
        if (! $this->isGst()) {
            return ['name' => $brand, 'lines' => $lines('ambition.invoice_address'), 'gstin' => null];
        }
        $address = $lines('ambition.address');
        $address[0] = implode(', ', array_filter([$brand, $address[0] ?? ''])); // "AmbitionHost, <first line>"

        return [
            'name' => (string) (config('ambition.legal_name') ?: $brand),
            'lines' => $address,
            'gstin' => (string) config('ambition.gstin'),
        ];
    }

    /** Only a paid invoice raised here has a number of ours. */
    public function canChangeNumber(): bool
    {
        return $this->type === 'tax' && $this->number !== null && ! $this->legacy_whmcs_invoice_id;
    }

    /** "Paid 3 Dec 2026" (also when it was refunded later), "Due …" only while it is unpaid, else the day it was raised. */
    public function dateLine(): string
    {
        if ($this->wasPaid() && $this->paid_at) {
            return 'Paid '.$this->paid_at->timezone('Asia/Kolkata')->format('j M Y');
        }

        return $this->status === 'unpaid' ? 'Due '.$this->due_at?->format('j M Y') : 'Raised '.$this->created_at?->timezone('Asia/Kolkata')->format('j M Y');
    }

    /** Paid once, also when it was refunded later. */
    public function wasPaid(): bool
    {
        return in_array($this->status, ['paid', 'partially_refunded', 'refunded'], true);
    }

    /** "Invoice #133818", "Proforma invoice P-000042", "Wallet invoice W-000012". */
    public function heading(): string
    {
        if (($this->isMassPay() && ! $this->legacy_whmcs_invoice_id) || $this->isTopUp()) {
            return $this->displayNumber();
        }
        if ($this->number === null && ! $this->legacy_whmcs_invoice_id) {
            return str_replace('Proforma ', 'Proforma invoice ', $this->displayNumber());
        }

        return 'Invoice #'.$this->displayNumber();
    }

    /** The day it was issued: ours when it was paid (that is when it gets its number), a WHMCS one on its WHMCS date. */
    public function issuedOn(): ?\Illuminate\Support\Carbon
    {
        return ($this->legacy_whmcs_invoice_id ? $this->created_at : ($this->paid_at ?? $this->created_at))?->copy()->timezone('Asia/Kolkata');
    }

    /** Credit used on a WHMCS invoice (its total is what was left to pay). */
    public function creditApplied(): float
    {
        return max(0.0, round((float) $this->subtotal + $this->taxTotal() - (float) $this->total, 2));
    }

    /** @return list<array{date: string, gateway: string, id: string, amount: float}> money received, as the invoice prints it */
    public function transactions(): array
    {
        $row = fn ($at, string $gateway, string $id, float $amount) => ['date' => (string) $at?->copy()->timezone('Asia/Kolkata')->format('l, F jS, Y'), 'gateway' => $gateway, 'id' => $id, 'amount' => $amount];
        $rows = $this->payments->where('status', 'captured')->map(fn (Payment $p) => $row($p->gateway === 'whmcs' ? $p->created_at : $p->updated_at, $p->methodLabel(), $p->reference(), (float) $p->amount))->values()->all();
        if ($t = $this->topUp) {
            $rows[] = $row($t->created_at, WalletTransaction::METHODS[$t->method] ?? 'Payment', (string) $t->reference, (float) $this->total);
        }

        return $rows;
    }

    /** Part of it was paid before (a WHMCS invoice with a part payment): only balance() is still asked. */
    public function partlyPaid(): bool
    {
        return $this->status === 'unpaid' && (float) $this->payments->where('status', 'captured')->sum('amount') > 0;
    }

    /** A part was paid, or covered by credit in WHMCS: what is left is asked as it was billed. */
    public function hasPartSettled(): bool
    {
        return $this->partlyPaid() || ($this->legacy_whmcs_invoice_id && $this->creditApplied() > 0);
    }

    /** What is still to pay. Every gateway charges this, never the total. */
    public function balance(): float
    {
        return $this->wasPaid() ? 0.0 : max(0.0, round((float) $this->total - (float) $this->payments->where('status', 'captured')->sum('amount'), 2));
    }

    /**
     * @return list<array{0: string, 1: float}>
     */
    public function taxLines(): array
    {
        return TaxCalculator::lines([
            'type' => $this->tax_type, 'rate' => (float) $this->tax_rate,
            'cgst' => (float) $this->cgst, 'sgst' => (float) $this->sgst, 'igst' => (float) $this->igst,
        ]);
    }
}
