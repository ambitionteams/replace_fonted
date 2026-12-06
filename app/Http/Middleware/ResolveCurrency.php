<?php

namespace App\Http\Middleware;

use App\Services\Pricing\PricingService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides the visitor's currency, in priority order:
 *   ?currency=USD  ->  ah_currency cookie (written by the JS switcher)  ->  session  ->  default (DB).
 * The result is mirrored to the session (used by cart/checkout) and shared with all views.
 */
class ResolveCurrency
{
    public function __construct(private readonly PricingService $pricing) {}

    public function handle(Request $request, Closure $next): Response
    {
        $cookie = config('ambition_pricing.currency_cookie');

        $candidates = [
            $request->query('currency'),
            $request->cookie($cookie),
            $request->hasSession() ? $request->session()->get('currency') : null,
        ];

        $code = null;
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $this->pricing->isCurrency($candidate)) {
                $code = strtoupper($candidate);
                break;
            }
        }

        $this->pricing->setCurrency($code);
        $current = $this->pricing->currency();

        if ($request->hasSession()) {
            $request->session()->put('currency', $current);
        }

        View::share('currency', $current);

        return $next($request);
    }
}
