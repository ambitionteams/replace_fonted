<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While staff are signed in as a client ("Log in as client"), changes that only the client may make are locked:
 * password, support PIN, two-step, AI access, transfers, EPP codes and service passwords. Reading pages stays open.
 */
class BlockWhileImpersonating
{
    public const LOCKED = [
        'dashboard.account.password', 'dashboard.account.pin', 'dashboard.security.*', 'dashboard.mcp.*', 'mcp.oauth.decide',
        'dashboard.transfers.*', 'dashboard.domains.epp', 'dashboard.services.panel-password', 'dashboard.services.panel-login', 'dashboard.services.email-password',
        'dashboard.services.server-password', 'dashboard.vps.password', 'dashboard.servers.password', 'dashboard.servers.saved-password',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD') && Impersonation::active()
            && $request->routeIs(...self::LOCKED)) {
            return back()->with('error', 'Only the client can do this. You are signed in as the client from the admin.');
        }

        return $next($request);
    }
}
