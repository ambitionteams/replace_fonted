<?php

namespace App\Services\Domains\Lookup;

use App\Services\Domains\ChecksAvailability;
use App\Services\Email\ResellerClubClient;

/**
 * Domain availability from ResellerClub, with the reseller ID + API key saved under Settings > Email provider:
 * GET domains/available.json?domain-name=mybrand&tlds=com&tlds=in -> {"mybrand.com": {"status": "available" |
 * "regthroughus" | "regthroughothers"}, ...}. One call per name (all its extensions at once). Throws on a refused
 * key or IP, so the search can fall back to RDAP.
 */
class ResellerClubLookup implements ChecksAvailability
{
    public function __construct(private readonly ResellerClubClient $api) {}

    public function checkAvailability(array $domains): array
    {
        $byName = [];
        foreach ($domains as $domain) {
            [$sld, $tld] = array_pad(explode('.', $domain, 2), 2, '');
            if ($tld !== '') {
                $byName[$sld][] = $tld;
            }
        }

        $out = array_fill_keys($domains, null);
        foreach ($byName as $sld => $tlds) {
            $data = $this->api->get((string) config('email_providers.resellerclub.availability_path', 'domains/available.json'), [
                'domain-name' => $sld,
                'tlds' => array_values(array_unique($tlds)),
            ]);
            foreach ($data as $name => $info) {
                $name = strtolower((string) $name);
                if (! array_key_exists($name, $out)) {
                    continue;
                }
                $status = strtolower((string) (is_array($info) ? ($info['status'] ?? '') : $info));
                $out[$name] = match (true) {
                    $status === 'available' => true,
                    str_starts_with($status, 'regthrough'), $status === 'registered', $status === 'unavailable' => false,
                    default => null,
                };
            }
        }

        return $out;
    }
}
