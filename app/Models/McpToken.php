<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A client's MCP access token (personal, made on /dashboard/ai-access, or issued to an OAuth app). Only the SHA-256 hash
 * is stored; the plain token is shown once in the POST response (personal) or sent once to the app (OAuth).
 */
class McpToken extends Model
{
    public const PREFIX = 'ahmcp_';

    public const OAUTH_ACCESS_MINUTES = 60;

    public const OAUTH_REFRESH_DAYS = 30;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'refresh_hash'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'expires_at' => 'datetime', 'refresh_expires_at' => 'datetime', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /** A new random secret: prefix + 48 characters (about 285 bits). */
    public static function newSecret(string $prefix = self::PREFIX): string
    {
        return $prefix.Str::random(48);
    }

    /** The live token for a presented secret, or null (unknown, revoked, expired). */
    public static function findActive(string $plain): ?self
    {
        if (strlen($plain) < 20 || strlen($plain) > 120) {
            return null;
        }

        return static::active()->where('token_hash', static::hash($plain))->first();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Still usable as a connection: the access token is live, or the app can refresh it. */
    public function scopeConnected(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())
            ->orWhere(fn ($r) => $r->whereNotNull('refresh_hash')->where('refresh_expires_at', '>', now())));
    }

    public function revoke(): void
    {
        if (! $this->revoked_at) {
            $this->forceFill(['revoked_at' => now(), 'refresh_hash' => null])->save();
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(McpClient::class, 'mcp_client_id');
    }
}
