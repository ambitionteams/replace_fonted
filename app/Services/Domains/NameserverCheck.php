<?php

namespace App\Services\Domains;

use App\Models\DnsProvider;
use App\Models\Domain;
use App\Models\Server;
use App\Services\Dns\NsLookup;

/**
 * Reads a domain's live nameservers from public DNS and labels them:
 * ours    = every NS is one of ours (billing nameservers, a hosting server's, a DNS provider's, the zone's own),
 * waiting = nameservers were saved here (client or staff) but public DNS does not show them yet,
 * other   = points somewhere else,
 * none    = no NS answer (not registered, expired or not delegated).
 */
class NameserverCheck
{
    public const LABELS = [
        'ours' => ['Our nameservers', 'pill-good'],
        'waiting' => ['Saved, not live yet', 'pill-warn'],
        'other' => ['Other nameservers', 'pill-info'],
        'none' => ['No nameservers', 'pill-bad'],
    ];

    private ?array $ours = null;

    public function __construct(private NsLookup $lookup) {}

    public function check(Domain $domain): string
    {
        $this->lookup->forget($domain->name);
        $live = $this->lookup->nameservers($domain->name);
        $status = $this->status($domain, $live);
        $domain->forceFill(['ns_live' => $live, 'ns_status' => $status, 'ns_checked_at' => now()])->saveQuietly();
        // A pending client request (owner 2026-12-19) is done once public DNS shows exactly those nameservers.
        if ($domain->ns_requested && $live !== [] && $this->normalise((array) $domain->ns_requested) === $live) {
            $domain->forceFill(['nameservers' => $live])->saveQuietly();
            app(\App\Services\Registrars\DomainOperations::class)->settleNameserverRequest($domain);
            $status = $this->status($domain, $live);
            $domain->forceFill(['ns_status' => $status])->saveQuietly();
        }

        return $status;
    }

    /** @param  string[]  $live */
    public function status(Domain $domain, array $live): string
    {
        if ($live === []) {
            return 'none';
        }
        $saved = $this->normalise((array) $domain->nameservers);
        if ($saved !== [] && $saved !== $live) {
            return 'waiting';
        }
        $ours = array_merge($this->ours(), $this->normalise((array) $domain->dns_nameservers));

        return array_diff($live, $ours) === [] ? 'ours' : 'other';
    }

    /** @return string[] */
    public function ours(): array
    {
        return $this->ours ??= array_values(array_unique(array_merge(
            $this->normalise((array) config('billing.nameservers')),
            $this->normalise(Server::pluck('nameservers')->flatten()->all()),
            $this->normalise(DnsProvider::pluck('nameservers')->flatten()->all()),
        )));
    }

    /** @return string[] sorted, lowercase, no trailing dot */
    private function normalise(array $ns): array
    {
        $ns = array_values(array_unique(array_filter(array_map(fn ($n) => strtolower(rtrim(trim((string) $n), '.')), $ns))));
        sort($ns);

        return $ns;
    }
}
