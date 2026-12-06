<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards /admin. Usage: ->middleware('staff') for any staff role, 'staff:billing' / 'staff:support,billing' for
 * specific roles (admins pass every check). Clients get a 404, so the admin area is not advertised.
 * With admin.require_two_factor on (default), staff must turn on two-factor sign-in before entering.
 */
class EnsureStaff
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        abort_unless($user && $user->isStaff() && ! $user->isClosed(), 404);
        abort_if($roles && ! $user->hasRole(...$roles), 403, 'Your role cannot open this page.');

        if (config('admin.require_two_factor') && ! $user->hasTwoFactor()) {
            return redirect()->route('dashboard.security')
                ->with('error', 'Turn on two-factor sign-in to use the admin area.');
        }

        return $next($request);
    }
}
