<?php

namespace App\Services\Domains\Lookup;

use App\Services\Domains\ChecksAvailability;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Any JSON availability API, set up at Admin > Settings > Domain search:
 *   URL      https://api.example.com/check?domain={domain}&key={key}   ({domain} required; without {key} the key is sent
 *            as "Authorization: Bearer …")
 *   Field    dot path to the answer in the JSON, e.g. "available" or "data.status"
 *   Values   comma-separated answers that mean available, e.g. "true, available" (case-insensitive)
 * A field that is present with another value means registered; a missing field or a failed request means no answer.
 */
class CustomApiLookup implements ChecksAvailability
{
    public function __construct(
        private readonly string $url,
        private readonly ?string $apiKey,
        private readonly string $field,
        private readonly string $availableValues,
    ) {}

    public function checkAvailability(array $domains): array
    {
        $headers = $this->apiKey && ! str_contains($this->url, '{key}') ? ['Authorization' => 'Bearer '.$this->apiKey] : [];
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $domain) => $pool->as($domain)->timeout((int) config('ambition.domains.timeout', 6))->acceptJson()
                ->withHeaders($headers)->get($this->urlFor($domain)),
            $domains,
        ));

        $yes = array_filter(array_map(fn ($v) => strtolower(trim($v)), explode(',', $this->availableValues)), 'strlen');
        $out = [];
        foreach ($domains as $domain) {
            $r = $responses[$domain] ?? null;
            if ($r instanceof Response && in_array($r->status(), [401, 403], true)) {
                throw new \RuntimeException("The custom API refused the request (HTTP {$r->status()}). Check the API key.");
            }
            $value = $r instanceof Response && $r->successful() ? data_get($r->json(), $this->field ?: 'available') : null;
            $out[$domain] = $value === null || is_array($value) ? null : in_array(strtolower(is_bool($value) ? ($value ? 'true' : 'false') : (string) $value), $yes, true);
        }

        return $out;
    }

    public function urlFor(string $domain): string
    {
        return strtr($this->url, ['{domain}' => rawurlencode($domain), '{key}' => rawurlencode((string) $this->apiKey)]);
    }
}
