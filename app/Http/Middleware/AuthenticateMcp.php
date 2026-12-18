<?php

namespace App\Http\Middleware;

use App\Models\McpToken;
use App\Support\Mcp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards /mcp: the admin switch, the Origin header (DNS rebinding, MCP spec) and a Bearer token from the
 * Authorization header only (never the URL). The token's owner must be an open client account (never staff).
 */
class AuthenticateMcp
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Mcp::enabled()) {
            return response()->json(['error' => 'mcp_disabled', 'error_description' => 'AI assistant access is switched off for now.'], 503);
        }
        $origin = $request->headers->get('Origin');
        if ($origin !== null && $origin !== 'null' && ! self::trustedOrigin($origin)) {
            return response()->json(['error' => 'forbidden_origin'], 403);
        }

        $token = $request->bearerToken();
        $record = $token ? McpToken::findActive($token) : null;
        $user = $record?->user;
        if (! $record || ! $user || $user->isStaff() || $user->isClosed()) {
            return response()->json(['error' => 'invalid_token', 'error_description' => 'Sign in again or create a new token in your client area.'], 401, [
                'WWW-Authenticate' => 'Bearer realm="mcp", resource_metadata="'.url('/.well-known/oauth-protected-resource').'"'.($token ? ', error="invalid_token"' : ''),
            ]);
        }

        if (! $record->last_used_at || $record->last_used_at->lt(now()->subMinute())) {
            $record->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
        }
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('mcp_token', $record);

        return $next($request);
    }

    /** Browsers may only call from our own site; AI apps call server-to-server without an Origin. */
    private static function trustedOrigin(string $origin): bool
    {
        $host = parse_url($origin, PHP_URL_HOST);
        $ours = parse_url(config('app.url'), PHP_URL_HOST);

        return is_string($host) && $host !== '' && ($host === $ours || $host === request()->getHost());
    }
}
