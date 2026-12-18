<?php

namespace App\Support;

use App\Models\SiteSetting;
use App\Services\Brand\BrandService;

/**
 * Emergency switch for the client MCP (owner 2026-12-18), at /{admin}/settings#mcp. Off = /mcp and the OAuth endpoints
 * refuse every request at once; tokens are kept, so switching it back on restores the connections. Default off.
 */
final class Mcp
{
    public static function enabled(): bool
    {
        $saved = app(BrandService::class)->saved()['mcp_enabled'] ?? null;

        return $saved !== null && filter_var($saved, FILTER_VALIDATE_BOOLEAN);
    }

    public static function set(bool $on): void
    {
        SiteSetting::updateOrCreate(['key' => 'mcp_enabled'], ['value' => $on ? '1' : '0']);
    }

    public static function endpoint(): string
    {
        return url('/mcp');
    }
}
