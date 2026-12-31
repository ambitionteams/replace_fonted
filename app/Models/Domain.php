<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A domain registered or transferred through us. EPP code is encrypted at rest and never put in page HTML unasked. */
class Domain extends Model
{
    protected $fillable = [
        'user_id', 'order_id', 'name', 'tld', 'status', 'currency', 'recurring_amount', 'first_payment_amount', 'auto_renew',
        'nameservers', 'epp_code', 'registered_at', 'expires_at', 'registrar_id', 'registrar_lock', 'sync_error',
        'legacy_whmcs_domain_id', 'dns_provider_id', 'dns_zone_id', 'dns_nameservers', 'dns_synced_at', 'dns_error',
        'pending_action', 'pending_years', 'pending_since', 'manual_task', 'manual_task_at',
        'epp_requested_at', 'epp_request_count', 'epp_sent_at', 'epp_ticket_id', 'mapped_at', 'mapped_by',
        'ns_requested', 'ns_requested_at',
    ];

    protected $hidden = ['epp_code'];

    protected $casts = [
        'recurring_amount' => 'decimal:2',
        'first_payment_amount' => 'decimal:2',
        'auto_renew' => 'boolean',
        'registrar_lock' => 'boolean',
        'nameservers' => 'array',
        'epp_code' => 'encrypted',
        'registered_at' => 'datetime',
        'mapped_at' => 'datetime',
        'expires_at' => 'datetime',
        'dns_nameservers' => 'array',
        'ns_live' => 'array',
        'ns_requested' => 'array',
        'ns_requested_at' => 'datetime',
        'ns_checked_at' => 'datetime',
        'dns_synced_at' => 'datetime',
        'pending_years' => 'integer',
        'pending_since' => 'datetime',
        'manual_task_at' => 'datetime',
        'epp_requested_at' => 'datetime',
        'epp_request_count' => 'integer',
        'epp_sent_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn (self $record) => \App\Services\Orders\OrderGate::guard($record));
        static::updated(function (self $record) {
            if ($record->wasChanged('status') && $record->status === 'cancelled') {
                Order::closeIfDead($record->order_id);
            }
            if ($record->wasChanged('user_id')) {
                app(\App\Services\Registrars\EppRequests::class)->ownerChanged($record);
            }
        });
    }

    /**
     * Live records of a name: someone already holds it or has it on order with us. A cancelled one can be ordered again; an expired
     * one only after its grace period, because until then its owner can still renew it.
     *
     * @param  string|list<string>  $name
     */
    public function scopeHeld(Builder $query, string|array $name, ?int $except = null): void
    {
        $graceStart = today()->subDays((int) config('registrars.renewal_grace_days'));
        $query->whereIn('name', (array) $name)->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where(fn ($q) => $q->whereNotIn('status', ['cancelled', 'expired'])
                ->orWhere(fn ($w) => $w->where('status', 'expired')->whereDate('expires_at', '>=', $graceStart)));
    }

    /** Rule 2: the day the client may ask for the EPP code (config registrars.epp_lock_days after the purchase). */
    public function eppAvailableFrom(): CarbonInterface
    {
        return ($this->registered_at ?? $this->created_at ?? now())->copy()->addDays(max(0, (int) config('registrars.epp_lock_days', 60)));
    }

    public function eppLocked(): bool
    {
        return now()->lt($this->eppAvailableFrom());
    }

    /** The client asked for the EPP code and the domain team has not marked it sent yet. */
    public function hasOpenEppRequest(): bool
    {
        return $this->epp_requested_at !== null;
    }

    /** A paid register / transfer / renew that staff still have to complete at the registrar. */
    public function awaitsStaff(): bool
    {
        return $this->pending_action !== null;
    }

