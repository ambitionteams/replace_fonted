<?php

namespace App\Services\Registrars\Drivers;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Registrars\ManagesDns;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Vebonix (reseller.vebonix.com / cp.vebonix.com) is a white-label LogicBoxes reseller: its storefront is a LogicBoxes
 * "SuperSite 2" (reseller id 684368) and its control panel is the LogicBoxes OrderBox panel. A LogicBoxes sub-reseller
 * uses the standard LogicBoxes / ResellerClub HTTP API (https://manage.resellerclub.com/kb/answer/744) with its own
 * reseller ID and API key: https://httpapi.com/api/{path}.json?auth-userid=…&api-key=…, sandbox
 * https://test.httpapi.com/api/. Reads are GET, writes POST (form); repeated params (ns=…&ns=…) are sent repeated.
 * The server IP must be whitelisted in the Vebonix control panel (Settings > API). Errors answer
 * {"status": "ERROR", "message": "…"} (or {"status": "error", "error": "…"}).
 *
 * Verified from the LogicBoxes KB: dns/manage/search-records (GET: domain-name, type, no-of-records, page-no),
 * dns/manage/add-{ipv4|ipv6|cname|mx|ns|txt|srv}-record (POST: domain-name, host, value, ttl, priority, port, weight),
 * dns/manage/delete-*-record (POST: domain-name, host, value).
 * Unverified (standard LogicBoxes calls, not re-read for this driver, not tested against a Vebonix account):
 * billing/reseller-balance, domains/orderid, domains/details-by-name (endtime, orderstatus, ns1…), domains/details
 * (domsecret), domains/modify-ns, domains/enable|disable-theft-protection, domains/renew, dns/activate, and whether
 * Vebonix enables API access for its sub-resellers at all. Register and transfer need LogicBoxes customer and contact
 * IDs, so they are done by hand.
 */
class VebonixDriver implements ManagesDns, RegistrarDriver
{
    /** Our type => LogicBoxes record segment. CAA is not offered by LogicBoxes DNS. */
    private const TYPES = ['A' => 'ipv4', 'AAAA' => 'ipv6', 'CNAME' => 'cname', 'MX' => 'mx', 'NS' => 'ns', 'TXT' => 'txt', 'SRV' => 'srv'];

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $data = $this->call('GET', 'billing/reseller-balance', ['reseller-id' => $this->registrar->credential('auth_userid')]);
            $balance = $data['sellingcurrencybalance'] ?? $data['availablebalance'] ?? null;
            $currency = $data['sellingcurrencysymbol'] ?? '';

            return ['ok' => true, 'message' => 'Connected to Vebonix (LogicBoxes)'.($this->registrar->sandbox ? ' test API' : '').($balance !== null ? ". Balance {$currency} {$balance}." : '.')];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        throw new RegistrarException('Vebonix registrations are done by hand in the Vebonix control panel (they need a LogicBoxes customer and contacts). Then press "Mark active".');
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        throw new RegistrarException('Vebonix transfers are done by hand in the Vebonix control panel. Then press "Mark active".');
    }

    public function renew(Domain $domain, int $years): void
    {
        $details = $this->details($domain);
        $this->call('POST', 'domains/renew', [
            'order-id' => $details['orderid'] ?? $this->orderId($domain),
            'years' => $years,
            'exp-date' => $details['endtime'] ?? '',
            'invoice-option' => 'NoInvoice',
        ]);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $this->call('POST', 'domains/modify-ns', ['order-id' => $this->orderId($domain), 'ns' => array_values($nameservers)]);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $this->call('POST', 'domains/'.($locked ? 'enable' : 'disable').'-theft-protection', ['order-id' => $this->orderId($domain)]);
    }

    public function eppCode(Domain $domain): string
    {
        $code = $this->call('GET', 'domains/details', ['order-id' => $this->orderId($domain), 'options' => 'OrderDetails'])['domsecret'] ?? null;
        if (! is_string($code) || $code === '') {
            throw new RegistrarException('Vebonix did not return an EPP code.');
        }

        return $code;
    }

    public function info(Domain $domain): array
    {
        $d = $this->details($domain);
        $ns = [];
        for ($i = 1; $i <= 13; $i++) {
            if (! empty($d["ns{$i}"])) {
                $ns[] = strtolower((string) $d["ns{$i}"]);
            }
        }
        $status = array_map('strtolower', (array) ($d['orderstatus'] ?? []));

        return [
            'expires_at' => is_numeric($d['endtime'] ?? null) ? Carbon::createFromTimestamp((int) $d['endtime']) : null,
            'locked' => array_key_exists('orderstatus', $d) ? in_array('transferlock', $status, true) : null,
            'nameservers' => $ns ?: null,
        ];
    }

    /** LogicBoxes DNS (the domain must use the Vebonix / LogicBoxes DNS servers): delete the zone's records, then add ours. */
    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        $unsupported = $records->reject(fn (DnsRecord $r) => isset(self::TYPES[$r->type]))->pluck('type')->unique();
        if ($unsupported->isNotEmpty()) {
            throw new RegistrarException('Vebonix DNS cannot hold '.$unsupported->implode(', ').' records. Remove them or use a DNS provider (Cloudflare / PowerDNS).');
        }

        try {
            $this->call('POST', 'dns/activate', ['order-id' => $this->orderId($domain)]);
        } catch (RegistrarException) {
            // Already active: LogicBoxes answers an error, which is fine.
        }

        foreach (self::TYPES as $type => $segment) {
            $found = $this->call('GET', 'dns/manage/search-records', ['domain-name' => $domain->name, 'type' => $type, 'no-of-records' => 50, 'page-no' => 1]);
            foreach ($found as $key => $record) {
                if (! is_numeric($key) || ! is_array($record) || ! isset($record['value'])) {
                    continue;
                }
                $host = (string) ($record['host'] ?? '');
                $apex = $host === '' || $host === '@' || rtrim($host, '.') === $domain->name;
                if ($type === 'NS' && $apex) {
                    continue;   // the zone's own delegation
                }
                $params = ['domain-name' => $domain->name, 'value' => $record['value']];
                if (! $apex) {
                    $params['host'] = $host;
                }
                if ($type === 'SRV') {
                    $params += ['port' => $record['port'] ?? '', 'weight' => $record['weight'] ?? ''];
                }
                $this->call('POST', "dns/manage/delete-{$segment}-record", $params);
            }
        }

        foreach ($records->values() as $record) {
            $params = ['domain-name' => $domain->name, 'value' => (string) $record->content];
            if ($record->ttl > 1) {
                $params['ttl'] = max(300, (int) $record->ttl);
            }
            if ($record->name !== '@' && $record->name !== '') {
                $params['host'] = (string) $record->name;
            }
            if ($record->type === 'MX') {
                $params['priority'] = (int) ($record->priority ?? 10);
            }
            if ($record->type === 'SRV') {
                // DnsRecord SRV content is "weight port target"; LogicBoxes wants host = _service._proto.domain.
                [$weight, $port, $target] = array_pad(preg_split('/\s+/', trim((string) $record->content), 3), 3, '');
                $params = ['domain-name' => $domain->name, 'host' => $record->name.'.'.$domain->name, 'value' => rtrim($target, '.'),
                    'priority' => (int) ($record->priority ?? 10), 'weight' => (int) $weight, 'port' => (int) $port] + array_intersect_key($params, ['ttl' => 1]);
            }
            $this->call('POST', 'dns/manage/add-'.self::TYPES[$record->type].'-record', $params);
        }
    }

    private function orderId(Domain $domain): string
    {
        $id = $this->call('GET', 'domains/orderid', ['domain-name' => $domain->name], scalar: true);
        if (! is_numeric($id)) {
            throw new RegistrarException("Vebonix has no order for {$domain->name} in this reseller account.");
        }

        return (string) $id;
    }

    private function details(Domain $domain): array
    {
        return $this->call('GET', 'domains/details-by-name', ['domain-name' => $domain->name, 'options' => 'All']);
    }

    /** @return mixed array for JSON objects, the raw value when $scalar (orderid answers a bare number) */
    private function call(string $method, string $path, array $params = [], bool $scalar = false): mixed
    {
        $base = $this->registrar->sandbox ? 'https://test.httpapi.com/api/' : 'https://httpapi.com/api/';
        $query = $this->encode([
            'auth-userid' => (string) $this->registrar->credential('auth_userid'),
            'api-key' => (string) $this->registrar->credential('api_key'),
        ] + $params);
        try {
            $http = Http::acceptJson()->timeout(60)->connectTimeout(10);
            $response = $method === 'GET'
                ? $http->get($base.$path.'.json?'.$query)
                : $http->withBody($query, 'application/x-www-form-urlencoded')->post($base.$path.'.json');
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach the Vebonix (LogicBoxes) API: '.\App\Support\ErrorText::of($e));
        }

        $json = $response->json();
        $status = is_array($json) ? strtolower((string) ($json['status'] ?? '')) : '';
        if (! $response->successful() || $status === 'error') {
            $why = is_array($json) ? ($json['message'] ?? $json['error'] ?? null) : null;
            throw new RegistrarException("Vebonix {$path} failed: ".($why ?: "HTTP {$response->status()}"));
        }
        if ($scalar) {
            return is_scalar($json) ? $json : trim($response->body());
        }

        return is_array($json) ? $json : [];
    }

    /** Form/query encoding with repeated keys for lists (ns=a&ns=b), as LogicBoxes expects. */
    private function encode(array $params): string
    {
        $pairs = [];
        foreach ($params as $key => $value) {
            foreach (is_array($value) ? $value : [$value] as $v) {
                $pairs[] = rawurlencode((string) $key).'='.rawurlencode((string) $v);
            }
        }

        return implode('&', $pairs);
    }
}
