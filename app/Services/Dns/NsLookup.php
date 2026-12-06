<?php

namespace App\Services\Dns;

use Illuminate\Support\Facades\Cache;

/** Live nameserver lookup (public DNS), cached for a few minutes. Swappable in tests. */
class NsLookup
{
    /** @return string[] lowercase NS hostnames, empty when the lookup fails */
    public function nameservers(string $domain): array
    {
        return Cache::remember('dns.ns.'.strtolower($domain), 300, function () use ($domain) {
            $records = @dns_get_record($domain.'.', DNS_NS) ?: [];

            return collect($records)->pluck('target')->filter()->map(fn ($ns) => strtolower(rtrim($ns, '.')))->sort()->values()->all();
        });
    }

    public function forget(string $domain): void
    {
        Cache::forget('dns.ns.'.strtolower($domain));
    }
}
