<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A one-time OAuth authorization code (hashed, 5 minutes, bound to the app, redirect URI, PKCE challenge and client). */
class McpAuthCode extends Model
{
    public const TTL_MINUTES = 5;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(McpClient::class, 'mcp_client_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
