<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages opened over http:// go to https:// in production (owner 2026-12-28), so a password is never typed on an open
 * connection. Only when APP_URL is https, and never when a proxy in front already serves https (would loop).
 */
class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        $proxied = strtolower((string) $request->headers->get('X-Forwarded-Proto')) === 'https'
            || str_contains((string) $request->headers->get('CF-Visitor'), 'https');
        if (app()->isProduction() && ! $request->isSecure() && ! $proxied && $request->isMethodSafe()
            && ! $request->is('up') && str_starts_with((string) config('app.url'), 'https://')) {
            return redirect()->to('https://'.$request->getHost().$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
