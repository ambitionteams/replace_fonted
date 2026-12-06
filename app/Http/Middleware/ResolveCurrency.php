<?php

namespace App\Http\Middleware;

use App\Services\Geo\CountryResolver;
use App\Services\Pricing\PricingService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides the visitor's currency, in priority order:
 *   ?currency=USD  ->  ah_currency cookie (written by the JS switcher)  ->  session
 *   ->  visitor country on a first visit (CF-IPCountry etc.: India -> INR, elsewhere -> USD)  ->  default (DB).
 * The result is mirrored to the session (used by cart/checkout) and shared with all views.
 */
class ResolveCurrency
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly CountryResolver $geo,
    ) {}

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

        $code ??= $this->fromCountry($request);

        $this->pricing->setCurrency($code);
        $current = $this->pricing->currency();

        if ($request->hasSession()) {
            $request->session()->put('currency', $current);
        }

        View::share('currency', $current);

        return $next($request);
    }

    private function fromCountry(Request $request): ?string
    {
        $country = $this->geo->resolve($request);
        if (! $country) {
            return null;
        }
        $map = config('billing.currency_by_country');
        $code = $map[$country] ?? $map['*'] ?? null;

        return $code && $this->pricing->isCurrency($code) ? strtoupper($code) : null;
    }
}
