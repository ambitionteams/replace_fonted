<?php

namespace App\Models;

use Carbon\CarbonInterface;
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
        'epp_requested_at', 'epp_request_count', 'epp_sent_at', 'epp_ticket_id',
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
        'expires_at' => 'datetime',
        'dns_nameservers' => 'array',
        'dns_synced_at' => 'datetime',
        'pending_years' => 'integer',
        'pending_since' => 'datetime',
        'manual_task_at' => 'datetime',
        'epp_requested_at' => 'datetime',
        'epp_request_count' => 'integer',
        'epp_sent_at' => 'datetime',
    ];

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
    public function parts(): array
    {
        $tld = $this->tld ?: substr($this->name, strpos($this->name, '.') + 1);

        return [substr($this->name, 0, -strlen($tld) - 1), $tld];
    }

    public function openInvoice(): ?Invoice
    {
        return Invoice::where('status', 'unpaid')
            ->whereHas('items', fn ($q) => $q->where('domain_id', $this->id)->where('kind', 'renew_domain'))
            ->latest()->first();
    }
}
