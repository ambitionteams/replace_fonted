<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Services\Pricing\PricingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A hosting product a client owns (shared, WordPress, VPS, cloud, AI, reseller, email, SSL). */
class Service extends Model
{
    protected $fillable = [
        'user_id', 'order_id', 'plan_slug', 'group', 'cycle', 'domain', 'status', 'currency',
        'recurring_amount', 'activated_at', 'next_due_at',
    ];

    protected $casts = [
        'recurring_amount' => 'decimal:2',
        'activated_at' => 'datetime',
        'next_due_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /** Catalogue entry (specs, resources) from PricingService; null if the plan was retired. */
    public function plan(): ?array
    {
        return app(PricingService::class)->plan($this->plan_slug);
    }

    public function name(): string
    {
        $pricing = app(PricingService::class);

        return ($pricing->group($this->group)['name'] ?? ucfirst($this->group)).' — '.($this->plan()['name'] ?? $this->plan_slug);
    }

    public function cycleLabel(): string
    {
        return BillingCycle::tryFrom($this->cycle)?->label() ?? $this->cycle;
    }

    /** An unpaid invoice already raised for this service (renewal and/or upgrade), so we never raise two. */
    public function openInvoice(string ...$kinds): ?Invoice
    {
        $kinds = $kinds ?: ['renew_service', 'upgrade_service'];

        return Invoice::where('status', 'unpaid')
            ->whereHas('items', fn ($q) => $q->where('service_id', $this->id)->whereIn('kind', $kinds))
            ->latest()->first();
    }
}
