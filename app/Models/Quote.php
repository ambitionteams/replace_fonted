<?php

namespace App\Models;

use App\Services\Billing\TaxCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** WHMCS-style custom sales quote prepared for a client; converts cleanly into a GST Proforma Invoice. */
class Quote extends Model
{
    protected $fillable = [
        'number', 'user_id', 'created_by_id', 'invoice_id', 'subject', 'status',
        'currency', 'tax_type', 'tax_rate', 'subtotal', 'cgst', 'sgst', 'igst', 'total',
        'items', 'notes', 'valid_until', 'accepted_at',
    ];

    protected $casts = [
        'items' => 'array',
        'tax_rate' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'cgst' => 'decimal:2',
        'sgst' => 'decimal:2',
        'igst' => 'decimal:2',
        'total' => 'decimal:2',
        'valid_until' => 'date',
        'accepted_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null
            && $this->valid_until->lt(today())
            && ! in_array($this->status, ['converted', 'accepted', 'declined'], true);
    }

    /** The client accepts only a quote that was sent; a draft is still staff work. */
    public function canAccept(): bool
    {
        return $this->status === 'sent' && ! $this->isExpired() && $this->invoice_id === null;
    }

    public function canConvert(): bool
    {
        return in_array($this->status, ['draft', 'sent', 'accepted'], true) && $this->invoice_id === null;
    }

    /** @return list<array{0: string, 1: float}> */
    public function taxLines(): array
    {
        return TaxCalculator::lines([
            'type' => $this->tax_type,
            'rate' => (float) $this->tax_rate,
            'cgst' => (float) $this->cgst,
            'sgst' => (float) $this->sgst,
            'igst' => (float) $this->igst,
        ]);
    }
}
