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

    /** Who may press Accept: orders.manage, and sales / support staff (orders.accept, owner 2027-01-01). Never unpaid (OrderManager). */
    public static function mayBeAcceptedBy(User $staff): bool
    {
        return $staff->hasAnyPermission('orders.manage', 'orders.accept');
    }

    /** Who may record the payment of an order with its transaction ID. */
    public static function mayRecordPayment(User $staff): bool
    {
        return $staff->hasAnyPermission('orders.accept', 'invoices.mark_paid');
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

    /**
     * A paid order turns active by itself once everything in it is delivered (owner 2026-12-25): no service or domain is pending and
     * every live service has its account, server or mailbox. Called when a service or domain becomes active.
     */
    public static function settle(?int $id): void
    {
        $order = $id ? self::find($id) : null;
        if (! $order || $order->status !== 'paid' || self::followsWhmcs($order)) {
            return;
        }
        $services = $order->services()->whereNotIn('status', ['cancelled', 'terminated'])->get();
        $domains = $order->domains()->whereNotIn('status', ['cancelled', 'expired'])->get();
        $built = fn (Service $s) => ($s->server_id && filled($s->username)) || $s->vm_id || $s->provider_order_id || $s->hasServerLogin();
        // Domains always wait for Accept (owner 2026-12-30); only automatic hosting, VPS and email complete an order by themselves.
        if ($services->isEmpty() || $domains->isNotEmpty()
            || $services->contains(fn (Service $s) => $s->status === 'pending' || ! $built($s))) {
            return;
        }
        $order->forceFill(['status' => 'active', 'accepted_at' => now()])->save();
        \App\Support\Audit::log('order.completed', $order, ['number' => $order->number]);
    }

    /**
     * The other way round (owner 2026-12-25): when staff cancel the last thing in an order (hosting, VPS, email or domain), the order is cancelled too,
     * with its unpaid invoice. Imported orders follow WHMCS until it is closed.
     */
    public static function closeIfDead(?int $id): void
    {
        $order = $id ? self::find($id) : null;
        if (! $order || self::followsWhmcs($order) || in_array($order->status, ['cancelled', 'fraud'], true)
            || $order->services()->whereNotIn('status', ['cancelled', 'terminated'])->exists()
            || $order->domains()->whereNotIn('status', ['cancelled', 'expired'])->exists()) {
            return;
        }
        app(\App\Services\Orders\OrderManager::class)->cancel($order);
    }

    private static function followsWhmcs(self $order): bool
    {
        return $order->legacy_whmcs_order_id && ! \App\Support\WhmcsSync::closed();
    }

    /** The first (tax) invoice: the one the order raised. */
    public function firstInvoice(): ?Invoice
    {
        return $this->relationLoaded('invoices')
            ? $this->invoices->where('type', 'tax')->sortBy('id')->first()
            : $this->invoices()->billable()->oldest('id')->first();
    }

    /** An order cancelled before anything was paid gives its promo code use back; set back to pending, it takes it again. */
    protected static function booted(): void
    {
        static::updated(function (self $order) {
            $dead = fn (?string $status) => in_array($status, ['cancelled', 'fraud'], true);
            if (! $order->promo_code_id || $dead($order->getOriginal('status')) === $dead($order->status)
                || $order->invoices()->billable()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->exists()) {
                return;
            }
            $dead($order->status)
                ? PromoCode::whereKey($order->promo_code_id)->where('used_count', '>', 0)->decrement('used_count')
                : PromoCode::whereKey($order->promo_code_id)->increment('used_count');
        });
    }

    /** Nothing was paid yet, or something still is not: such an order cannot be accepted (owner 2026-12-25). */
    public function awaitsPayment(): bool
    {
        $invoices = $this->invoices()->billable()->pluck('status');

        return $invoices->contains('unpaid') || ($invoices->isNotEmpty() && $invoices->intersect(['paid', 'partially_refunded'])->isEmpty());
    }

    /** paid / unpaid / cancelled, from the first invoice. */
    public function paymentStatus(): string
    {
        return $this->firstInvoice()?->status ?? ($this->status === 'paid' ? 'paid' : 'unpaid');
    }
}
