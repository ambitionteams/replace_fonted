<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A domain registrar account (ConnectReseller, Cosmotown, Namecheap). Credentials are an encrypted JSON object. */
class Registrar extends Model
{
    /** module => label + credential fields shown at /admin/registrars (secret fields are never echoed back). */
    public const MODULES = [
        'connectreseller' => ['label' => 'ConnectReseller', 'fields' => [
            'api_key' => ['API key', true],
            'client_id' => ['Customer ID that domains are registered under', false],
        ]],
        'cosmotown' => ['label' => 'Cosmotown', 'fields' => [
            'api_key' => ['API key', true],
            'base_url' => ['API base URL (from your Cosmotown reseller docs)', false],
        ]],
        'namecheap' => ['label' => 'Namecheap', 'fields' => [
            'api_user' => ['API user', false],
            'api_key' => ['API key', true],
            'username' => ['Account username (usually the API user)', false],
            'client_ip' => ['Whitelisted server IP', false],
        ]],
    ];

    protected $fillable = ['module', 'name', 'credentials', 'sandbox', 'is_active', 'is_default', 'tlds'];

    protected $hidden = ['credentials'];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'sandbox' => 'boolean',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'tlds' => 'array',
    ];

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function credential(string $key): ?string
    {
        $value = ($this->credentials ?? [])[$key] ?? null;

        return filled($value) ? (string) $value : null;
    }

    public function label(): string
    {
        return self::MODULES[$this->module]['label'] ?? $this->module;
    }
}
