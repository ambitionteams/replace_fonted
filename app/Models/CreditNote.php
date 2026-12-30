<?php

namespace App\Models;

use App\Services\Billing\TaxCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sequential FY GST Credit Note issued against a paid invoice when refunding to wallet or gateway/bank. */
class CreditNote extends Model
{
    public const METHODS = [
        'wallet' => 'Credit to client wallet',
        'razorpay' => 'Razorpay refund',
        'stripe' => 'Stripe refund',
        'dodo' => 'Dodo Payments refund',
        'bank' => 'Bank transfer (NEFT / IMPS / RTGS)',
        'upi' => 'UPI refund',
        'other' => 'Other adjustment',
    ];

    protected $fillable = [
        'number', 'invoice_id', 'user_id', 'issued_by_id', 'currency', 'tax_type', 'tax_rate',
        'subtotal', 'cgst', 'sgst', 'igst', 'total', 'method', 'reference', 'reason',
        'wallet_transaction_id', 'issued_at',
    ];

    protected $casts = [
        'tax_rate' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'cgst' => 'decimal:2',
        'sgst' => 'decimal:2',
        'igst' => 'decimal:2',
        'total' => 'decimal:2',
        'issued_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_id');
    }

    public function walletTransaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class);
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? ucfirst($this->method);
    }

    /** @return list<array{0: string, 1: float}> */
    public function taxLines(): array
    {
        if (! $this->invoice?->isGst()) { // a normal invoice: one GST line, as on the invoice
            $tax = round((float) $this->cgst + (float) $this->sgst + (float) $this->igst, 2);

            return $tax > 0 ? [[rtrim(rtrim(number_format((float) $this->tax_rate, 2), '0'), '.').'% GST', $tax]] : [];
        }

        return TaxCalculator::lines([
            'type' => $this->tax_type,
            'rate' => (float) $this->tax_rate,
            'cgst' => (float) $this->cgst,
            'sgst' => (float) $this->sgst,
            'igst' => (float) $this->igst,
        ]);
    }
}
