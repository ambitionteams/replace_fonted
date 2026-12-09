<?php

namespace Tests\Feature\Automation;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Registrar;
use App\Services\Registrars\DomainOperations;
use App\Services\Registrars\Drivers\CloudflareRegistrarDriver;
use App\Services\Registrars\Drivers\GoDaddyDriver;
use App\Services\Registrars\Drivers\NameComDriver;
use App\Services\Registrars\Drivers\SpaceshipDriver;
use App\Services\Registrars\Drivers\WixDriver;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spaceship, name.com, GoDaddy, Cloudflare Registrar and Wix drivers: URLs, auth and body shapes (no real HTTP). */
class RegistrarDriversBatchATest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function registrar(string $module, array $credentials, bool $sandbox = false): Registrar
    {
        return new Registrar(['module' => $module, 'name' => $module, 'credentials' => $credentials, 'sandbox' => $sandbox, 'is_active' => true]);
    }

    private function domain(): Domain
    {
        return new Domain(['name' => 'myshop.in', 'tld' => 'in']);
    }

    private function records(): Collection
    {
        return collect([
            new DnsRecord(['type' => 'A', 'name' => '@', 'content' => '203.0.113.10', 'ttl' => 3600]),
            new DnsRecord(['type' => 'CNAME', 'name' => 'www', 'content' => 'myshop.in.', 'ttl' => 1]),
            new DnsRecord(['type' => 'MX', 'name' => '@', 'content' => 'mail.myshop.in', 'ttl' => 3600, 'priority' => 10]),
            new DnsRecord(['type' => 'TXT', 'name' => '@', 'content' => 'v=spf1 mx -all', 'ttl' => 3600]),
            new DnsRecord(['type' => 'SRV', 'name' => '_sip._tcp', 'content' => '5 5060 sip.myshop.in', 'ttl' => 3600, 'priority' => 1]),
        ]);
    }

    public function test_every_module_is_registered_and_resolves_to_its_driver(): void
    {
        $expected = [
            'spaceship' => SpaceshipDriver::class, 'namecom' => NameComDriver::class, 'godaddy' => GoDaddyDriver::class,
            'cloudflare' => CloudflareRegistrarDriver::class, 'wix' => WixDriver::class,
        ];
        foreach ($expected as $module => $class) {
            $config = Registrar::modules()[$module];
            $this->assertSame($class, $config['class']);
            $this->assertNotEmpty($config['fields']);
            $this->assertStringStartsWith('https://', $config['docs']);
            $this->assertInstanceOf(RegistrarDriver::class, app(DomainOperations::class)->driver($this->registrar($module, [])));
        }
        $this->assertTrue(Registrar::modules()['wix']['experimental']);
    }

    // Spaceship ------------------------------------------------------------------------------------------------------

    private function spaceship(): SpaceshipDriver
    {
        return new SpaceshipDriver($this->registrar('spaceship', ['api_key' => 'SSKEY', 'api_secret' => 'SSSECRET']));
    }

    public function test_spaceship_connection_nameservers_lock_epp_and_info(): void
    {
        Http::fake([
            'spaceship.dev/api/v1/domains?*' => Http::response(['items' => [], 'total' => 0]),
            'spaceship.dev/api/v1/domains/myshop.in/transfer/auth-code' => Http::response(['authCode' => 'Ab#123', 'expires' => '2027-01-01T00:00:00Z']),
            'spaceship.dev/api/v1/domains/myshop.in/*' => Http::response(null, 204),
            'spaceship.dev/api/v1/domains/myshop.in' => Http::response([
                'name' => 'myshop.in', 'expirationDate' => '2027-05-01T10:00:00.000Z', 'eppStatuses' => ['clientTransferProhibited'],
                'nameservers' => ['provider' => 'custom', 'hosts' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']],
            ]),
        ]);
        $driver = $this->spaceship();

        $this->assertTrue($driver->testConnection()['ok']);
        $driver->setNameservers($this->domain(), ['NS1.ambitionhost.in.', 'ns2.ambitionhost.in']);
        $driver->setLock($this->domain(), false);
        $this->assertSame('Ab#123', $driver->eppCode($this->domain()));
        $info = $driver->info($this->domain());

        $this->assertSame('2027-05-01', $info['expires_at']->toDateString());
        $this->assertTrue($info['locked']);
        $this->assertSame(['ns1.ambitionhost.in', 'ns2.ambitionhost.in'], $info['nameservers']);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://spaceship.dev/api/v1/domains?take=1&skip=0'
            && $r->header('X-Api-Key') === ['SSKEY'] && $r->header('X-Api-Secret') === ['SSSECRET']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && $r->url() === 'https://spaceship.dev/api/v1/domains/myshop.in/nameservers'
            && $r->data() === ['provider' => 'custom', 'hosts' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/domains/myshop.in/transfer/lock') && $r->data() === ['isLocked' => false]);
    }

    public function test_spaceship_dns_deletes_stale_custom_records_then_saves_the_set(): void
    {
        Http::fake([
            'spaceship.dev/api/v1/dns/records/myshop.in?*' => Http::response(['items' => [
                ['type' => 'A', 'name' => '@', 'address' => '198.51.100.1', 'ttl' => 600, 'group' => ['type' => 'custom']],
                ['type' => 'CNAME', 'name' => 'mail', 'cname' => 'x.example', 'ttl' => 600, 'group' => ['type' => 'product']],
            ], 'total' => 2]),
            'spaceship.dev/api/v1/dns/records/myshop.in' => Http::response(null, 204),
        ]);

        $this->spaceship()->setDnsRecords($this->domain(), $this->records());

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r->data() === [['type' => 'A', 'name' => '@', 'address' => '198.51.100.1']]);
        Http::assertSent(function (HttpRequest $r) {
            if ($r->method() !== 'PUT') {
                return false;
            }
            $items = $r['items'];

            return $r['force'] === true && count($items) === 5
                && $items[0] === ['type' => 'A', 'name' => '@', 'ttl' => 3600, 'address' => '203.0.113.10']
                && $items[1] === ['type' => 'CNAME', 'name' => 'www', 'ttl' => 3600, 'cname' => 'myshop.in']
                && $items[2]['exchange'] === 'mail.myshop.in' && $items[2]['preference'] === 10
                && $items[3]['value'] === 'v=spf1 mx -all'
                && $items[4] === ['type' => 'SRV', 'name' => '@', 'ttl' => 3600, 'service' => '_sip', 'protocol' => '_tcp', 'priority' => 1, 'weight' => 5, 'port' => 5060, 'target' => 'sip.myshop.in'];
        });
    }

    public function test_spaceship_error_becomes_registrar_exception_without_secrets(): void
    {
        Http::fake(['*' => Http::response(['detail' => 'Domain not found'], 404)]);

        try {
            $this->spaceship()->info($this->domain());
            $this->fail('Expected a RegistrarException.');
        } catch (RegistrarException $e) {
            $this->assertStringContainsString('Domain not found', $e->getMessage());
            $this->assertStringNotContainsString('SSSECRET', $e->getMessage());
        }
        $this->assertFalse($this->spaceship()->testConnection()['ok']);
    }

    // name.com -------------------------------------------------------------------------------------------------------

    private function namecom(bool $sandbox = true): NameComDriver
    {
        return new NameComDriver($this->registrar('namecom', ['username' => 'ambition', 'api_token' => 'NCTOKEN'], $sandbox));
    }

    public function test_namecom_uses_basic_auth_and_core_v1_endpoints(): void
    {
        Http::fake([
            'api.dev.name.com/core/v1/hello' => Http::response(['motd' => 'hi', 'serverName' => 'x', 'serverTime' => 'now', 'username' => 'ambition-test']),
            'api.dev.name.com/core/v1/domains/myshop.in:getAuthCode' => Http::response(['authCode' => 'NC-EPP']),
            'api.dev.name.com/core/v1/domains/myshop.in:*' => Http::response(['domainName' => 'myshop.in']),
            'api.dev.name.com/core/v1/domains/myshop.in' => Http::response([
                'domainName' => 'myshop.in', 'expireDate' => '2027-03-04T00:00:00Z', 'locked' => false, 'nameservers' => ['ns1.name.com', 'ns2.name.com'],
            ]),
        ]);
        $driver = $this->namecom();

        $this->assertTrue($driver->testConnection()['ok']);
        $driver->setNameservers($this->domain(), ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']);
        $driver->setLock($this->domain(), true);
        $driver->setLock($this->domain(), false);
        $this->assertSame('NC-EPP', $driver->eppCode($this->domain()));
        $info = $driver->info($this->domain());

        $this->assertSame('2027-03-04', $info['expires_at']->toDateString());
        $this->assertFalse($info['locked']);
        $this->assertSame(['ns1.name.com', 'ns2.name.com'], $info['nameservers']);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.dev.name.com/core/v1/hello'
            && $r->header('Authorization') === ['Basic '.base64_encode('ambition-test:NCTOKEN')]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r->url() === 'https://api.dev.name.com/core/v1/domains/myshop.in:setNameservers'
            && $r['nameservers'] === ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), 'myshop.in:lock') && $r->body() === '{}');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), 'myshop.in:unlock'));
    }

    public function test_namecom_dns_replaces_records_one_by_one_on_production(): void
    {
        Http::fake([
            'api.name.com/core/v1/domains/myshop.in/records?*' => Http::response(['records' => [['id' => 11, 'type' => 'A', 'host' => '', 'answer' => '1.1.1.1', 'ttl' => 300]], 'from' => 1, 'to' => 1, 'totalCount' => 1]),
            'api.name.com/core/v1/domains/myshop.in/records/11' => Http::response([]),
            'api.name.com/core/v1/domains/myshop.in/records' => Http::response(['id' => 99]),
        ]);

        $this->namecom(sandbox: false)->setDnsRecords($this->domain(), $this->records());

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r->url() === 'https://api.name.com/core/v1/domains/myshop.in/records/11'
            && $r->header('Authorization') === ['Basic '.base64_encode('ambition:NCTOKEN')]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r->data() === ['host' => '', 'type' => 'A', 'ttl' => 3600, 'answer' => '203.0.113.10']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r->data() === ['host' => 'www', 'type' => 'CNAME', 'ttl' => 3600, 'answer' => 'myshop.in']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r->data() === ['host' => '', 'type' => 'MX', 'ttl' => 3600, 'answer' => 'mail.myshop.in', 'priority' => 10]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r->data() === ['host' => '_sip._tcp', 'type' => 'SRV', 'ttl' => 3600, 'answer' => '5 5060 sip.myshop.in', 'priority' => 1]);
        Http::assertSentCount(1 + 1 + 5);
    }

    public function test_namecom_error_becomes_registrar_exception(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Permission Denied', 'details' => 'Authentication Error'], 401)]);

        $this->expectException(RegistrarException::class);
        $this->expectExceptionMessage('Permission Denied (Authentication Error)');
        $this->namecom()->eppCode($this->domain());
    }

    // GoDaddy --------------------------------------------------------------------------------------------------------

    private function godaddy(array $credentials = ['api_key' => 'GDKEY', 'api_secret' => 'GDSECRET'], bool $sandbox = false): GoDaddyDriver
    {
        return new GoDaddyDriver($this->registrar('godaddy', $credentials, $sandbox));
    }

    public function test_godaddy_sso_key_patch_and_info(): void
    {
        Http::fake([
            'api.ote-godaddy.com/v1/domains?*' => Http::response([]),
            'api.ote-godaddy.com/v1/domains/myshop.in' => Http::sequence()
                ->push(null, 204)->push(null, 204)
                ->push(['domain' => 'myshop.in', 'authCode' => 'GD-EPP', 'expires' => '2027-08-09T00:00:00Z', 'locked' => true, 'nameServers' => ['ns01.domaincontrol.com']])
                ->push(['domain' => 'myshop.in', 'authCode' => 'GD-EPP', 'expires' => '2027-08-09T00:00:00Z', 'locked' => true, 'nameServers' => ['ns01.domaincontrol.com']]),
        ]);
        $driver = $this->godaddy(sandbox: true);

        $this->assertTrue($driver->testConnection()['ok']);
        $driver->setNameservers($this->domain(), ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']);
        $driver->setLock($this->domain(), true);
        $this->assertSame('GD-EPP', $driver->eppCode($this->domain()));
        $info = $driver->info($this->domain());

        $this->assertSame('2027-08-09', $info['expires_at']->toDateString());
        $this->assertTrue($info['locked']);
        $this->assertSame(['ns01.domaincontrol.com'], $info['nameservers']);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.ote-godaddy.com/v1/domains?limit=1' && $r->header('Authorization') === ['sso-key GDKEY:GDSECRET']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && $r->data() === ['nameServers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && $r->data() === ['locked' => true]);
    }

    public function test_godaddy_dns_put_replaces_all_and_keeps_apex_ns(): void
    {
        Http::fake([
            'api.godaddy.com/v1/domains/myshop.in/records?*' => Http::response([['type' => 'NS', 'name' => '@', 'data' => 'ns01.domaincontrol.com', 'ttl' => 3600]]),
            'api.godaddy.com/v1/domains/myshop.in/records' => Http::response(null, 200),
        ]);

        $this->godaddy(['api_token' => 'PAT123'])->setDnsRecords($this->domain(), $this->records());

        Http::assertSent(function (HttpRequest $r) {
            if ($r->method() !== 'PUT') {
                return false;
            }
            $body = $r->data();

            return $r->url() === 'https://api.godaddy.com/v1/domains/myshop.in/records' && $r->header('Authorization') === ['Bearer PAT123']
                && count($body) === 6 && $body[0]['type'] === 'NS'
                && $body[1] === ['type' => 'A', 'name' => '@', 'ttl' => 3600, 'data' => '203.0.113.10']
                && $body[2] === ['type' => 'CNAME', 'name' => 'www', 'ttl' => 3600, 'data' => 'myshop.in']
                && $body[3] === ['type' => 'MX', 'name' => '@', 'ttl' => 3600, 'data' => 'mail.myshop.in', 'priority' => 10]
                && $body[5] === ['type' => 'SRV', 'name' => '@', 'ttl' => 3600, 'data' => 'sip.myshop.in', 'service' => '_sip', 'protocol' => '_tcp', 'priority' => 1, 'weight' => 5, 'port' => 5060];
        });
    }

    public function test_godaddy_access_denied_explains_the_account_restriction(): void
    {
        Http::fake(['*' => Http::response(['code' => 'ACCESS_DENIED', 'message' => 'Authenticated user is not allowed access'], 403)]);

        $result = $this->godaddy()->testConnection();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('ACCESS_DENIED', $result['message']);
        $this->assertStringContainsString('qualifying accounts', $result['message']);
        $this->assertStringNotContainsString('GDSECRET', $result['message']);
        $this->expectException(RegistrarException::class);
        $this->godaddy()->setLock($this->domain(), false);
    }

    // Cloudflare -----------------------------------------------------------------------------------------------------

    private function cloudflare(): CloudflareRegistrarDriver
    {
        return new CloudflareRegistrarDriver($this->registrar('cloudflare', ['account_id' => 'acc123', 'api_token' => 'CFTOKEN']));
    }

    public function test_cloudflare_info_and_connection(): void
    {
        Http::fake([
            'api.cloudflare.com/client/v4/accounts/acc123/registrar/registrations?*' => Http::response(['success' => true, 'result' => []]),
            'api.cloudflare.com/client/v4/accounts/acc123/registrar/registrations/myshop.in' => Http::response(['success' => true, 'result' => [
                'domain_name' => 'myshop.in', 'expires_at' => '2027-02-03T00:00:00Z', 'locked' => true, 'status' => 'active',
            ]]),
            'api.cloudflare.com/client/v4/zones?*' => Http::response(['success' => true, 'result' => [['id' => 'zone1', 'name' => 'myshop.in', 'name_servers' => ['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com']]]]),
        ]);
        $driver = $this->cloudflare();

        $this->assertTrue($driver->testConnection()['ok']);
        $info = $driver->info($this->domain());

        $this->assertSame('2027-02-03', $info['expires_at']->toDateString());
        $this->assertTrue($info['locked']);
        $this->assertSame(['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com'], $info['nameservers']);
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api.cloudflare.com/client/v4/accounts/acc123/registrar/registrations?per_page=1')
            && $r->header('Authorization') === ['Bearer CFTOKEN']);
    }

    public function test_cloudflare_dns_uses_one_batch_and_unsupported_actions_explain_why(): void
    {
        Http::fake([
            'api.cloudflare.com/client/v4/zones?*' => Http::response(['success' => true, 'result' => [['id' => 'zone1', 'name' => 'myshop.in']]]),
            'api.cloudflare.com/client/v4/zones/zone1/dns_records?*' => Http::response(['success' => true, 'result' => [['id' => 'old1', 'type' => 'A', 'name' => 'myshop.in', 'content' => '1.1.1.1']], 'result_info' => ['total_pages' => 1]]),
            'api.cloudflare.com/client/v4/zones/zone1/dns_records/batch' => Http::response(['success' => true, 'result' => []]),
        ]);

        $this->cloudflare()->setDnsRecords($this->domain(), $this->records());

        Http::assertSent(function (HttpRequest $r) {
            if (! str_ends_with($r->url(), '/zones/zone1/dns_records/batch')) {
                return false;
            }
            $posts = $r['posts'];

            return $r['deletes'] === [['id' => 'old1']] && count($posts) === 5
                && $posts[0] === ['type' => 'A', 'name' => 'myshop.in', 'ttl' => 3600, 'proxied' => false, 'content' => '203.0.113.10']
                && $posts[1]['name'] === 'www.myshop.in' && $posts[1]['ttl'] === 1
                && $posts[2]['priority'] === 10
                && $posts[4]['data'] === ['priority' => 1, 'weight' => 5, 'port' => 5060, 'target' => 'sip.myshop.in'];
        });

        foreach (['setNameservers' => [['ns1.x.in', 'ns2.x.in']], 'setLock' => [true], 'eppCode' => []] as $method => $args) {
            try {
                $this->cloudflare()->{$method}($this->domain(), ...$args);
                $this->fail("{$method} should throw.");
            } catch (RegistrarException $e) {
                $this->assertStringContainsString('Cloudflare', $e->getMessage());
            }
        }
    }

    public function test_cloudflare_api_error_becomes_registrar_exception(): void
    {
        Http::fake(['*' => Http::response(['success' => false, 'errors' => [['code' => 10000, 'message' => 'Authentication error']]], 403)]);

        $this->expectException(RegistrarException::class);
        $this->expectExceptionMessage('Cloudflare: Authentication error');
        $this->cloudflare()->info($this->domain());
    }

    // Wix ------------------------------------------------------------------------------------------------------------

    private function wix(): WixDriver
    {
        return new WixDriver($this->registrar('wix', ['account_id' => 'wix-acc', 'api_key' => 'WIXKEY']));
    }

    public function test_wix_dns_zone_patch_groups_values_and_keeps_ns_soa(): void
    {
        Http::fake([
            'www.wixapis.com/domains/v1/connected-domains?*' => Http::response(['connectedDomains' => []]),
            'www.wixapis.com/domains/v1/dns-zones/myshop.in' => Http::response(['dnsZone' => ['domainName' => 'myshop.in', 'records' => [
                ['type' => 'A', 'hostName' => 'myshop.in', 'ttl' => 3600, 'values' => ['185.230.63.171']],
                ['type' => 'NS', 'hostName' => 'myshop.in', 'ttl' => 86400, 'values' => ['ns8.wixdns.net', 'ns9.wixdns.net']],
                ['type' => 'SOA', 'hostName' => 'myshop.in', 'ttl' => 3600, 'values' => ['ns8.wixdns.net. support.wix.com. 1 2 3 4 5']],
            ]]]),
        ]);
        $records = $this->records()->push(new DnsRecord(['type' => 'A', 'name' => '@', 'content' => '203.0.113.11', 'ttl' => 3600]));

        $this->assertTrue($this->wix()->testConnection()['ok']);
        $this->wix()->setDnsRecords($this->domain(), $records);

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET' && str_starts_with($r->url(), 'https://www.wixapis.com/domains/v1/connected-domains')
            && $r->header('Authorization') === ['WIXKEY'] && $r->header('wix-account-id') === ['wix-acc']);
        Http::assertSent(function (HttpRequest $r) {
            if ($r->method() !== 'PATCH') {
                return false;
            }
            $add = collect($r['additions'])->keyBy(fn ($a) => $a['type'].' '.$a['hostName']);

            return $r['deletions'] === [['type' => 'A', 'hostName' => 'myshop.in', 'ttl' => 3600, 'values' => ['185.230.63.171']]]
                && $add['A myshop.in']['values'] === ['203.0.113.10', '203.0.113.11']
                && $add['CNAME www.myshop.in']['values'] === ['myshop.in']
                && $add['MX myshop.in']['values'] === ['10 mail.myshop.in']
                && $add['SRV _sip._tcp.myshop.in']['values'] === ['1 5 5060 sip.myshop.in'];
        });
    }

    public function test_wix_nameservers_info_and_unsupported_actions(): void
    {
        Http::fake([
            'www.wixapis.com/domains/v1/registered-domains/myshop.in' => Http::response(['registeredDomain' => [
                'id' => 'myshop.in', 'domain' => 'myshop.in', 'nameServers' => ['NS12.WIXDNS.NET', 'ns13.wixdns.net'],
            ]]),
        ]);

        $this->wix()->setNameservers($this->domain(), ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']);
        $info = $this->wix()->info($this->domain());

        $this->assertSame(['ns12.wixdns.net', 'ns13.wixdns.net'], $info['nameservers']);
        $this->assertNull($info['locked']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH'
            && $r->data() === ['registeredDomain' => ['id' => '', 'domain' => 'myshop.in', 'nameServers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']]]);

        $this->expectException(RegistrarException::class);
        $this->wix()->eppCode($this->domain());
    }

    public function test_wix_error_becomes_registrar_exception(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Unauthorized'], 401)]);

        $this->expectException(RegistrarException::class);
        $this->expectExceptionMessage('Unauthorized');
        $this->wix()->setDnsRecords($this->domain(), $this->records());
    }
}
