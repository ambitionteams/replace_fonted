<?php

namespace App\Support;

use App\Models\SiteSetting;
use App\Services\Brand\BrandService;

/**
 * Client MCP switches (owner 2026-12-18), at /{admin}/settings#mcp.
 * - enabled(): emergency switch. Off = /mcp and the OAuth endpoints refuse every request at once; tokens are kept, so
 *   switching it back on restores the connections. Default off.
 * - actionsEnabled(): off = every connection is read only (no changes, no payments) until switched back on. Default on.
 * Extra rights a client ticks when connecting (SCOPES): payments and details. Never possible through MCP, whatever is
 * ticked: auth (EPP) codes, deleting and cancelling anything, passwords.
 */
final class Mcp
{
    /** Optional rights, ticked by the client on the connect screen (or when making a personal token). */
    public const SCOPES = [
        'payments' => ['Make payments', 'Pay your unpaid invoices from your wallet balance.'],
        'details' => ['Change account details', 'Update your billing address, phone and company details (never your login email).'],
    ];

    /** Never allowed for AI apps (shown on the connect screen and the MCP pages). */
    public const NEVER = [
        'Auth (EPP) code' => 'AI apps never see or request a domain transfer code.',
        'Delete' => 'Nothing can be deleted: no DNS record, service, domain or account.',
        'Cancel' => 'No service, domain, order or invoice can be cancelled.',
        'Passwords' => 'Passwords, the support PIN and login codes are never shown or changed.',
    ];

    public static function enabled(): bool
    {
        $saved = app(BrandService::class)->saved()['mcp_enabled'] ?? null;

        return $saved !== null && filter_var($saved, FILTER_VALIDATE_BOOLEAN);
    }

    public static function set(bool $on): void
    {
        SiteSetting::updateOrCreate(['key' => 'mcp_enabled'], ['value' => $on ? '1' : '0']);
    }

    public static function actionsEnabled(): bool
    {
        $saved = app(BrandService::class)->saved()['mcp_actions'] ?? null;

        return $saved === null || filter_var($saved, FILTER_VALIDATE_BOOLEAN);
    }

    public static function setActions(bool $on): void
    {
        SiteSetting::updateOrCreate(['key' => 'mcp_actions'], ['value' => $on ? '1' : '0']);
    }

    /** Keeps only known optional scopes, in a fixed order. @return list<string> */
    public static function cleanScopes(mixed $scopes): array
    {
        $scopes = is_array($scopes) ? $scopes : [];

        return array_values(array_filter(array_keys(self::SCOPES), fn (string $s) => in_array($s, $scopes, true)));
    }

    /** The OAuth `scope` string for a connection. */
    public static function scopeString(array $scopes): string
    {
        return implode(' ', array_merge(['account'], self::cleanScopes($scopes)));
    }

    public static function endpoint(): string
    {
        return url('/mcp');
    }
}
