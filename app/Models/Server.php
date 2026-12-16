<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cPanel/WHM or DirectAdmin server that hosting accounts are created on. The API credential (WHM API token, WHM root
 * password, DirectAdmin login key or password) is encrypted at rest, write-only in the form and never echoed.
 * auth_type (cPanel only): token = "Authorization: whm user:token" (preferred), password = HTTP Basic root:password.
 * packages: the panel's package names, loaded by "Load packages" for the plan => package map at /{admin}/pricing.
 * nameservers: typed in the form, or read from the panel by Test connection / "Check nameservers" (nameservers_checked_at).
 * account_stats: what the panel itself holds (total / active / suspended), read by Test connection or "Refresh account count".
 */
class Server extends Model
{
    public const MODULES = [
        'cpanel' => ['label' => 'cPanel / WHM', 'port' => 2087, 'credential' => 'WHM API token'],
        'directadmin' => ['label' => 'DirectAdmin', 'port' => 2222, 'credential' => 'Login key (or password)'],
    ];

    /** How WHM is signed in to. DirectAdmin always uses HTTP Basic (username + login key or password). */
    public const AUTH_TYPES = [
        'token' => 'API token (recommended)',
        'password' => 'Root password',
    ];

    protected $fillable = [
        'name', 'module', 'hostname', 'port', 'ip_address', 'username', 'auth_type', 'credentials', 'verify_tls',
        'nameservers', 'max_accounts', 'is_active', 'legacy_whmcs_server_id', 'packages', 'packages_loaded_at',
        'account_stats', 'accounts_checked_at', 'nameservers_checked_at',
    ];

    protected $hidden = ['credentials'];

    protected $casts = [
        'credentials' => 'encrypted',
        'verify_tls' => 'boolean',
        'nameservers' => 'array',
        'is_active' => 'boolean',
        'packages' => 'array',
        'packages_loaded_at' => 'datetime',
        'account_stats' => 'array',
        'accounts_checked_at' => 'datetime',
        'nameservers_checked_at' => 'datetime',
    ];

    /** WHM signed in to with the root password (HTTP Basic) instead of an API token. */
    public function usesPassword(): bool
    {
        return $this->module === 'cpanel' && $this->auth_type === 'password';
    }

    /**
     * Package names loaded from the panel, per module, for the plan => package select at /{admin}/pricing.
     *
     * @return array<string, array<string, list<string>>> module => [server name => packages]
     */
    public static function packagesByModule(): array
    {
        $out = [];
        foreach (self::whereNotNull('packages')->orderBy('name')->get(['name', 'module', 'packages']) as $server) {
            if ($server->packages) {
                $out[$server->module][$server->name] = array_values($server->packages);
            }
        }

        return $out;
    }

    /**
     * Fills ip_address when it is empty (owner 2026-12-16: the servers list shows each server's IP): the hostname itself
     * when it is an IP, else its DNS A record. Not in tests (no network). Returns the IP or null.
     */
    public function resolveIp(): ?string
    {
        if (filled($this->ip_address)) {
            return $this->ip_address;
        }
        $host = (string) $this->hostname;
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : null;
        if (! $ip && $host !== '' && ! app()->runningUnitTests()) {
            $found = gethostbyname($host);
            $ip = $found !== $host && filter_var($found, FILTER_VALIDATE_IP) ? $found : null;
        }
        if ($ip) {
            $this->forceFill(['ip_address' => $ip])->save();
        }

        return $ip;
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /** Products pinned to this server (hosting_plans.server_id). */
    public function plans(): HasMany
    {
        return $this->hasMany(HostingPlan::class);
    }

    public function baseUrl(): string
    {
        return 'https://'.$this->hostname.':'.($this->port ?: self::MODULES[$this->module]['port'] ?? 443);
    }

    public function moduleLabel(): string
    {
        return self::MODULES[$this->module]['label'] ?? $this->module;
    }
}
