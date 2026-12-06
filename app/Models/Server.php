<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A cPanel/WHM or DirectAdmin server that hosting accounts are created on. The API credential is encrypted at rest. */
class Server extends Model
{
    public const MODULES = [
        'cpanel' => ['label' => 'cPanel / WHM', 'port' => 2087, 'credential' => 'WHM API token'],
        'directadmin' => ['label' => 'DirectAdmin', 'port' => 2222, 'credential' => 'Login key (or password)'],
    ];

    protected $fillable = [
        'name', 'module', 'hostname', 'port', 'ip_address', 'username', 'credentials', 'verify_tls',
        'nameservers', 'max_accounts', 'is_active', 'legacy_whmcs_server_id',
    ];

    protected $hidden = ['credentials'];

    protected $casts = [
        'credentials' => 'encrypted',
        'verify_tls' => 'boolean',
        'nameservers' => 'array',
        'is_active' => 'boolean',
    ];

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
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
