<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Virtualizor, Proxmox VE or SolusVM panel that VPS services run on. Credentials are encrypted with the app key. */
class VpsNode extends Model
{
    /** driver => [label, default port, credential fields => labels] */
    public const DRIVERS = [
        'virtualizor' => ['Virtualizor', 4085, ['api_key' => 'Admin API key', 'api_pass' => 'Admin API password']],
        'proxmox' => ['Proxmox VE', 8006, ['token_id' => 'API token ID (user@realm!name)', 'token_secret' => 'API token secret']],
        'solusvm' => ['SolusVM', 5656, ['api_id' => 'API ID', 'api_key' => 'API key']],
    ];

    /** Local stand-in that keeps VM state in the cache: demos and tests only, refused in production. */
    public const SIMULATOR = ['simulator', 'Simulator (testing only)', null, []];

    protected $fillable = ['name', 'driver', 'hostname', 'port', 'credentials', 'verify_tls', 'location', 'os_templates', 'is_active'];

    protected $hidden = ['credentials'];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'os_templates' => 'array',
        'verify_tls' => 'boolean',
        'is_active' => 'boolean',
    ];

    /** @return array<string, array{0: string, 1: ?int, 2: array<string, string>}> drivers selectable here */
    public static function drivers(): array
    {
        return self::DRIVERS + (app()->isProduction() ? [] : [self::SIMULATOR[0] => array_slice(self::SIMULATOR, 1)]);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function credential(string $key): string
    {
        return (string) (($this->credentials ?? [])[$key] ?? '');
    }

    public function driverLabel(): string
    {
        return self::drivers()[$this->driver][0] ?? ucfirst($this->driver);
    }

    public function baseUrl(): string
    {
        $port = $this->port ?: (self::drivers()[$this->driver][1] ?? 443);

        return 'https://'.$this->hostname.':'.$port;
    }

    /** @return array<string, string> OS slug => label, only the systems this node has a template for */
    public function operatingSystems(): array
    {
        return array_intersect_key(config('virtualization.os'), array_filter($this->os_templates ?? []));
    }

    public function template(string $os): ?string
    {
        $id = ($this->os_templates ?? [])[$os] ?? null;

        return filled($id) ? (string) $id : null;
    }
}
