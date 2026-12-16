<?php

namespace App\Http\Middleware;

use App\Support\Permissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards /admin. Clients (and disabled staff) get a 404, so the admin area is not advertised.
 * What a staff member may open is decided by permissions (config/permissions.php, staff roles at /{admin}/staff/roles):
 * the route name is looked up in config('permissions.routes') first; a route not in that map falls back to its
 * middleware arguments: 'staff:billing' / 'staff:support,billing' (old role names, read through permissions.legacy)
 * or 'staff:domains.manage' (permission names). Administrators pass every check.
 * With admin.require_two_factor on (default), staff must turn on two-factor sign-in before entering.
 */
class EnsureStaff
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        abort_unless($user && $user->isStaff() && ! $user->isClosed(), 404);

        $needs = Permissions::forRoute($request->route()?->getName());
        $allowed = $needs === null
            ? (! $roles || $user->hasRole(...$roles))
            : (! $needs || $user->hasAnyPermission(...$needs));
        abort_unless($allowed, 403, 'Your role cannot open this page.');

        // Two-factor is set up on the admin's own Security page (owner 2026-12-16), so that page stays open.
        if (config('admin.require_two_factor') && ! $user->hasTwoFactor() && ! $request->routeIs('admin.security*')) {
            return redirect()->route('admin.security')
                ->with('error', 'Turn on two-factor sign-in to use the admin area.');
        }

        return $next($request);
    }
}
