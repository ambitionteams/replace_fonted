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
        'overdue_notified_at', 'overdue_alerted_at',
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
        return $this->items->reject(fn (InvoiceItem $item) => $item->isStaffNote())->values();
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
        if ($this->isMassPay()) {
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

    /** @return list<array{0: string, 1: float}> tax lines to print, e.g. [['CGST 9%', 22.5], ['SGST 9%', 22.5]] */
    public function taxLines(): array
    {
        return TaxCalculator::lines([
            'type' => $this->tax_type, 'rate' => (float) $this->tax_rate,
            'cgst' => (float) $this->cgst, 'sgst' => (float) $this->sgst, 'igst' => (float) $this->igst,
        ]);
    }
}
