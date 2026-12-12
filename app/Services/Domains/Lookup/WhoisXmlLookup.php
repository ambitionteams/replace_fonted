<?php

namespace App\Services\Domains\Lookup;

use App\Services\Domains\ChecksAvailability;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * WhoisXML API Domain Availability (https://domain-availability.whoisxmlapi.com/api/documentation/making-requests):
 * GET /api/v1?apiKey=…&domainName=…&outputFormat=JSON -> {"DomainInfo": {"domainAvailability": "AVAILABLE" | "UNAVAILABLE"}}.
 * One request per name, sent concurrently. A bad key answers HTTP 401/403 with an error message.
 */
class WhoisXmlLookup implements ChecksAvailability
{
    private const URL = 'https://domain-availability.whoisxmlapi.com/api/v1';

    public function __construct(private readonly string $apiKey) {}

    public function checkAvailability(array $domains): array
    {
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $domain) => $pool->as($domain)->timeout((int) config('ambition.domains.timeout', 6))->acceptJson()
                ->get(self::URL, ['apiKey' => $this->apiKey, 'domainName' => $domain, 'outputFormat' => 'JSON', 'credits' => 'DA']),
            $domains,
        ));

        $out = [];
        foreach ($domains as $domain) {
            $r = $responses[$domain] ?? null;
            if ($r instanceof Response && in_array($r->status(), [401, 403], true)) {
                throw new \RuntimeException('WhoisXML API refused the key: '.(data_get($r->json(), 'messages') ?: data_get($r->json(), 'ErrorMessage.msg') ?: "HTTP {$r->status()}"));
            }
            $state = $r instanceof Response && $r->successful() ? strtoupper((string) data_get($r->json(), 'DomainInfo.domainAvailability')) : '';
            $out[$domain] = match ($state) {
                'AVAILABLE' => true,
                'UNAVAILABLE' => false,
                default => null,
            };
        }

        return $out;
    }
}
