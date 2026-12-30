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
 *   ?currency=USD  ->  ah_currency cookie (written by the JS switcher)  ->  the billing country of a logged-in client
 *   (owner 2026-12-30: India INR, EU EUR, others USD)  ->  session  ->  visitor country on a first visit (CF-IPCountry etc.,
 *   same rule)  ->  default (DB).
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

        $picked = $request->query('currency');
        if (is_string($picked) && $this->pricing->isCurrency($picked) && $request->hasSession()) {
            $request->session()->put('currency_picked', strtoupper($picked)); // switcher without JavaScript
        }
        $user = $request->user();

        $candidates = [
            $picked,
            $request->cookie($cookie),
            $request->hasSession() ? $request->session()->get('currency_picked') : null,
            $user?->role === 'client' && $user->country ? app(\App\Services\Billing\TaxCalculator::class)->currencyFor($user->country) : null,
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
