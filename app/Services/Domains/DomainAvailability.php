<?php

namespace App\Services\Domains;

use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Native domain availability (no WHMCS). Default driver queries public RDAP:
 *   HTTP 404 -> available, HTTP 200 -> registered, anything else -> unknown.
 * A registrar API driver (for premium pricing / reserved names) can replace
 * lookup() later without changing callers.
 */
class DomainAvailability
{
    public const STATUS_AVAILABLE = 'available';

    public const STATUS_REGISTERED = 'registered';

    public const STATUS_UNKNOWN = 'unknown';

    public const STATUS_UNSUPPORTED = 'unsupported';

    public function __construct(private readonly PricingService $pricing) {}

    /** Lower-cases, strips scheme/www/path. Returns null when the input is not a valid domain or label. */
    public static function normalise(string $input): ?string
    {
        $d = strtolower(trim($input));
        $d = preg_replace('#^[a-z]+://#', '', $d);
        $d = preg_replace('#[/?\#].*$#', '', $d);
        $d = preg_replace('/^www\./', '', $d);
        $d = rtrim($d, '.');

        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

        return preg_match("/^{$label}(?:\.{$label})*$/", $d) ? $d : null;
    }

    /** Splits "example.co.in" into ['example', 'co.in'] using the TLDs we sell (longest match). */
    public function split(string $domain): ?array
    {
        $parts = explode('.', $domain);
        for ($i = 1; $i < count($parts); $i++) {
            $tld = implode('.', array_slice($parts, $i));
            if ($this->pricing->tld($tld)) {
                return [implode('.', array_slice($parts, 0, $i)), $tld];
            }
        }

        return null;
    }

    public function check(string $domain): array
    {
        $split = $this->split($domain);
        if (! $split || str_contains($split[0], '.')) {
            return ['domain' => $domain, 'tld' => null, 'status' => self::STATUS_UNSUPPORTED];
        }

        $status = Cache::remember(
            'domain.availability.'.$domain,
            (int) config('ambition.domains.cache_seconds', 600),
            fn () => $this->lookup($domain),
        );

        return ['domain' => $domain, 'tld' => $split[1], 'status' => $status];
    }

    protected function lookup(string $domain): string
    {
        try {
            $response = Http::timeout((int) config('ambition.domains.timeout', 6))
                ->accept('application/rdap+json')
                ->get(config('ambition.domains.rdap_endpoint').$domain);

            return match (true) {
                $response->status() === 404 => self::STATUS_AVAILABLE,
                $response->successful() => self::STATUS_REGISTERED,
                default => self::STATUS_UNKNOWN,
            };
        } catch (Throwable) {
            return self::STATUS_UNKNOWN;
        }
    }
}
