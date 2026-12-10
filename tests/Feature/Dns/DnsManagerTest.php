<?php

namespace Tests\Feature\Dns;

use App\Models\AuditLog;
use App\Models\DnsProvider;
use App\Models\Domain;
use App\Models\User;
use App\Services\Dns\NsLookup;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

/** DNS hosting: providers, zones at Cloudflare / PowerDNS, the zone editor (admin + client), nameserver status. */
class DnsManagerTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    private function domain(?User $user = null): Domain
    {
        return Domain::create([
            'user_id' => ($user ?? User::factory()->billedIn()->create())->id, 'name' => 'myshop.in', 'tld' => 'in', 'status' => 'active',
            'currency' => 'INR', 'recurring_amount' => 699, 'expires_at' => now()->addYear(),
        ]);
    }

    private function cloudflare(): DnsProvider
    {
        return DnsProvider::create(['name' => 'Cloudflare', 'driver' => 'cloudflare', 'account_id' => 'acc123', 'credentials' => 'cf-secret-token', 'is_default' => true, 'is_active' => true]);
    }

    /** Stateful fake of the Cloudflare API: records created, updated and deleted are remembered. */
    private function fakeCloudflare(): void
    {
        $records = [];
        $id = 0;
        Http::fake(function (HttpRequest $r) use (&$records, &$id) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            $ok = fn ($result, array $extra = []) => Http::response(['success' => true, 'result' => $result] + $extra);

            return match (true) {
                str_ends_with($path, '/user/tokens/verify') => $ok(['status' => 'active']),
                str_ends_with($path, '/zones') && $r->method() === 'GET' => $ok([]),
                str_ends_with($path, '/zones') => $ok(['id' => 'zone-1', 'name_servers' => ['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com']]),
                str_ends_with($path, '/dns_records') && $r->method() === 'GET' => $ok(array_values($records), ['result_info' => ['total_pages' => 1]]),
                str_ends_with($path, '/dns_records') => (function () use (&$records, &$id, $r, $ok) {
                    $rec = ['id' => 'rec-'.(++$id)] + $r->data();
                    $records[$rec['id']] = $rec;

                    return $ok($rec);
                })(),
                $r->method() === 'DELETE' => (function () use (&$records, $path, $ok) {
                    unset($records[basename($path)]);

                    return $ok(['id' => basename($path)]);
                })(),
                default => (function () use (&$records, $path, $r, $ok) {
                    $records[basename($path)] = ['id' => basename($path)] + $r->data();

                    return $ok($records[basename($path)]);
                })(),
            };
        });
    }
    public function test_admin_adds_a_cloudflare_provider_with_a_write_only_token_and_tests_it(): void
    {
        $this->fakeCloudflare();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.dns.providers.store'), [
            'name' => 'Cloudflare main', 'driver' => 'cloudflare', 'account_id' => 'acc123', 'credentials' => 'cf-secret-token', 'is_active' => 1, 'is_default' => 1,
        ])->assertRedirect(route('admin.dns.providers'));
        $provider = DnsProvider::firstOrFail();
        $this->assertSame('cf-secret-token', $provider->credentials);
        $this->assertStringNotContainsString('cf-secret-token', (string) \DB::table('dns_providers')->value('credentials'));
        $this->get(route('admin.dns.providers.edit', $provider))->assertOk()->assertDontSee('cf-secret-token');

        $this->post(route('admin.dns.providers.test', $provider))->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'tokens/verify') && $r->hasHeader('Authorization', 'Bearer cf-secret-token'));

        $support = User::factory()->create(['role' => 'support']);
        $this->actingAs($support)->get(route('admin.dns.providers'))->assertForbidden();
        $this->get(route('admin.dns'))->assertOk();
        $client = User::factory()->create();
        $this->actingAs($client)->get(route('admin.dns'))->assertNotFound();
    }

    public function test_enabling_a_cloudflare_zone_seeds_records_and_publishes_them(): void
    {
        $this->fakeCloudflare();
        $this->cloudflare();
        $domain = $this->domain();
        config(['dns.default_ip' => '203.0.113.10']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.dns.enable', $domain), ['provider' => DnsProvider::first()->id])->assertSessionHas('status');
        $domain->refresh();
        $this->assertSame('zone-1', $domain->dns_zone_id);
        $this->assertSame(['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com'], $domain->dns_nameservers);
        $this->assertSame(['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com'], $domain->expectedNameservers());
        $this->assertSame(5, $domain->dnsRecords()->count());
        $this->assertSame(0, $domain->dnsRecords()->whereNull('remote_id')->count());
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/zones') && $r['name'] === 'myshop.in' && $r['account']['id'] === 'acc123');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/dns_records') && $r['type'] === 'MX' && $r['priority'] === 10 && $r['name'] === 'myshop.in');
        $this->assertTrue(AuditLog::where('action', 'dns.zone_created')->exists());

        // Zone editor: add a proxied A record, edit it, delete it, each published to Cloudflare.
        $this->get(route('admin.dns.show', $domain))->assertOk()->assertSee('ada.ns.cloudflare.com')->assertSee('Zone records');
        $this->post(route('admin.dns.records.store', $domain), ['type' => 'A', 'name' => 'shop.myshop.in.', 'content' => '198.51.100.7', 'ttl' => 3600, 'proxied' => 1])->assertSessionHas('status');
        $record = $domain->dnsRecords()->where('name', 'shop')->firstOrFail();
        $this->assertTrue($record->proxied);
        $this->assertSame(1, $record->ttl);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && ($r['name'] ?? null) === 'shop.myshop.in' && $r['proxied'] === true);

        $this->put(route('admin.dns.records.update', [$domain, $record]), ['type' => 'A', 'name' => 'shop', 'content' => '198.51.100.8', 'ttl' => 600])->assertSessionHas('status');
        $this->assertSame('198.51.100.8', $record->fresh()->content);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_contains($r->url(), '/dns_records/'.$record->remote_id) && $r['content'] === '198.51.100.8');

        $this->delete(route('admin.dns.records.destroy', [$domain, $record]))->assertSessionHas('status');
        $this->assertNull($record->fresh());

        $export = $this->get(route('admin.dns.export', $domain))->assertOk();
        $this->assertStringContainsString("@\t3600\tIN\tMX\t10 mail.myshop.in.", $export->getContent());
        $this->assertStringContainsString("NS\tada.ns.cloudflare.com.", $export->getContent());
    }

    public function test_record_rules_catch_bad_records(): void
    {
        $domain = $this->domain();
        $domain->dnsRecords()->create(['type' => 'A', 'name' => 'www', 'content' => '203.0.113.10', 'ttl' => 3600]);
        $this->actingAs($domain->user);
        $url = route('dashboard.domains.dns.store', $domain);

        $this->post($url, ['type' => 'CNAME', 'name' => 'www', 'content' => 'example.com', 'ttl' => 3600])->assertSessionHasErrors('name', null, 'dns');
        $this->post($url, ['type' => 'SRV', 'name' => 'sip', 'content' => '5 5060 sip.example.com', 'ttl' => 3600, 'priority' => 10])->assertSessionHasErrors('name', null, 'dns');
        $this->post($url, ['type' => 'CAA', 'name' => '@', 'content' => 'issue letsencrypt', 'ttl' => 3600])->assertSessionHasErrors('content', null, 'dns');
        $this->post($url, ['type' => 'MX', 'name' => '@', 'content' => 'mail.myshop.in', 'ttl' => 3600])->assertSessionHasErrors('priority', null, 'dns');
        $this->post($url, ['type' => 'NS', 'name' => '@', 'content' => 'ns1.other.com', 'ttl' => 3600])->assertSessionHasErrors('name', null, 'dns');
        $this->post($url, ['type' => 'SRV', 'name' => '_sip._tcp', 'content' => '5 5060 sip.example.com', 'ttl' => 3600, 'priority' => 10])->assertSessionHas('status');
        $this->post($url, ['type' => 'CAA', 'name' => '@', 'content' => '0 issue "letsencrypt.org"', 'ttl' => 3600])->assertSessionHas('status');
        $this->assertSame(3, $domain->dnsRecords()->count());
    }

    public function test_powerdns_zone_uses_our_nameservers_and_replaces_rrsets(): void
    {
        $provider = DnsProvider::create(['name' => 'DNS cluster', 'driver' => 'powerdns', 'api_url' => 'https://dns1.example.net:8081', 'account_id' => 'localhost',
            'credentials' => 'pdns-key', 'nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in'], 'is_active' => true]);
        Http::fake([
            'dns1.example.net:8081/api/v1/servers/localhost/zones?zone=*' => Http::response([]),
            'dns1.example.net:8081/api/v1/servers/localhost/zones' => Http::response(['id' => 'myshop.in.'], 201),
            'dns1.example.net:8081/api/v1/servers/localhost/zones/*' => Http::response(['rrsets' => [
                ['name' => 'myshop.in.', 'type' => 'SOA', 'ttl' => 3600, 'records' => [['content' => 'ns1 hostmaster 1 2 3 4 5']]],
                ['name' => 'old.myshop.in.', 'type' => 'A', 'ttl' => 3600, 'records' => [['content' => '192.0.2.1']]],
            ]]),
        ]);
        $domain = $this->domain();
        $domain->dnsRecords()->create(['type' => 'MX', 'name' => '@', 'content' => 'mail.myshop.in', 'ttl' => 3600, 'priority' => 10]);
        $domain->dnsRecords()->create(['type' => 'TXT', 'name' => '@', 'content' => 'v=spf1 a mx ~all', 'ttl' => 3600]);

        [$ok] = app(\App\Services\Dns\DnsManager::class)->enable($domain, $provider);
        $this->assertTrue($ok);
        $this->assertSame(['ns1.ambitionhost.in', 'ns2.ambitionhost.in'], $domain->refresh()->dns_nameservers);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r['name'] === 'myshop.in.' && $r['nameservers'] === ['ns1.ambitionhost.in.', 'ns2.ambitionhost.in.'] && $r->hasHeader('X-API-Key', 'pdns-key'));
        Http::assertSent(function (HttpRequest $r) {
            if ($r->method() !== 'PATCH') {
                return false;
            }
            $sets = collect($r['rrsets'])->keyBy(fn ($s) => $s['name'].'|'.$s['type']);

            return $sets['old.myshop.in.|A']['changetype'] === 'DELETE'
                && $sets['myshop.in.|MX']['records'][0]['content'] === '10 mail.myshop.in.'
                && $sets['myshop.in.|TXT']['records'][0]['content'] === '"v=spf1 a mx ~all"'
                && ! $sets->has('myshop.in.|SOA');
        });
    }

    public function test_client_edits_own_records_sees_nameserver_status_and_exports(): void
    {
        $domain = $this->domain();
        $record = $domain->dnsRecords()->create(['type' => 'A', 'name' => '@', 'content' => '203.0.113.10', 'ttl' => 3600]);
        app(NsLookup::class)->answer = ['ns1.ambitionhost.in', 'ns2.ambitionhost.in'];
        config(['billing.nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']]);
        $this->cloudflare();
        $this->fakeCloudflare();

        $this->actingAs($domain->user)->get(route('dashboard.domains.show', $domain))->assertOk()
            ->assertSee('DNS zone editor')->assertSee('Use our DNS hosting')->assertSee('203.0.113.10');
        $this->put(route('dashboard.domains.dns.update', [$domain, $record]), ['type' => 'A', 'name' => '@', 'content' => '203.0.113.20', 'ttl' => 300])->assertSessionHas('status');
        $this->assertSame('203.0.113.20', $record->fresh()->content);
        $this->assertStringContainsString("@\t300\tIN\tA\t203.0.113.20", $this->get(route('dashboard.domains.dns.export', $domain))->getContent());

        $this->post(route('dashboard.domains.dns.enable', $domain))->assertSessionHas('status');
        $this->assertSame('zone-1', $domain->fresh()->dns_zone_id);
        $this->get(route('dashboard.domains.show', $domain))->assertSee('Not pointing here yet')->assertSee('ada.ns.cloudflare.com');

        $other = User::factory()->create();
        $this->actingAs($other)->put(route('dashboard.domains.dns.update', [$domain, $record]), ['type' => 'A', 'name' => '@', 'content' => '203.0.113.30', 'ttl' => 300])->assertNotFound();
        $this->get(route('dashboard.domains.dns.export', $domain))->assertNotFound();
    }

    public function test_admin_sets_default_nameservers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->put(route('admin.dns.providers.nameservers'), ['ns' => ['NS1.Example.net', 'ns2.example.net', '', '']])->assertSessionHas('status');
        $this->assertSame(['ns1.example.net', 'ns2.example.net'], config('billing.nameservers'));
        $this->put(route('admin.dns.providers.nameservers'), ['ns' => ['ns1.example.net', '', '', '']])->assertSessionHasErrors('ns');
    }

    public function test_whm_dns_provider_creates_zone_only_syncs_default_nameservers_and_reconciles_records(): void
    {
        config(['dns.default_ip' => '203.0.113.10']);
        $zoneExists = false;
        $zoneRecords = [
            ['Line' => 1, 'type' => 'SOA', 'name' => 'myshop.in.', 'ttl' => 86400],
            ['Line' => 2, 'type' => 'NS', 'name' => 'myshop.in.', 'ttl' => 86400, 'nsdname' => 'ns1.ambitionhost.in.'],
            ['Line' => 3, 'type' => 'A', 'name' => 'old.myshop.in.', 'ttl' => 3600, 'address' => '192.0.2.1'],
        ];

        Http::fake(function (HttpRequest $r) use (&$zoneExists, &$zoneRecords) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            $fn = basename((string) $path);
            $ok = fn (array $data = []) => Http::response(['metadata' => ['result' => 1], 'data' => $data]);

            return match ($fn) {
                'version' => $ok(['version' => '11.120.0.10']),
                'dumpzone' => $zoneExists
                    ? $ok(['zone' => [['record' => $zoneRecords]]])
                    : Http::response(['metadata' => ['result' => 0, 'reason' => 'Zone does not exist']]),
                'adddns' => (function () use (&$zoneExists, $ok) {
                    $zoneExists = true;

                    return $ok();
                })(),
                'removezonerecord' => (function () use (&$zoneRecords, $r, $ok) {
                    $line = (int) $r['line'];
                    $zoneRecords = array_values(array_filter($zoneRecords, fn ($rec) => (int) ($rec['Line'] ?? 0) !== $line));

                    return $ok();
                })(),
                'addzonerecord' => (function () use (&$zoneRecords, $r, $ok) {
                    $zoneRecords[] = ['Line' => count($zoneRecords) + 10] + $r->data();

                    return $ok();
                })(),
                'killdns' => $ok(),
                default => Http::response(['metadata' => ['result' => 0, 'reason' => "Unexpected WHM call {$fn}"]], 500),
            };
        });

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.dns.providers.store'), [
            'name' => 'WHM Zone-Only DNS',
            'driver' => 'whm_dns',
            'api_url' => 'https://whm.ambitionhost.in:2087',
            'account_id' => 'root',
            'credentials' => 'WHM-TOKEN-SECRET',
            'nameservers' => 'ns1.ambitionhost.in, ns2.ambitionhost.in',
            'is_active' => '1',
            'is_default' => '1',
        ])->assertRedirect(route('admin.dns.providers'));

        $provider = DnsProvider::where('driver', 'whm_dns')->sole();
        $this->assertSame('WHM-TOKEN-SECRET', $provider->credentials);
        $this->assertSame(['ns1.ambitionhost.in', 'ns2.ambitionhost.in'], config('billing.nameservers'));
        $this->get(route('admin.dns.providers.edit', $provider))->assertOk()->assertDontSee('WHM-TOKEN-SECRET');

        $this->post(route('admin.dns.providers.test', $provider))->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/json-api/version') && $r->hasHeader('Authorization', 'whm root:WHM-TOKEN-SECRET'));

        $domain = $this->domain();
        [$ok, $message] = app(\App\Services\Dns\DnsManager::class)->enable($domain, $provider);
        $this->assertTrue($ok, $message);
        $this->assertSame('myshop.in', $domain->refresh()->dns_zone_id);
        $this->assertSame(['ns1.ambitionhost.in', 'ns2.ambitionhost.in'], $domain->dns_nameservers);

        // Must add standalone DNS zone only — never createacct or addaddondomain.
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/json-api/adddns') && $r['domain'] === 'myshop.in');
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'createacct') || str_contains($r->url(), 'addaddondomain'));
        // Old A record (line 3) removed; SOA (line 1) & apex NS (line 2) untouched.
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/json-api/removezonerecord') && (int) $r['line'] === 3);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/json-api/removezonerecord') && in_array((int) $r['line'], [1, 2], true));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/json-api/addzonerecord') && $r['type'] === 'MX' && (int) $r['preference'] === 10);

        app(\App\Services\Dns\DnsManager::class)->driver($provider)->deleteZone('myshop.in', 'myshop.in');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/json-api/killdns') && $r['domain'] === 'myshop.in');
    }
}
