<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Where DNS zones are hosted: the zone editor of a WHM / cPanel server, a small VPS of ours reached with its root login
 * (BIND), the Cloudflare API, or a PowerDNS server API. The secret is encrypted at rest and write-only in the admin form.
 */
class DnsProvider extends Model
{
    public const DRIVERS = [
        'whm_dns' => ['label' => 'WHM / cPanel Zone-Only DNS', 'credential' => 'WHM API token (or password:rootpass)', 'account' => 'WHM username (usually root)', 'url' => true],
        'vps_bind' => ['label' => 'Own VPS (root login)', 'credential' => 'Root password', 'account' => 'SSH username (usually root)', 'url' => true],
        'cloudflare' => ['label' => 'Cloudflare', 'credential' => 'API token (Zone:Edit, DNS:Edit)', 'account' => 'Account ID', 'url' => false],
        'powerdns' => ['label' => 'PowerDNS on a VPS', 'credential' => 'API key (X-API-Key)', 'account' => 'Server ID (usually localhost)', 'url' => true],
    ];

    protected $fillable = ['name', 'driver', 'api_url', 'account_id', 'credentials', 'nameservers', 'is_default', 'is_active'];

    protected $hidden = ['credentials'];

    protected $casts = [
        'credentials' => 'encrypted',
        'nameservers' => 'array',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function driverLabel(): string
    {
        return self::DRIVERS[$this->driver]['label'] ?? $this->driver;
    }

    public static function default(): ?self
    {
        return static::where('is_active', true)->orderByDesc('is_default')->orderBy('id')->first();
    }
}
