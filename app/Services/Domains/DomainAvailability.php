<?php

namespace App\Services\Domains;

use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Native domain availability (no WHMCS). Default driver queries public RDAP concurrently:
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
        return $this->checkMany([$domain])[0];
    }

    /**
     * Checks several domains with concurrent RDAP requests. Only definite answers
     * (available / registered) are cached, so a registry hiccup is retried next time.
     *
     * @param  string[]  $domains
     */
    public function checkMany(array $domains): array
    {
        $results = [];
        $pending = [];

        foreach ($domains as $i => $domain) {
            $split = $this->split($domain);
            if (! $split || str_contains($split[0], '.')) {
                $results[$i] = ['domain' => $domain, 'tld' => null, 'status' => self::STATUS_UNSUPPORTED];
                continue;
            }
            $cached = Cache::get($this->cacheKey($domain));
            $results[$i] = ['domain' => $domain, 'tld' => $split[1], 'status' => $cached ?? self::STATUS_UNKNOWN];
            if (! $cached) {
                $pending[$i] = $domain;
            }
        }

        foreach ($this->lookupMany($pending) as $i => $status) {
            $results[$i]['status'] = $status;
            if ($status !== self::STATUS_UNKNOWN) {
                Cache::put($this->cacheKey($pending[$i]), $status, (int) config('ambition.domains.cache_seconds', 600));
            }
        }

        ksort($results);

        return array_values($results);
    }

    /** @param  array<int,string>  $domains  @return array<int,string> */
    protected function lookupMany(array $domains): array
    {
        if (! $domains) {
            return [];
        }

        try {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn ($i) => $pool->as((string) $i)
                    ->timeout((int) config('ambition.domains.timeout', 6))
                    ->accept('application/rdap+json')
                    ->get(config('ambition.domains.rdap_endpoint').$domains[$i]),
                array_keys($domains),
            ));
        } catch (Throwable) {
            return array_map(fn () => self::STATUS_UNKNOWN, $domains);
        }

        $out = [];
        foreach (array_keys($domains) as $i) {
            $r = $responses[(string) $i] ?? null;
            $out[$i] = match (true) {
                ! $r instanceof Response => self::STATUS_UNKNOWN,
                $r->status() === 404 => self::STATUS_AVAILABLE,
                $r->successful() => self::STATUS_REGISTERED,
                default => self::STATUS_UNKNOWN,
            };
        }

        return $out;
    }

    private function cacheKey(string $domain): string
    {
        return 'domain.availability.'.$domain;
    }
}
