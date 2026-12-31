<?php

namespace App\Services\Dns;

use App\Models\DnsProvider;
use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Service;
use App\Services\Dns\Drivers\CloudflareDriver;
use App\Services\Dns\Drivers\PowerDnsDriver;
use App\Services\Dns\Drivers\VpsBindDriver;
use App\Services\Dns\Drivers\WhmDnsDriver;
use App\Services\Registrars\DomainOperations;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * DNS hosting: one zone per domain at a DnsProvider (Cloudflare or our PowerDNS VPS). Our dns_records table is the
 * source of truth; every change is pushed to the provider. Domains with no zone keep the old path (records pushed to
 * the registrar's DNS). Like Provisioner and DomainOperations, methods return [ok, message] and store the technical
 * error on the domain (dns_error) instead of throwing at the client.
 */
class DnsManager
{
    public function __construct(private readonly DomainOperations $registrars, private readonly NsLookup $lookup) {}

    public function driver(DnsProvider $provider): DnsDriver
    {
        return match ($provider->driver) {
            'whm_dns' => new WhmDnsDriver($provider),
            'cloudflare' => new CloudflareDriver($provider),
            'powerdns' => new PowerDnsDriver($provider),
            'vps_bind' => new VpsBindDriver($provider),
            default => throw new DnsException("Unknown DNS driver {$provider->driver}."),
        };
    }

    /** Creates the zone, seeds default records when empty, pushes them and points the domain's nameservers at the zone. */
    public function enable(Domain $domain, ?DnsProvider $provider = null, bool $forClient = false): array
    {
        $provider ??= DnsProvider::default();
        if (! $provider) {
            return [false, 'No DNS provider is set up yet. Add Cloudflare or a PowerDNS server under DNS manager > Providers.'];
        }

        try {
            $driver = $this->driver($provider);
            $zone = $driver->createZone($domain->name);
            // The zone may already serve the live website and mail (a cPanel account makes one): read it first, because push()
            // makes the provider match our records exactly. When it cannot be read, nothing is published.
            $live = ($zone['existed'] ?? true) ? $driver->records($zone['id'], $domain->name) : [];
        } catch (DnsException $e) {
            $domain->update(['dns_error' => $e->getMessage()]);
            Audit::log('dns.zone_failed', $domain, ['provider' => $provider->name, 'error' => $e->getMessage()]);

            return [false, 'The DNS zone could not be created. '.$e->getMessage()];
        }

        $domain->update(['dns_provider_id' => $provider->id, 'dns_zone_id' => $zone['id'], 'dns_nameservers' => $zone['nameservers'], 'dns_error' => null]);
        Audit::log('dns.zone_created', $domain, ['provider' => $provider->name, 'nameservers' => $zone['nameservers']]);
        $this->keepLiveRecords($domain, $live);
        if (! $domain->dnsRecords()->exists()) {
            $this->applyTemplate($domain);
        }
        [$ok, $message] = $this->push($domain->refresh());

        $nsMessage = '';
        $norm = fn ($list) => collect($list)->map(fn ($n) => strtolower(rtrim((string) $n, '.')))->filter()->sort()->values()->all();
        if ($domain->status === 'active' && $zone['nameservers'] && $norm($zone['nameservers']) !== $norm($domain->nameservers ?? [])) {
            [$nsOk, $nsMessage] = $this->registrars->setNameservers($domain, $zone['nameservers']);
            if ($nsOk) {
                $domain->update(['nameservers' => $zone['nameservers']]);
                [, $nsMessage] = $this->registrars->nameserverResult($domain, $zone['nameservers'], $forClient);
            }
        }

        return [$ok, $ok ? trim('DNS zone created at '.$provider->name.'. '.$nsMessage) : $message];
    }

    /**
     * Takes the records of a zone that existed before us into our table. Where both have an address, alias or SPF for one name, ours
     * is the newer wish and stays alone.
     *
     * @param  array<int, array>  $live
     */
    private function keepLiveRecords(Domain $domain, array $live): void
    {
        $ours = $domain->dnsRecords()->get();
        $spf = fn ($r) => $r['type'] === 'TXT' && str_starts_with(strtolower($r['content']), 'v=spf1');
        $add = array_filter($live, fn ($r) => in_array($r['type'], DnsRecord::TYPES, true) && ! $ours->contains(fn ($o) => $o->name === $r['name'] && (
            $o->type === 'CNAME' || $r['type'] === 'CNAME'
            || ($o->type === $r['type'] && (in_array($r['type'], ['A', 'AAAA'], true) || $o->content === $r['content'] || ($spf($o) && $spf($r))))
        )));
        DB::transaction(function () use ($domain, $add) {
            foreach ($add as $r) {
                $domain->dnsRecords()->create($r);
            }
        });
        if ($add) {
            Audit::log('dns.imported', $domain, ['records' => count($add), 'from' => 'existing zone']);
        }
    }

    /** Pushes every record of the domain to its zone (or to the registrar DNS when the domain has no zone). */
    public function push(Domain $domain): array
    {
        if (! $domain->hasDnsZone()) {
            return $this->registrars->pushDns($domain);
        }

        $records = $domain->dnsRecords()->get();
        try {
            $ids = $this->driver($domain->dnsProvider)->push($domain->dns_zone_id, $domain->name, $records->map(fn (DnsRecord $r) => $r->only(['type', 'name', 'content', 'ttl', 'priority', 'proxied', 'remote_id']))->all());
        } catch (DnsException $e) {
            $domain->update(['dns_error' => $e->getMessage()]);
            Audit::log('dns.push_failed', $domain, ['error' => $e->getMessage()]);

            return [false, 'Saved here, but the DNS server did not accept the change yet. Our team has been alerted.'];
        }

        DB::transaction(function () use ($records, $ids, $domain) {
            foreach ($records->values() as $i => $record) {
                if (($ids[$i] ?? null) !== $record->remote_id) {
                    $record->update(['remote_id' => $ids[$i] ?? null]);
                }
            }
            $domain->update(['dns_synced_at' => now(), 'dns_error' => null]);
        });

        return [true, 'Published to '.$domain->dnsProvider->name.'.'];
    }

    /** Replaces our records with what the provider holds (after changes made in the Cloudflare dashboard, say). */
    public function import(Domain $domain): array
    {
        if (! $domain->hasDnsZone()) {
            return [false, 'This domain has no DNS zone to import from.'];
        }
        try {
            $remote = $this->driver($domain->dnsProvider)->records($domain->dns_zone_id, $domain->name);
        } catch (DnsException $e) {
            $domain->update(['dns_error' => $e->getMessage()]);

            return [false, $e->getMessage()];
        }

        $remote = array_values(array_filter($remote, fn ($r) => in_array($r['type'], DnsRecord::TYPES, true)));
        if (! $remote && $domain->dnsRecords()->exists()) {
            return [false, $domain->dnsProvider->name.' returned no records for this zone, so nothing was changed. Your records are still here.'];
        }

        DB::transaction(function () use ($domain, $remote) {
            $domain->dnsRecords()->delete();
            foreach ($remote as $r) {
                $domain->dnsRecords()->create($r);
            }
            $domain->update(['dns_synced_at' => now(), 'dns_error' => null]);
        });
        Audit::log('dns.imported', $domain, ['records' => count($remote)]);

        return [true, count($remote).' records imported from '.$domain->dnsProvider->name.'.'];
    }

    /** Deletes the zone at the provider. Records stay here, so DNS can be turned on again later. */
    public function disable(Domain $domain): array
    {
        if ($domain->hasDnsZone()) {
            try {
                $this->driver($domain->dnsProvider)->deleteZone($domain->dns_zone_id, $domain->name);
            } catch (DnsException $e) {
                return [false, $e->getMessage()];
            }
        }
        Audit::log('dns.zone_deleted', $domain, ['provider' => $domain->dnsProvider?->name]);
        $domain->update(['dns_provider_id' => null, 'dns_zone_id' => null, 'dns_nameservers' => null, 'dns_synced_at' => null, 'dns_error' => null]);
        $domain->dnsRecords()->update(['remote_id' => null]);

        return [true, 'DNS zone deleted at the provider. The records are kept here.'];
    }

    /**
     * Default records: website and mail on the hosting server of the client's service for this domain (or the
     * configured default IP), www as an alias, SPF for mail.
     *
     * @return int records created
     */
    public function applyTemplate(Domain $domain, bool $replace = false): int
    {
        $ip = Service::where('user_id', $domain->user_id)->where('domain', $domain->name)->whereIn('status', ['active', 'suspended', 'pending'])
            ->with('server')->get()->map(fn ($s) => $s->server?->ip_address)->filter()->first() ?: config('dns.default_ip');

        $records = [];
        if ($ip) {
            $records[] = ['type' => 'A', 'name' => '@', 'content' => $ip, 'ttl' => 3600];
            $records[] = ['type' => 'A', 'name' => 'mail', 'content' => $ip, 'ttl' => 3600];
            $records[] = ['type' => 'MX', 'name' => '@', 'content' => 'mail.'.$domain->name, 'ttl' => 3600, 'priority' => 10];
            $records[] = ['type' => 'TXT', 'name' => '@', 'content' => 'v=spf1 a mx ~all', 'ttl' => 3600];
        }
        $records[] = ['type' => 'CNAME', 'name' => 'www', 'content' => $domain->name, 'ttl' => 3600];

        DB::transaction(function () use ($domain, $records, $replace) {
            if ($replace) {
                $domain->dnsRecords()->delete();
            }
            foreach ($records as $r) {
                $domain->dnsRecords()->create($r);
            }
        });

        return count($records);
    }

    /**
     * Live check that the domain uses the expected nameservers.
     *
     * @return array{state: 'ok'|'other'|'unknown', current: string[], expected: string[]}
     */
    public function nameserverStatus(Domain $domain, bool $fresh = false): array
    {
        if ($fresh) {
            $this->lookup->forget($domain->name);
        }
        $expected = array_map(fn ($n) => strtolower(rtrim($n, '.')), $domain->expectedNameservers());
        $current = $this->lookup->nameservers($domain->name);
        $state = ! $current ? 'unknown' : (! array_diff($current, $expected) && ! array_diff($expected, $current) ? 'ok' : 'other');

        return ['state' => $state, 'current' => $current, 'expected' => $expected];
    }

    /** BIND zone file of our records (for backup or moving elsewhere). */
    public function zoneFile(Domain $domain): string
    {
        $zone = $domain->name.'.';
        $lines = ['; Zone file for '.$domain->name.', exported '.now()->toIso8601String(), '$ORIGIN '.$zone, '$TTL 3600', ''];
        foreach ($domain->expectedNameservers() as $ns) {
            $lines[] = "@\t3600\tIN\tNS\t".rtrim($ns, '.').'.';
        }
        $abs = fn (string $v) => str_ends_with($v, '.') ? $v : $v.'.';
        foreach ($domain->dnsRecords()->get() as $r) {
            $content = match ($r->type) {
                'CNAME', 'NS' => $abs($r->content),
                'MX' => $r->priority.' '.$abs($r->content),
                'SRV' => $r->priority.' '.preg_replace_callback('/(\S+)$/', fn ($m) => $abs($m[1]), $r->content),
                'TXT' => RecordRules::quoteTxt($r->content),
                default => $r->content,
            };
            $lines[] = $r->name."\t".($r->ttl > 1 ? $r->ttl : 300)."\tIN\t{$r->type}\t{$content}";
        }

        return implode("\n", $lines)."\n";
    }
}
