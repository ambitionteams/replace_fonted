<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `email.code`: an account must confirm its email with the 6-digit code before checkout. */
class EnsureEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->email_verified_at) {
            if ($request->isMethod('GET')) {
                redirect()->setIntendedUrl($request->fullUrl());
            }

            return redirect()->route('verify-email')->with('status', 'Confirm your email address to continue to checkout.');
        }

        return $next($request);
    }
}
