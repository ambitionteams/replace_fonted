<?php

namespace App\Services\Domains;

use App\Models\Domain;
use App\Services\Dns\NsLookup;
use App\Services\Domains\Lookup\WhoisLookup;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Native domain availability (no WHMCS). The source is chosen at Admin > Settings > Domain search
 * (DomainSearchSettings): a registrar API, WhoisXML API, a custom JSON API, or the default public RDAP lookup
 * (HTTP 404 -> available, HTTP 200 -> registered, anything else -> unknown; WHOIS where the registry has no RDAP). A name held
 * by one of our own clients is registered, whatever the source says, and so is one with live nameservers. Names an API leaves unanswered (or all of
 * them, when it fails) go to RDAP while the fallback is on.
 */
class DomainAvailability
{
    public const STATUS_AVAILABLE = 'available';

    public const STATUS_REGISTERED = 'registered';

    public const STATUS_UNKNOWN = 'unknown';

    public const STATUS_UNSUPPORTED = 'unsupported';

    public function __construct(private readonly PricingService $pricing, private readonly DomainSearchSettings $settings, private readonly NsLookup $ns, private readonly WhoisLookup $whois) {}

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
        if ($this->pricing->tld($domain)) {
            return null; // "co.in" is an extension itself, not a name under .in
        }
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
     * @param  bool  $fresh  an order is being placed: a remembered "available" does not count, and live nameservers are looked up too
     */
    public function checkMany(array $domains, bool $fresh = false): array
    {
        $held = rescue(fn () => Domain::held(array_values($domains))->pluck('name')->flip()->all(), [], false);
        $results = [];
        $pending = [];

        foreach ($domains as $i => $domain) {
            $split = $this->split($domain);
            if (! $split || str_contains($split[0], '.')) {
                $results[$i] = ['domain' => $domain, 'tld' => null, 'status' => self::STATUS_UNSUPPORTED];
                continue;
            }
            if (isset($held[$domain])) {
                $results[$i] = ['domain' => $domain, 'tld' => $split[1], 'status' => self::STATUS_REGISTERED];

                continue;
            }
            $cached = Cache::get($this->cacheKey($domain));
            if ($fresh && $cached === self::STATUS_AVAILABLE) {
                $cached = null;
            }
            $results[$i] = ['domain' => $domain, 'tld' => $split[1], 'status' => $cached ?? self::STATUS_UNKNOWN];
            if (! $cached) {
                $pending[$i] = $domain;
            }
        }

        foreach ($this->lookupMany($pending) as $i => $status) {
            // A name that answers in DNS has an owner, also when its registry is silent or says otherwise.
            if (($status === self::STATUS_UNKNOWN || ($fresh && $status === self::STATUS_AVAILABLE)) && $this->ns->nameservers($pending[$i])) {
                $status = self::STATUS_REGISTERED;
            }
            $results[$i]['status'] = $status;
            if ($status !== self::STATUS_UNKNOWN) {
                Cache::put($this->cacheKey($pending[$i]), $status, (int) config('ambition.domains.cache_seconds', 600));
            }
        }

        ksort($results);

        return array_values($results);
    }

    /**
     * Admin "Test domain search": checks the names with the configured source only (no cache, no RDAP fallback).
     *
     * @param  list<string>  $domains
     * @return array{source: string, results: array<string,string>, error: ?string, ms: int}
     */
    public function diagnose(array $domains): array
    {
        $started = microtime(true);
        $checker = $this->settings->checker();
        $error = null;
        $results = [];
        try {
            $answers = $checker ? $checker->checkAvailability($domains) : null;
            $rdap = $checker ? [] : $this->rdap($domains);
            foreach ($domains as $i => $domain) {
                $results[$domain] = $answers === null ? $rdap[$i] : $this->status($answers[$domain] ?? null);
            }
        } catch (Throwable $e) {
            $error = \App\Support\ErrorText::of($e);
        }

        return ['source' => $this->settings->label(), 'results' => $results, 'error' => $error, 'ms' => (int) round((microtime(true) - $started) * 1000)];
    }