    /** Excludes domains whose renewal is paid and waiting for staff (no second invoice, never marked expired). */
    public function scopeWithoutPendingRenewal($query)
    {
        return $query->where(fn ($q) => $q->whereNull('pending_action')->orWhere('pending_action', '!=', 'renew'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(Registrar::class);
    }

    public function dnsProvider(): BelongsTo
    {
        return $this->belongsTo(DnsProvider::class);
    }

    /** Hosted on our DNS (a Cloudflare or PowerDNS zone exists). */
    public function hasDnsZone(): bool
    {
        return $this->dns_provider_id !== null && $this->dns_zone_id !== null;
    }

    /** Nameservers the domain must use for our DNS to answer: the zone's, else the configured defaults. */
    public function expectedNameservers(): array
    {
        return array_values($this->dns_nameservers ?: config('billing.nameservers'));
    }

    public function dnsRecords(): HasMany
    {
        return $this->hasMany(DnsRecord::class)->orderBy('type')->orderBy('name');
    }

    /** Second-level label and TLD: "shop.co.in" -> ["shop", "co.in"]. */
    /** Owner 2026-12-18: staff may delete a domain only when it is not active (cancelled, expired, transferred, pending...). */
    public function canBeDeleted(): bool
    {
        return $this->status !== 'active';
    }

    public function parts(): array
    {
        $tld = $this->tld ?: substr($this->name, strpos($this->name, '.') + 1);

        return [substr($this->name, 0, -strlen($tld) - 1), $tld];
    }

    /**
     * Whether the client can renew now and for how many years (owner 2026-12-14). Closed while the first registration or
     * transfer waits for staff, while a paid renewal is being done, and once the grace period after expiry is over
     * (registrars.renewal_grace_days: then only staff can restore it). Years stop where the registry's limit is
     * (registrars.max_years, or the extension's own max_years when lower) counted from today.
     *
     * @return array{open: bool, reason: ?string, max_years: int, grace_until: ?CarbonInterface}
     */
    public function renewal(): array
    {
        $closed = fn (string $reason) => ['open' => false, 'reason' => $reason, 'max_years' => 0, 'grace_until' => null];
        if (in_array($this->pending_action, ['register', 'transfer'], true) || in_array($this->status, ['pending', 'pending_transfer'], true)) {
            return $closed('Renewal opens once the domain is registered and active.');
        }
        if ($this->pending_action === 'renew') {
            return $closed('Your renewal is paid. Our domain team is renewing it at the registry; the new expiry date shows here once done.');
        }
        if (! in_array($this->status, ['active', 'expired'], true)) {
            return $closed('This domain cannot be renewed from here. Open a ticket and our team will help.');
        }

        $graceUntil = null;
        if ($this->expires_at && $this->expires_at->isPast()) {
            $graceUntil = $this->expires_at->copy()->addDays(max(0, (int) config('registrars.renewal_grace_days', 30)));
            if ($graceUntil->isPast()) {
                return $closed('The renewal period ended on '.$graceUntil->format('j M Y').'. Open a ticket: our team will check whether the registry can still restore it (a restore fee may apply).');
            }
        }

        $cap = (int) config('registrars.max_years', 10);
        $tldMax = (int) DomainTld::where('tld', $this->tld ?: $this->parts()[1])->value('max_years');
        if ($tldMax > 0) {
            $cap = min($cap, $tldMax);
        }
        $left = $this->expires_at && $this->expires_at->isFuture() ? now()->floatDiffInYears($this->expires_at) : 0.0;
        $max = max(0, $cap - (int) ceil($left - 0.001));
        if ($max < 1) {
            return $closed("This domain is already registered for the most years the registry allows ({$cap}).");
        }

        return ['open' => true, 'reason' => null, 'max_years' => $max, 'grace_until' => $graceUntil];
    }

    /** Expiry date after a renewal of $years: registries add the years to the current expiry date, even in the grace period. */
    public function expiryAfterRenewal(int $years): CarbonInterface
    {
        return ($this->expires_at ?? now()->startOfDay())->copy()->addYears(max(1, $years));
    }

    public function openInvoice(): ?Invoice
    {
        return Invoice::where('status', 'unpaid')
            ->whereHas('items', fn ($q) => $q->where('domain_id', $this->id)->where('kind', 'renew_domain'))
            ->latest()->first();
    }
}
