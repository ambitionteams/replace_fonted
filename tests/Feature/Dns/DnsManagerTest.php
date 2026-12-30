<?php

namespace Tests\Feature\Dns;

use App\Models\AuditLog;
use App\Models\DnsProvider;
use App\Models\Domain;
use App\Models\Registrar;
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
            if (str_contains($r->url(), 'namecheap.com')) {
                return null; // answered by the test itself
            }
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
        $this->nameserversAreOurs($domain);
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

        // Nameservers are live and a default provider exists: the first change creates the zone there.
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

    /** In-memory stand-in for SSH to the DNS VPS: remembers the zone files the driver writes. */
    private function fakeVps(): object
    {
        $shell = new class implements \App\Services\Dns\RemoteShell
        {
            public array $scripts = [];

            public array $files = [];

            public bool $bind = false;

            public function run(string $script, int $timeout = 60): array
            {
                $this->scripts[] = $script;
                if (str_contains($script, 'SETUP_OK')) {
                    $this->bind = true;

                    return [0, "SETUP_OK\n"];
                }
                if (str_contains($script, 'BIND_READY')) {
                    return [0, ($this->bind ? 'BIND_READY' : 'BIND_MISSING')."\ndns1\n"];
                }
                if (str_contains($script, 'NEEDS_SETUP') && ! $this->bind) {
                    return [4, "NEEDS_SETUP\n"];
                }
                if (preg_match("/base64 -d > \"\\\$Z\/\\.tmp-\"'([a-z0-9.-]+)'/", $script, $m) && preg_match("/printf '%s' '([A-Za-z0-9+\/=]+)'/", $script, $b)) {
                    if (! str_contains($script, 'if [ -f') || ! isset($this->files[$m[1]])) {
                        $this->files[$m[1]] = base64_decode($b[1]);
                    }
                }
                if (preg_match("/^cat \"\\\$Z\/\"'([a-z0-9.-]+)'\.db/m", $script, $m)) {
                    return isset($this->files[$m[1]]) ? [0, $this->files[$m[1]]] : [1, 'No such file'];
                }
                if (str_contains($script, 'rm -f "$Z/"') && preg_match("/rm -f \"\\\$Z\/\"'([a-z0-9.-]+)'/", $script, $m)) {
                    unset($this->files[$m[1]]);
                }

                return [0, "OK\n"];
            }
        };
        $this->app->instance(\App\Services\Dns\SshShellFactory::class, new class($shell) extends \App\Services\Dns\SshShellFactory
        {
            public function __construct(private readonly \App\Services\Dns\RemoteShell $shell) {}

            public function make(DnsProvider $provider): \App\Services\Dns\RemoteShell
            {
                return $this->shell;
            }
        });

        return $shell;
    }

    public function test_own_vps_with_root_login_installs_dns_and_writes_zone_files(): void
    {
        $shell = $this->fakeVps();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.dns.providers'))->assertOk()->assertSee('Add own VPS (root login)');
        $this->get(route('admin.dns.providers.create', ['driver' => 'vps_bind']))->assertOk()->assertSee('Server IP')->assertSee('Root password');

        $this->post(route('admin.dns.providers.store'), [
            'name' => 'DNS VPS', 'driver' => 'vps_bind', 'api_url' => 'https://not-an-ip/', 'account_id' => 'root',
            'credentials' => 'R00t-Secret!', 'nameservers' => 'ns1.ambitionhost.in, ns2.ambitionhost.in', 'is_active' => '1', 'is_default' => '1',
        ])->assertSessionHasErrors('api_url');
        $this->post(route('admin.dns.providers.store'), [
            'name' => 'DNS VPS', 'driver' => 'vps_bind', 'api_url' => '203.0.113.53', 'account_id' => 'root',
            'credentials' => 'R00t-Secret!', 'nameservers' => 'ns1.ambitionhost.in, ns2.ambitionhost.in', 'is_active' => '1', 'is_default' => '1',
        ])->assertRedirect(route('admin.dns.providers'));
        $provider = DnsProvider::where('driver', 'vps_bind')->sole();
        $this->assertSame('R00t-Secret!', $provider->credentials);
        $this->get(route('admin.dns.providers.edit', $provider))->assertOk()->assertDontSee('R00t-Secret!');
        $this->get(route('admin.dns.providers'))->assertSee('Set up server');

        // Before setup a zone cannot be written; Test says what to do.
        $this->post(route('admin.dns.providers.test', $provider))->assertSessionHas('status', fn ($m) => str_contains($m, 'press Set up server'));
        $domain = $this->domain();
        [$ok] = app(\App\Services\Dns\DnsManager::class)->enable($domain, $provider);
        $this->assertFalse($ok);
        $this->assertStringContainsString('Set up server', $domain->fresh()->dns_error);

        $this->post(route('admin.dns.providers.setup', $provider))->assertSessionHas('status');
        $this->assertTrue($shell->bind);
        $this->post(route('admin.dns.providers.test', $provider))->assertSessionHas('status', fn ($m) => str_contains($m, 'ready'));

        $domain->dnsRecords()->createMany([
            ['type' => 'A', 'name' => '@', 'content' => '203.0.113.10', 'ttl' => 3600],
            ['type' => 'MX', 'name' => '@', 'content' => 'mail.myshop.in', 'ttl' => 3600, 'priority' => 10],
            ['type' => 'TXT', 'name' => '@', 'content' => 'v=spf1 a mx "quoted" ~all', 'ttl' => 3600],
            ['type' => 'SRV', 'name' => '_sip._tcp', 'content' => '5 5060 sip.myshop.in', 'ttl' => 3600, 'priority' => 1],
        ]);
        [$ok, $message] = app(\App\Services\Dns\DnsManager::class)->enable($domain->fresh(), $provider);
        $this->assertTrue($ok, $message);
        $this->assertSame(['ns1.ambitionhost.in', 'ns2.ambitionhost.in'], $domain->fresh()->dns_nameservers);

        $zone = $shell->files['myshop.in'];
        $this->assertStringContainsString("@\t3600\tIN\tNS\tns1.ambitionhost.in.", $zone);
        $this->assertStringContainsString("@\t3600\tIN\tMX\t10 mail.myshop.in.", $zone);
        $this->assertStringContainsString('"v=spf1 a mx \"quoted\" ~all"', $zone);
        $this->assertStringContainsString("_sip._tcp\t3600\tIN\tSRV\t1 5 5060 sip.myshop.in.", $zone);
        $this->assertNotEmpty(collect($shell->scripts)->first(fn ($s) => str_contains($s, 'named-checkzone -q')), 'zone is checked before it goes live');

        // Reading back gives the same records (import keeps them).
        [$ok] = app(\App\Services\Dns\DnsManager::class)->import($domain->fresh());
        $this->assertTrue($ok);
        $this->assertSame('v=spf1 a mx "quoted" ~all', $domain->dnsRecords()->where('type', 'TXT')->value('content'));
        $this->assertSame('5 5060 sip.myshop.in', $domain->dnsRecords()->where('type', 'SRV')->value('content'));
        $this->assertSame(10, $domain->dnsRecords()->where('type', 'MX')->value('priority'));

        // A new IP or a re-entered password forgets the remembered SSH host key.
        $provider->forceFill(['host_key' => 'SHA256:old'])->save();
        $this->put(route('admin.dns.providers.update', $provider), [
            'name' => 'DNS VPS', 'driver' => 'vps_bind', 'api_url' => '203.0.113.54:2222', 'account_id' => 'root', 'credentials' => '',
            'nameservers' => 'ns1.ambitionhost.in, ns2.ambitionhost.in', 'is_active' => '1', 'is_default' => '1',
        ])->assertRedirect(route('admin.dns.providers'));
        $this->assertNull($provider->fresh()->host_key);
        $this->assertSame('R00t-Secret!', $provider->fresh()->credentials);
        $this->assertSame(['203.0.113.54', 2222], \App\Services\Dns\SshShell::hostAndPort('203.0.113.54:2222'));

        app(\App\Services\Dns\DnsManager::class)->disable($domain->fresh());
        $this->assertArrayNotHasKey('myshop.in', $shell->files);
        $this->assertFalse(AuditLog::where('meta', 'like', '%R00t-Secret%')->exists());
    }

    public function test_client_dns_opens_only_when_the_live_nameservers_are_ours_and_records_go_to_our_zone(): void
    {
        $shell = $this->fakeVps();
        $shell->bind = true;
        config(['billing.nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']]);
        DnsProvider::create(['name' => 'DNS VPS', 'driver' => 'vps_bind', 'api_url' => '203.0.113.53', 'account_id' => 'root', 'credentials' => 'x',
            'nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in'], 'is_default' => true, 'is_active' => true]);
        $domain = $this->domain();
        $domain->update(['nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']]);
        $add = ['type' => 'A', 'name' => 'www', 'content' => '203.0.113.10', 'ttl' => 3600];

        // Still on the old nameservers: no zone editor, a wait message, and saving is refused.
        app(NsLookup::class)->answer = ['dns1.oldhost.net', 'dns2.oldhost.net'];
        $this->actingAs($domain->user)->get(route('dashboard.domains.show', $domain))->assertOk()
            ->assertSee('Please wait: we are confirming your DNS')->assertSee('ns1.ambitionhost.in')->assertDontSee('Add record');
        $this->post(route('dashboard.domains.dns.store', $domain), $add)->assertSessionHas('error');
        $this->assertSame(0, $domain->dnsRecords()->count());

        // Lookup failed: still closed.
        app(NsLookup::class)->answer = [];
        $this->get(route('dashboard.domains.show', $domain))->assertSee('Please wait: we are confirming your DNS');

        // Live on our nameservers: the editor opens and the record is written to the zone on our DNS server.
        app(NsLookup::class)->answer = ['ns1.ambitionhost.in', 'ns2.ambitionhost.in'];
        $this->get(route('dashboard.domains.show', $domain))->assertDontSee('Please wait: we are confirming your DNS')->assertSee('Add record');
        $this->post(route('dashboard.domains.dns.store', $domain), $add)->assertSessionHas('status');
        $this->assertTrue($domain->fresh()->hasDnsZone());
        $this->assertStringContainsString("www\t3600\tIN\tA\t203.0.113.10", $shell->files['myshop.in']);
        $record = $domain->dnsRecords()->sole();
        $this->put(route('dashboard.domains.dns.update', [$domain, $record]), ['content' => '203.0.113.20'] + $add)->assertSessionHas('status');
        $this->assertStringContainsString("www\t3600\tIN\tA\t203.0.113.20", $shell->files['myshop.in']);
        $this->delete(route('dashboard.domains.dns.destroy', [$domain, $record]))->assertSessionHas('status');
        $this->assertStringNotContainsString('203.0.113.20', $shell->files['myshop.in']);
    }

    /** QA 2026-12-30: "Nameservers set" only when a registrar really took the change. */
    public function test_point_says_what_really_happened_at_the_registrar(): void
    {
        $domain = $this->domain();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('admin.dns.point', $domain))->assertSessionHas('warning', fn ($m) => str_contains($m, 'no active registrar account'))->assertSessionMissing('status');
        $this->assertFalse(AuditLog::where('action', 'dns.nameservers_pointed')->sole()->meta['at_registrar']);

        $domain->update(['registrar_id' => Registrar::create(['module' => 'bigrock', 'name' => 'BigRock', 'credentials' => [], 'is_active' => true])->id]);
        $this->flushSession();
        $this->post(route('admin.dns.point', $domain->fresh()))->assertSessionHas('warning', fn ($m) => str_contains($m, 'done by hand'))->assertSessionMissing('status');
        $this->assertStringContainsString('Set nameservers to', $domain->fresh()->manual_task);

        $api = Registrar::create(['module' => 'namecheap', 'name' => 'NC', 'credentials' => ['api_user' => 'u', 'api_key' => 'k', 'username' => 'u', 'client_ip' => '203.0.113.5'], 'is_active' => true]);
        $domain->fresh()->update(['registrar_id' => $api->id]);
        Http::fakeSequence()->push('<?xml version="1.0"?><ApiResponse Status="OK"><Errors/><CommandResponse><DomainDNSSetCustomResult Domain="myshop.in" Updated="true"/></CommandResponse></ApiResponse>')->push('down', 500);
        $this->flushSession();
        $this->post(route('admin.dns.point', $domain->fresh()))->assertSessionHas('status', fn ($m) => str_contains($m, 'Nameservers set to'));
        $this->flushSession();
        $this->post(route('admin.dns.point', $domain->fresh()))->assertSessionHas('error')->assertSessionMissing('status');
    }

    public function test_importing_an_empty_zone_keeps_our_records(): void
    {
        $domain = $this->domain();
        $domain->update(['dns_provider_id' => $this->cloudflare()->id, 'dns_zone_id' => 'zone-1']);
        $domain->dnsRecords()->create(['type' => 'A', 'name' => 'www', 'content' => '192.0.2.1', 'ttl' => 3600]);
        Http::fake(['*' => Http::response(['success' => true, 'result' => [], 'result_info' => ['total_pages' => 1]])]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.dns.import', $domain))->assertSessionHas('error');
        $this->assertSame('192.0.2.1', $domain->dnsRecords()->sole()->content);
    }

    /** The same truth on the other pages: the staff domain page, "create the zone" and the client's own page. */
    public function test_no_page_says_the_nameservers_changed_without_a_registrar_api(): void
    {
        $this->fakeCloudflare();
        $this->cloudflare();
        $admin = User::factory()->create(['role' => 'admin']);
        $domain = $this->domain();
        $staff = ['action' => 'nameservers', 'ns' => 'ns1.one.example, ns2.one.example'];
        $this->actingAs($admin)->post(route('admin.domains.action', $domain), $staff)
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'Not changed at the registrar yet'))->assertSessionMissing('status');
        $this->assertStringContainsString('set nameservers to ns1.one.example, ns2.one.example', $domain->fresh()->manual_task); // staff really have a task

        $this->post(route('admin.dns.enable', $domain), ['provider' => DnsProvider::sole()->id])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'DNS zone created') && str_contains($m, 'Not changed at the registrar yet') && ! str_contains($m, 'Nameservers set to'));

        $mine = $this->domain();
        $mine->update(['name' => 'second-shop.in']);
        $this->actingAs($mine->user)->post(route('dashboard.domains.dns.enable', $mine))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'They reach the registry within a few hours') && ! str_contains($m, 'registrar'));
        $this->assertStringContainsString('set nameservers to ada.ns.cloudflare.com', $mine->fresh()->manual_task);
    }

    public function test_the_staff_page_and_a_new_zone_name_the_result_of_the_registrar_api(): void
    {
        $domain = $this->domain();
        $api = Registrar::create(['module' => 'namecheap', 'name' => 'NC', 'credentials' => ['api_user' => 'u', 'api_key' => 'k', 'username' => 'u', 'client_ip' => '203.0.113.5'], 'is_active' => true]);
        $domain->update(['registrar_id' => $api->id]);
        $up = true;
        Http::fake(['*namecheap.com*' => function () use (&$up) {
            return $up ? Http::response('<?xml version="1.0"?><ApiResponse Status="OK"><Errors/><CommandResponse><DomainDNSSetCustomResult Domain="myshop.in" Updated="true"/></CommandResponse></ApiResponse>') : Http::response('down', 500);
        }]);
        $this->fakeCloudflare();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.domains.action', $domain), ['action' => 'nameservers', 'ns' => 'ns1.one.example, ns2.one.example'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Nameservers set to ns1.one.example'))->assertSessionMissing('warning');
        $this->assertNull($domain->fresh()->manual_task);

        // The zone is made but the registrar refuses: the message says so instead of keeping quiet.
        $up = false;
        $this->flushSession();
        $this->post(route('admin.dns.enable', $domain), ['provider' => $this->cloudflare()->id])->assertSessionHas('status', fn ($m) => str_contains($m, 'did not accept the change'));
        $this->assertSame(['ns1.one.example', 'ns2.one.example'], $domain->fresh()->nameservers);
    }
}
