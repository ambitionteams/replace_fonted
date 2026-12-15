<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A checkout: what the client bought at once. Its first invoice carries the amounts.
 * status: pending (unpaid) and paid (paid, not accepted yet) are both "Pending" in the admin Orders list (WHMCS order
 * status); active = accepted by staff; fraud; cancelled. The payment status is the first invoice's status.
 */
class Order extends Model
{
    /** Admin list filters (WHMCS order statuses) => orders.status values. */
    public const FILTERS = [
        'pending' => ['pending', 'paid'],
        'active' => ['active'],
        'fraud' => ['fraud'],
        'cancelled' => ['cancelled'],
    ];

    protected $fillable = [
        'user_id', 'number', 'currency', 'promo_code_id', 'status', 'total',
        'ip_address', 'placed_by_id', 'accepted_at', 'accepted_by_id', 'risk_score', 'risk_reasons', 'ip_country',
    ];

    protected $casts = ['total' => 'decimal:2', 'accepted_at' => 'datetime', 'risk_score' => 'integer', 'risk_reasons' => 'array'];

    /** Fraud check level: none (not checked, e.g. placed by staff) | low | medium | high. */
    public function riskLevel(): string
    {
        return \App\Services\Orders\FraudCheck::level($this->risk_score);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function placedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by_id');
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by_id');
    }

    /** Orders waiting for staff to accept them (WHMCS "Pending Orders"). */
    public function scopePendingReview(Builder $query): Builder
    {
        return $query->whereIn('status', self::FILTERS['pending']);
    }

    /** The WHMCS order status: pending / active / fraud / cancelled. */
    public function orderStatus(): string
    {
        return in_array($this->status, self::FILTERS['pending'], true) ? 'pending' : $this->status;
    }

    /** The first (tax) invoice: the one the order raised. */
    public function firstInvoice(): ?Invoice
    {
        return $this->relationLoaded('invoices')
            ? $this->invoices->where('type', 'tax')->sortBy('id')->first()
            : $this->invoices()->billable()->oldest('id')->first();
    }

    /** paid / unpaid / cancelled, from the first invoice. */
    public function paymentStatus(): string
    {
        return $this->firstInvoice()?->status ?? ($this->status === 'paid' ? 'paid' : 'unpaid');
    }
}