    /** @param  array<int,string>  $domains  @return array<int,string> */
    protected function lookupMany(array $domains): array
    {
        if (! $domains) {
            return [];
        }

        $checker = $this->settings->checker();
        if (! $checker) {
            return $this->rdap($domains);
        }

        $answers = [];
        try {
            $answers = $checker->checkAvailability(array_values($domains));
        } catch (Throwable $e) {
            Log::warning('Domain search API failed, using '.($this->settings->fallback() ? 'RDAP' : 'no answer').': '.\App\Support\ErrorText::of($e));
        }

        $out = [];
        $retry = [];
        foreach ($domains as $i => $domain) {
            $out[$i] = $this->status($answers[$domain] ?? null);
            if ($out[$i] === self::STATUS_UNKNOWN) {
                $retry[$i] = $domain;
            }
        }
        if ($retry && $this->settings->fallback()) {
            $out = array_replace($out, $this->rdap($retry));
        }

        return $out;
    }

    private function status(?bool $available): string
    {
        return match ($available) {
            true => self::STATUS_AVAILABLE,
            false => self::STATUS_REGISTERED,
            null => self::STATUS_UNKNOWN,
        };
    }

    /**
     * Public RDAP, one request per name, concurrently. Each name goes straight to its registry's RDAP server (IANA
     * bootstrap file, cached for a day), which avoids the rate limits of the shared rdap.org proxy; names the registry
     * leaves unanswered are retried once through ambition.domains.rdap_endpoint (rdap.org). An extension without an RDAP server is
     * asked by WHOIS (WhoisLookup); with neither it stays unknown, because rdap.org answers 404 there too.
     *
     * @param  array<int,string>  $domains  @return array<int,string>
     */
    protected function rdap(array $domains): array
    {
        $fallback = (string) config('ambition.domains.rdap_endpoint');
        $out = $direct = $whois = [];
        foreach ($domains as $i => $domain) {
            $out[$i] = self::STATUS_UNKNOWN;
            if ($url = $this->registryRdap($domain)) {
                $direct[$i] = $url;
            } elseif (WhoisLookup::supports($domain)) {
                $whois[$i] = $domain;
            } elseif (! $this->bootstrap()) {
                $direct[$i] = $fallback.$domain;
            }
        }
        if ($whois) {
            $out = array_replace($out, array_map($this->status(...), $this->whois->available($whois)));
        }
        if ($direct) {
            $out = array_replace($out, $this->rdapRequests($direct));
        }

        $retry = [];
        foreach ($out as $i => $status) {
            if ($status === self::STATUS_UNKNOWN && isset($direct[$i]) && $direct[$i] !== $fallback.$domains[$i]) {
                $retry[$i] = $fallback.$domains[$i];
            }
        }

        return $retry ? array_replace($out, $this->rdapRequests($retry)) : $out;
    }

    /** @param  array<int,string>  $urls  @return array<int,string> HTTP 404 -> available, 2xx -> registered, else unknown */
    private function rdapRequests(array $urls): array
    {
        try {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn ($i) => $pool->as((string) $i)
                    ->timeout((int) config('ambition.domains.timeout', 6))
                    ->accept('application/rdap+json')
                    ->get($urls[$i]),
                array_keys($urls),
            ));
        } catch (Throwable) {
            return array_map(fn () => self::STATUS_UNKNOWN, $urls);
        }

        $out = [];
        foreach (array_keys($urls) as $i) {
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

    /** The registry's own RDAP URL for the name, from the IANA bootstrap (null: unknown TLD or bootstrap off). */
    private function registryRdap(string $domain): ?string
    {
        $base = $this->bootstrap()[substr(strrchr('.'.$domain, '.'), 1)] ?? null;

        return $base ? rtrim($base, '/').'/domain/'.$domain : null;
    }

    /** @return array<string,string> TLD => RDAP base URL (https preferred). Cached a day; a failed fetch is retried after an hour. */
    private function bootstrap(): array
    {
        $url = config('ambition.domains.rdap_bootstrap');
        if (! $url) {
            return [];
        }
        try {
            if (is_array($map = Cache::get('domain.rdap.bootstrap'))) {
                return $map;
            }
            $map = [];
            $services = Http::timeout(5)->acceptJson()->get($url)->json('services');
            foreach (is_array($services) ? $services : [] as [$tlds, $bases]) {
                $base = collect($bases)->first(fn ($b) => str_starts_with($b, 'https://')) ?? ($bases[0] ?? null);
                foreach ($base ? $tlds : [] as $tld) {
                    $map[strtolower($tld)] = $base;
                }
            }
            Cache::put('domain.rdap.bootstrap', $map, $map ? 86400 : 3600);

            return $map;
        } catch (Throwable) {
            return [];
        }
    }

    private function cacheKey(string $domain): string
    {
        return 'domain.availability.'.$domain;
    }
}
