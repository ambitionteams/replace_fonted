<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession as BaseAuthenticateSession;

/**
 * Ends sign-ins that must no longer work, at their next request: a closed account, and every session opened with an
 * older password (after a change or a reset; the session that changed it goes on). While staff are signed in as a client
 * the session is theirs, so their own account and password are checked, never the client's.
 */
class AuthenticateSession extends BaseAuthenticateSession
{
    public function handle($request, Closure $next)
    {
        $user = $request->hasSession() ? $request->user() : null;
        if ($user === null) {
            return $next($request);
        }
        if ($user->isClosed()) {
            $this->end($request, 'This account is closed. Contact support if you need it reopened.');
        }
        if (Impersonation::active()) {
            if (! Impersonation::staff()) {
                $this->end($request, 'Please sign in again.', route('admin.login'));
            }

            return $next($request);
        }

        return parent::handle($request, $next);
    }

    private function end(Request $request, string $why, ?string $to = null): never
    {
        $this->guard()->logoutCurrentDevice();
        $request->session()->flush();
        $request->session()->flash('error', $why);

        throw new AuthenticationException('Unauthenticated.', [$this->auth->getDefaultDriver()], $to ?? $this->redirectTo($request));
    }
}
