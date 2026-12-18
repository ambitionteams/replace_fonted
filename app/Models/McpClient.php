<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An AI app that registered itself for OAuth (RFC 7591): Claude, ChatGPT, ... It has no secret (public client, PKCE). */
class McpClient extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['redirect_uris' => 'array'];
    }

    public function allowsRedirect(string $uri): bool
    {
        return in_array($uri, (array) $this->redirect_uris, true);
    }
}
