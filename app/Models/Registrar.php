<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A domain registrar account (modules in config/registrars.php). Credentials are an encrypted JSON object. */
class Registrar extends Model
{
    /** module => label, class, fields, docs, manual, experimental (config/registrars.php). */
    public static function modules(): array
    {
        return (array) config("registrars.modules", []);
    }

    public function isManual(): bool
    {
        return (bool) (self::modules()[$this->module]["manual"] ?? false);
    }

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
        return self::modules()[$this->module]['label'] ?? $this->module;
    }
}
