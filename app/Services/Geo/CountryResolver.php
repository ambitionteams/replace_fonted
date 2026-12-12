<?php

namespace App\Services\Geo;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Best-effort visitor country (ISO 3166-1 alpha-2) for the default currency on a first visit.
 *
 *   1. A CDN / proxy country header (Cloudflare CF-IPCountry, CloudFront, App Engine, X-Country-Code ...).
 *   2. HTTP GeoIP lookup (GEOIP_LOOKUP_URL with {ip}, default api.country.is, "off" disables), cached per IP, 1.5 s timeout.
 *
 * Only ever used to pick a default: a visitor's own choice (switcher cookie / session) always wins, and the
 * billing currency at checkout follows the billing address, never this guess.
 */
class CountryResolver
{
    public function resolve(Request $request): ?string
    {
        foreach ((array) config('ambition_pricing.geo.headers', []) as $header) {
            if ($code = $this->clean($request->header($header))) {
                return $code;
            }
        }

        return $this->lookup($request->ip());
    }

    private function lookup(?string $ip): ?string
    {
        $url = config('ambition_pricing.geo.lookup_url');
        if (! $url || ! $ip || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        try {
            return Cache::remember('geoip.'.sha1($ip), now()->addDay(), function () use ($url, $ip) {
                $body = Http::timeout(1.5)->get(str_replace('{ip}', urlencode($ip), $url))->body();
                $json = json_decode($body, true);
                $raw = is_array($json) ? ($json['country_code'] ?? $json['countryCode'] ?? $json['country'] ?? null) : $body;

                return $this->clean(is_string($raw) ? $raw : null) ?? '';
            }) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Two letters, upper case; Cloudflare's XX (unknown) and T1 (Tor) count as unknown. */
    private function clean(?string $value): ?string
    {
        $code = strtoupper(trim((string) $value));

        return preg_match('/^[A-Z]{2}$/', $code) && ! in_array($code, ['XX', 'T1', 'ZZ'], true) ? $code : null;
    }
}
