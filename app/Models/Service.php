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
        'user_id', 'order_id', 'plan_slug', 'group', 'cycle', 'quantity', 'provider_order_id', 'provider_data', 'domain', 'status', 'currency',
        'recurring_amount', 'first_payment_amount', 'activated_at', 'next_due_at', 'server_id', 'username', 'password', 'pending_plan_slug',
        'suspended_at', 'suspension_reason', 'terminated_at', 'provisioning_error', 'legacy_whmcs_service_id', 'vps_node_id', 'vm_id', 'ip_address',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'recurring_amount' => 'decimal:2',
        'first_payment_amount' => 'decimal:2',
        'activated_at' => 'datetime',
        'next_due_at' => 'datetime',
        'suspended_at' => 'datetime',
        'terminated_at' => 'datetime',
        'password' => 'encrypted',
        'provider_data' => 'array',
        'quantity' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(fn (self $record) => \App\Services\Orders\OrderGate::guard($record));
        static::updated(function (self $record) {
            if ($record->wasChanged('status') && $record->status === 'active') {
                Order::settle($record->order_id);
            } elseif ($record->wasChanged('status') && $record->status === 'cancelled') {
                Order::closeIfDead($record->order_id);
            }
        });
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** True when a control panel account exists for single sign-on. */
    public function hasPanel(): bool
    {
        return $this->server_id !== null && filled($this->username) && in_array($this->status, ['active', 'suspended'], true);
    }

    /** Groups listed under "VPS & Cloud Servers" in the client area. */
    public const SERVER_GROUPS = ['vps', 'agent', 'rdp', 'residential', 'cloud'];

    /** Servers our team always builds by hand (owner 2027-01-01): no automatic set-up, no cPanel management plan. */
    public const HAND_BUILT_GROUPS = ['rdp', 'residential'];

    /**
     * Web hosting: one control panel account (cPanel / DirectAdmin) for one primary domain. The order must name that
     * domain, and the service turns active only when the account exists (owner 2026-12-25).
     */
    public const HOSTING_GROUPS = ['shared', 'unlimited', 'wordpress', 'cloud', 'agency', 'reseller'];

    public static function groupNeedsDomain(?string $group): bool
    {
        return in_array($group, self::HOSTING_GROUPS, true);
    }

    public function isHosting(): bool
    {
        return self::groupNeedsDomain($this->group);
    }

    /** Nameservers of the server this account is on (Admin > Servers), else our default ones. @return list<string> */
    public function panelNameservers(): array
    {
        return array_values(array_filter((array) ($this->server?->nameservers ?: config('billing.nameservers'))));
    }

    /** Groups whose plans are a VPS (a management plan, group vps-managed, can run on any of them). */
    public const VPS_GROUPS = ['vps', 'agent'];

    public function vpsNode(): BelongsTo
    {
        return $this->belongsTo(VpsNode::class);
    }

    /** Linked to a virtual machine on a VPS node: the client gets power, reinstall, console and usage controls. */
    public function hasVpsControl(): bool
    {
        return $this->vps_node_id !== null && filled($this->vm_id) && in_array($this->status, ['active', 'suspended'], true);
    }

    public function isServer(): bool
    {
        return in_array($this->group, self::SERVER_GROUPS, true) || $this->vps_node_id !== null;
    }

    /** Groups sold per mailbox / user: the cart asks how many, the order asks for the email setup details. */
    public const SEAT_GROUPS = ['email', 'workspace'];

    /**
     * A server staff set up by hand and handed over with an IP and root login (owner 2026-12-14): the client sees the
     * SSH details on the service page. Servers linked to a VPS panel use the full control panel instead.
     */
    public function hasServerLogin(): bool
    {
        return $this->isServer() && ! $this->hasVpsControl() && filled($this->ip_address) && filled($this->username)
            && in_array($this->status, ['active', 'suspended'], true);
    }

    /** The handed-over login is a Windows Remote Desktop login, not SSH: staff choose it with the login details; Windows RDP plans always. */
    public function usesRemoteDesktop(): bool
    {
        return $this->group === 'rdp' || $this->providerData('vps.protocol') === 'rdp';
    }

    /** What to type in Remote Desktop: the IP, with the port only when it is not the normal one. */
    public function desktopAddress(): string
    {
        $port = (int) $this->providerData('vps.port', 3389);

        return $this->ip_address.($port !== 3389 ? ':'.$port : '');
    }

    /** Windows RDP and Residential VPS are renewed through our team (WhatsApp or a ticket), never by the client online (owner 2027-01-01). */
    public function renewsThroughTeam(): bool
    {
        return in_array($this->group, self::HAND_BUILT_GROUPS, true);
    }

    /** Sales (orders.create) and support (vps.control) staff hand over a Windows RDP / Residential VPS from the admin (owner 2027-01-01). */
    public function loginMayBeSetBy(User $staff): bool
    {
        return $staff->hasPermission('services.manage') || ($staff->hasAnyPermission('orders.create', 'vps.control') && in_array($this->group, self::HAND_BUILT_GROUPS, true));
    }

    /** SSH control panel (/dashboard/servers): only for a Linux server handed over with its root login. */
    public function hasShellControl(): bool
    {
        return $this->hasServerLogin() && ! $this->usesRemoteDesktop();
    }

    public function isEmail(): bool
    {
        return in_array($this->group, self::SEAT_GROUPS, true);
    }

    public function providerData(string $key, mixed $default = null): mixed
    {
        return data_get($this->provider_data ?? [], $key, $default);
    }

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

    /**
     * What the client ordered for a VPS (CPU, RAM, storage…), for staff who order the server by hand.
     *
     * @return array<string, string> label => value; empty for anything that is not a server
     */
    public function serverConfig(): array
    {
        if (! $this->isServer()) {
            return [];
        }
        // A plan no longer sold is not in the catalogue: read its own row.
        $plan = $this->plan() ?? HostingPlan::where('slug', $this->plan_slug)->first(['specs', 'features'])?->toArray() ?? [];
        $specs = (array) ($plan['specs'] ?? []);
        $ip = collect((array) ($plan['features'] ?? []))->first(fn ($f) => is_string($f) && preg_match('/^\d+ IPv4/', $f));

        return array_filter([
            'CPU' => $specs['cpu'] ?? null,
            'RAM' => $specs['ram'] ?? null,
            'Storage' => $specs['storage'] ?? null,
            'Bandwidth' => $specs['bandwidth'] ?? null,
            'Location' => $specs['location'] ?? null,
            'IP' => $ip,
        ], fn ($v) => is_string($v) && $v !== '');
    }

    public function name(): string
    {
        $pricing = app(PricingService::class);

        // A plan kept only for imported services is not in the catalogue: use its own name.
        static $kept = [];
        $name = $this->plan()['name'] ?? ($kept[$this->plan_slug] ??= (string) (HostingPlan::where('slug', $this->plan_slug)->value('name') ?: $this->plan_slug));

        return ($pricing->group($this->group)['name'] ?? ucfirst($this->group)).' — '.$name;
    }

    public function cycleLabel(): string
    {
        return BillingCycle::tryFrom($this->cycle)?->label() ?? (self::NON_RECURRING[$this->cycle] ?? $this->cycle);
    }

    /** WHMCS cycles kept on imported services that never renew (no next_due_at, no renewal invoice). */
    /** Owner 2026-12-18: staff may delete a service only when it is not live (never active or suspended). */
    public function canBeDeleted(): bool
    {
        return ! in_array($this->status, ['active', 'suspended'], true);
    }

    public const NON_RECURRING = ['onetime' => 'One time', 'free' => 'Free'];

    /** False for imported one-time and free services: they are never renewed. */
    public function isRecurring(): bool
    {
        return BillingCycle::tryFrom((string) $this->cycle) !== null;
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
