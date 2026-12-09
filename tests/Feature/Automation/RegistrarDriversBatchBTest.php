<?php

namespace Tests\Feature\Automation;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Registrar;
use App\Services\Registrars\DomainOperations;
use App\Services\Registrars\Drivers\DynadotDriver;
use App\Services\Registrars\Drivers\EpikDriver;
use App\Services\Registrars\Drivers\NameBrightDriver;
use App\Services\Registrars\Drivers\NameSiloDriver;
use App\Services\Registrars\Drivers\PorkbunDriver;
use App\Services\Registrars\Drivers\SavDriver;
use App\Services\Registrars\Drivers\VebonixDriver;
use App\Services\Registrars\ManagesDns;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Dynadot, Porkbun, NameSilo, Epik, NameBright, Vebonix (LogicBoxes) and Sav drivers: URLs, auth and body shapes. */
class RegistrarDriversBatchBTest extends TestCase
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
            new DnsRecord(['type' => 'CNAME', 'name' => 'www', 'content' => 'myshop.in', 'ttl' => 1]),
            new DnsRecord(['type' => 'MX', 'name' => '@', 'content' => 'mail.myshop.in', 'ttl' => 3600, 'priority' => 10]),
            new DnsRecord(['type' => 'TXT', 'name' => '@', 'content' => 'v=spf1 mx -all', 'ttl' => 3600]),
        ]);
    }

    private function srv(): DnsRecord
    {
        return new DnsRecord(['type' => 'SRV', 'name' => '_sip._tcp', 'content' => '5 5060 sip.myshop.in', 'ttl' => 3600, 'priority' => 1]);
    }

    /** Query string of a request as an array (works for GET and form bodies). */
    private function q(HttpRequest $r): array
    {
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $query);

        return $query;
    }

    public function test_every_module_is_registered_and_resolves_to_its_driver(): void
    {
        $expected = [
            'dynadot' => DynadotDriver::class, 'porkbun' => PorkbunDriver::class, 'namesilo' => NameSiloDriver::class,
            'epik' => EpikDriver::class, 'namebright' => NameBrightDriver::class, 'vebonix' => VebonixDriver::class, 'sav' => SavDriver::class,
        ];
        foreach ($expected as $module => $class) {
            $config = Registrar::modules()[$module];
            $this->assertSame($class, $config['class']);
            $this->assertNotEmpty($config['fields']);
            $this->assertStringStartsWith('https://', $config['docs']);
            $this->assertInstanceOf(RegistrarDriver::class, app(DomainOperations::class)->driver($this->registrar($module, [])));
        }
        foreach (['namesilo', 'vebonix', 'sav'] as $module) {
            $this->assertTrue(Registrar::modules()[$module]['experimental']);
        }
        $this->assertNotInstanceOf(ManagesDns::class, new SavDriver($this->registrar('sav', [])));
    }

    // Dynadot ---------------------------------------------------------------------------------------------------------

    public function test_dynadot_connection_nameservers_lock_epp_info_and_dns(): void
    {
        Http::fake(function (HttpRequest $r) {
            return Http::response(match ($this->q($r)['command'] ?? '') {
                'get_account_balance' => ['GetAccountBalanceResponse' => ['ResponseCode' => 0, 'Status' => 'success', 'BalanceList' => [['Currency' => 'USD', 'Amount' => '300.00']]]],
                'get_transfer_auth_code' => ['GetTransferAuthCodeResponse' => ['ResponseCode' => 0, 'Status' => 'success', 'AuthCode' => 'dyn-auth']],
                'domain_info' => ['DomainInfoResponse' => ['ResponseCode' => 0, 'Status' => 'success', 'DomainInfo' => ['Name' => 'myshop.in', 'Expiration' => '1861430589062', 'Locked' => 'yes']]],
                'get_ns' => ['GetNsResponse' => ['ResponseCode' => 0, 'Status' => 'success', 'NsContent' => ['Host0' => 'NS1.HOST.IN', 'Host1' => 'ns2.host.in']]],
                default => ['SetResponse' => ['ResponseCode' => '0', 'Status' => 'success']],
            });
        });
        $driver = new DynadotDriver($this->registrar('dynadot', ['api_key' => 'DYNKEY'], sandbox: true));

        $this->assertTrue($driver->testConnection()['ok']);
        $this->assertStringContainsString('USD 300.00', $driver->testConnection()['message']);
        $driver->setNameservers($this->domain(), ['ns1.host.in', 'ns2.host.in']);
        $driver->setLock($this->domain(), true);
        $this->assertSame('dyn-auth', $driver->eppCode($this->domain()));
        $info = $driver->info($this->domain());
        $this->assertSame('2028-12-26', $info['expires_at']->toDateString());
        $this->assertTrue($info['locked']);
        $this->assertSame(['ns1.host.in', 'ns2.host.in'], $info['nameservers']);
        $driver->setDnsRecords($this->domain(), $this->records());

        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api-sandbox.dynadot.com/api3.json?') && $this->q($r)['key'] === 'DYNKEY');
        Http::assertSent(fn (HttpRequest $r) => ($q = $this->q($r))['command'] === 'set_ns' && $q['domain'] === 'myshop.in' && $q['ns0'] === 'ns1.host.in' && $q['ns1'] === 'ns2.host.in');
        Http::assertSent(fn (HttpRequest $r) => ($q = $this->q($r))['command'] === 'lock_domain' && $q['domain'] === 'myshop.in');
        Http::assertSent(fn (HttpRequest $r) => ($q = $this->q($r))['command'] === 'set_dns2'
            && $q['main_record_type0'] === 'a' && $q['main_record0'] === '203.0.113.10'
            && $q['main_record_type1'] === 'mx' && $q['main_record1'] === 'mail.myshop.in' && $q['main_recordx1'] === '10'
            && $q['main_record_type2'] === 'txt'
            && $q['subdomain0'] === 'www' && $q['sub_record_type0'] === 'cname' && $q['sub_record0'] === 'myshop.in'
            && $q['ttl'] === '3600');
    }

    public function test_dynadot_errors_and_unsupported_records_raise_registrar_exceptions(): void
    {
        Http::fake(['*' => Http::response(['SetNsResponse' => ['ResponseCode' => '-1', 'Status' => 'error', 'Error' => 'domain not found']])]);
        $driver = new DynadotDriver($this->registrar('dynadot', ['api_key' => 'DYNKEY']));

        try {
            $driver->setNameservers($this->domain(), ['ns1.host.in']);
            $this->fail('Expected a RegistrarException');
        } catch (RegistrarException $e) {
            $this->assertStringContainsString('domain not found', $e->getMessage());
            $this->assertStringNotContainsString('DYNKEY', $e->getMessage());
        }
        $this->assertFalse($driver->testConnection()['ok']);

        $this->expectException(RegistrarException::class);
        $driver->setDnsRecords($this->domain(), collect([$this->srv()]));
    }

    // Porkbun ---------------------------------------------------------------------------------------------------------

    public function test_porkbun_connection_nameservers_info_and_dns(): void
    {
        Http::fake([
            'api.porkbun.com/api/json/v3/ping' => Http::response(['status' => 'SUCCESS', 'credentialsValid' => true, 'account' => 'ahuser']),
            'api.porkbun.com/api/json/v3/domain/get/myshop.in' => Http::response(['status' => 'SUCCESS', 'domain' => ['domain' => 'myshop.in', 'expireDate' => '2027-06-17 18:30:00', 'securityLock' => 1]]),
            'api.porkbun.com/api/json/v3/domain/getNs/myshop.in' => Http::response(['status' => 'SUCCESS', 'ns' => ['CURITIBA.PORKBUN.COM', 'fortaleza.porkbun.com']]),
            'api.porkbun.com/api/json/v3/dns/retrieve/myshop.in' => Http::response(['status' => 'SUCCESS', 'records' => [['id' => '111', 'name' => 'myshop.in', 'type' => 'A', 'content' => '1.2.3.4', 'ttl' => '600', 'prio' => null]]]),
            'api.porkbun.com/api/json/v3/dns/create/myshop.in' => Http::response(['status' => 'SUCCESS', 'id' => 222]),
            'api.porkbun.com/*' => Http::response(['status' => 'SUCCESS']),
        ]);
        $driver = new PorkbunDriver($this->registrar('porkbun', ['api_key' => 'pk1_x', 'secret_api_key' => 'sk1_y']));

        $this->assertSame(['ok' => true, 'message' => 'Connected to Porkbun as ahuser.'], $driver->testConnection());
        $driver->setNameservers($this->domain(), ['ns1.host.in', 'ns2.host.in']);
        $info = $driver->info($this->domain());
        $this->assertSame('2027-06-17', $info['expires_at']->toDateString());
        $this->assertTrue($info['locked']);
        $this->assertSame(['curitiba.porkbun.com', 'fortaleza.porkbun.com'], $info['nameservers']);
        $driver->setDnsRecords($this->domain(), $this->records());

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.porkbun.com/api/json/v3/domain/updateNs/myshop.in' && $r->method() === 'POST'
            && $r->header('X-API-Key') === ['pk1_x'] && $r->header('X-Secret-API-Key') === ['sk1_y'] && $r['ns'] === ['ns1.host.in', 'ns2.host.in']);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.porkbun.com/api/json/v3/dns/delete/myshop.in/111');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/dns/create/myshop.in') && $r['type'] === 'A' && $r['name'] === '' && $r['ttl'] === 3600);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/dns/create/myshop.in') && $r['type'] === 'MX' && $r['prio'] === 10);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/dns/create/myshop.in') && $r['type'] === 'CNAME' && $r['name'] === 'www' && ! isset($r['ttl']));
        Http::assertSentCount(1 + 1 + 2 + 1 + 1 + 4);
    }

    public function test_porkbun_errors_and_missing_lock_and_epp_calls(): void
    {
        Http::fake(['*' => Http::response(['status' => 'ERROR', 'code' => 'INVALID_DOMAIN', 'message' => 'Invalid domain.'], 400)]);
        $driver = new PorkbunDriver($this->registrar('porkbun', ['api_key' => 'pk1_x', 'secret_api_key' => 'sk1_y']));

        try {
            $driver->setNameservers($this->domain(), ['ns1.host.in']);
            $this->fail('Expected a RegistrarException');
        } catch (RegistrarException $e) {
            $this->assertSame('Porkbun domain/updateNs failed: Invalid domain.', $e->getMessage());
        }
        $this->assertFalse($driver->testConnection()['ok']);
        foreach ([fn () => $driver->setLock($this->domain(), true), fn () => $driver->eppCode($this->domain())] as $call) {
            try {
                $call();
                $this->fail('Expected a RegistrarException');
            } catch (RegistrarException $e) {
                $this->assertStringContainsString('Porkbun panel', $e->getMessage());
            }
        }
    }

    // NameSilo --------------------------------------------------------------------------------------------------------

    public function test_namesilo_connection_nameservers_lock_epp_info_and_dns(): void
    {
        $ok = fn (array $extra = []) => Http::response(['request' => ['operation' => 'x'], 'reply' => ['code' => 300, 'detail' => 'success'] + $extra]);
        Http::fake([
            'www.namesilo.com/api/getAccountBalance*' => $ok(['balance' => '42.10']),
            'www.namesilo.com/api/getDomainInfo*' => $ok(['expires' => '2027-03-01', 'locked' => 'Yes', 'nameservers' => [['position' => 1, 'nameserver' => 'NS1.DNSOWL.COM'], ['position' => 2, 'nameserver' => 'ns2.dnsowl.com']]]),
            'www.namesilo.com/api/dnsListRecords*' => $ok(['resource_record' => [['record_id' => 'abc1', 'type' => 'A', 'host' => 'myshop.in', 'value' => '1.2.3.4', 'ttl' => 7207, 'distance' => 0]]]),
            'www.namesilo.com/api/*' => $ok(),
        ]);
        $driver = new NameSiloDriver($this->registrar('namesilo', ['api_key' => 'NSKEY']));

        $this->assertSame(['ok' => true, 'message' => 'Connected to NameSilo. Balance USD 42.10.'], $driver->testConnection());
        $driver->setNameservers($this->domain(), ['ns1.host.in', 'ns2.host.in']);
        $driver->setLock($this->domain(), false);
        $info = $driver->info($this->domain());
        $this->assertSame('2027-03-01', $info['expires_at']->toDateString());
        $this->assertTrue($info['locked']);
        $this->assertSame(['ns1.dnsowl.com', 'ns2.dnsowl.com'], $info['nameservers']);
        $driver->setDnsRecords($this->domain(), $this->records());

        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://www.namesilo.com/api/getAccountBalance?')
            && ($q = $this->q($r))['version'] === '1' && $q['type'] === 'json' && $q['key'] === 'NSKEY');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/api/changeNameServers?') && ($q = $this->q($r))['domain'] === 'myshop.in' && $q['ns1'] === 'ns1.host.in' && $q['ns2'] === 'ns2.host.in');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/api/domainUnlock?'));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/api/dnsDeleteRecord?') && $this->q($r)['rrid'] === 'abc1');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/api/dnsAddRecord?') && ($q = $this->q($r))['rrtype'] === 'MX' && $q['rrhost'] === '' && $q['rrvalue'] === 'mail.myshop.in' && $q['rrdistance'] === '10' && $q['rrttl'] === '3600');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/api/dnsAddRecord?') && ($q = $this->q($r))['rrtype'] === 'CNAME' && $q['rrhost'] === 'www' && $q['rrttl'] === '7207');

        try {
            $driver->eppCode($this->domain());
            $this->fail('Expected a RegistrarException');
        } catch (RegistrarException $e) {
            $this->assertStringContainsString('emailed the EPP code', $e->getMessage());
        }
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/api/retrieveAuthCode?'));
    }

    public function test_namesilo_error_codes_raise_registrar_exceptions(): void
    {
        Http::fake(['*' => Http::response(['request' => [], 'reply' => ['code' => 110, 'detail' => 'Invalid API Key']])]);
        $driver = new NameSiloDriver($this->registrar('namesilo', ['api_key' => 'NSKEY'], sandbox: true));

        $result = $driver->testConnection();
        $this->assertFalse($result['ok']);
        $this->assertSame('NameSilo getAccountBalance failed: Invalid API Key', $result['message']);
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://sandbox.namesilo.com/api/'));
        $this->expectException(RegistrarException::class);
        $driver->info($this->domain());
    }

    // Epik ------------------------------------------------------------------------------------------------------------

    public function test_epik_connection_nameservers_lock_epp_info_and_dns(): void
    {
        Http::fake([
            'usersapiv2.epik.com/v2/users/balance' => Http::response(['code' => 1000, 'message' => 'ok', 'balance' => ['in-store' => '12.50']]),
            'usersapiv2.epik.com/v2/domains/myshop.in/name_servers' => Http::response(['code' => 1000, 'message' => 'ok', 'data' => ['name' => 'myshop.in', 'code' => 1000, 'message' => 'Command completed successfully']]),
            'usersapiv2.epik.com/v2/domains/myshop.in/lock' => Http::response(['data' => ['myshop.in' => ['code' => 3, 'message' => 'Already locked']]]),
            'usersapiv2.epik.com/v2/domains/myshop.in/authcode' => Http::response(['data' => ['domain' => 'myshop.in', 'auth_code' => 'Ep1k-Auth']]),
            'usersapiv2.epik.com/v2/domains/myshop.in/info' => Http::response(['data' => ['domain' => 'myshop.in', 'auto_renew' => false, 'locked' => true, 'registration_date' => '2024-01-01', 'expiration_date' => '2027-01-01', 'name_servers' => 'NS1.EPIK.COM ns2.epik.com']]),
            'usersapiv2.epik.com/v2/domains/myshop.in/records' => Http::response(['name' => 'myshop.in', 'code' => 1000, 'message' => 'ok']),
        ]);
        $driver = new EpikDriver($this->registrar('epik', ['api_key' => 'EPIK-KEY']));

        $this->assertSame(['ok' => true, 'message' => 'Connected to Epik. Balance 12.50.'], $driver->testConnection());
        $driver->setNameservers($this->domain(), ['ns1.host.in', 'ns2.host.in']);
        $driver->setLock($this->domain(), true);
        $this->assertSame('Ep1k-Auth', $driver->eppCode($this->domain()));
        $info = $driver->info($this->domain());
        $this->assertSame('2027-01-01', $info['expires_at']->toDateString());
        $this->assertTrue($info['locked']);
        $this->assertSame(['ns1.epik.com', 'ns2.epik.com'], $info['nameservers']);
        $driver->setDnsRecords($this->domain(), $this->records()->push($this->srv()));

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://usersapiv2.epik.com/v2/users/balance' && $r->header('Authorization') === ['Bearer EPIK-KEY']);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/name_servers') && $r->method() === 'PUT' && $r['nses'] === ['ns1' => 'ns1.host.in', 'ns2' => 'ns2.host.in']);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/myshop.in/lock') && $r->method() === 'PUT');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/records') && $r->method() === 'PUT'
            && $r['set_host_records_payload'][0] === ['HOST' => '@', 'TYPE' => 'A', 'DATA' => '203.0.113.10', 'AUX' => 0, 'TTL' => 3600]
            && $r['set_host_records_payload'][1] === ['HOST' => 'www', 'TYPE' => 'CNAME', 'DATA' => 'myshop.in', 'AUX' => 0, 'TTL' => 3600]
            && $r['set_host_records_payload'][2]['AUX'] === 10
            && $r['set_host_records_payload'][4] === ['HOST' => '_sip._tcp', 'TYPE' => 'SRV', 'DATA' => '5 5060 sip.myshop.in', 'AUX' => 1, 'TTL' => 3600]);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'SIGNATURE'));
    }

    public function test_epik_api_and_registry_errors_raise_registrar_exceptions(): void
    {
        Http::fake([
            'usersapiv2.epik.com/v2/domains/myshop.in/unlock' => Http::response(['data' => ['myshop.in' => ['code' => 2304, 'message' => 'Object status prohibits operation']]]),
            '*' => Http::response(['errors' => [['code' => 3, 'message' => 'Unable to perform this operation', 'description' => 'You are not owner of this domain']]], 400),
        ]);
        $driver = new EpikDriver($this->registrar('epik', ['api_key' => 'EPIK-KEY']));

        try {
            $driver->setNameservers($this->domain(), ['ns1.host.in', 'ns2.host.in']);
            $this->fail('Expected a RegistrarException');
        } catch (RegistrarException $e) {
            $this->assertStringContainsString('You are not owner of this domain', $e->getMessage());
            $this->assertStringNotContainsString('EPIK-KEY', $e->getMessage());
        }
        try {
            $driver->setLock($this->domain(), false);
            $this->fail('Expected a RegistrarException');
        } catch (RegistrarException $e) {
            $this->assertStringContainsString('Object status prohibits operation', $e->getMessage());
        }
        $this->assertFalse($driver->testConnection()['ok']);
    }

    // NameBright ------------------------------------------------------------------------------------------------------

    public function test_namebright_token_connection_nameservers_lock_epp_info_and_dns(): void
    {
        Http::fake([
            'api.namebright.com/auth/token' => Http::response(['access_token' => 'JWT123', 'token_type' => 'bearer', 'expires_in' => 3600]),
            'api.namebright.com/account' => Http::response(['wallet' => ['fundedAccount' => ['balance' => 50, 'fundedBalance' => 45.5]]]),
            'api.namebright.com/domains/myshop.in/nameservers' => Http::response(['domainName' => 'myshop.in', 'nameServers' => ['NS1.HOST.IN', 'ns2.host.in']]),
            'api.namebright.com/domains/myshop.in/hostrecords/all' => Http::response(['domainName' => 'myshop.in', 'aRecords' => [['recordId' => 7, 'subdomain' => '@', 'ipV4Address' => '1.2.3.4']], 'mxRecords' => [['recordId' => 8, 'subdomain' => '@', 'mailServer' => 'old.mx', 'priority' => 5]]]),
            'api.namebright.com/domains/myshop.in/hostrecords/*' => Http::response(null, 200),
            'api.namebright.com/domains/myshop.in' => Http::response(['domainName' => 'myshop.in', 'expirationDate' => '2027-05-05T00:00:00Z', 'locked' => false, 'authCode' => 'NB-auth']),
        ]);
        $driver = new NameBrightDriver($this->registrar('namebright', ['client_id' => 'ahapp', 'client_secret' => 'NBSECRET']));

        $this->assertSame(['ok' => true, 'message' => 'Connected to NameBright. Balance USD 45.5.'], $driver->testConnection());
        $driver->setNameservers($this->domain(), ['ns1.host.in', 'ns2.host.in']);
        $driver->setLock($this->domain(), true);
        $this->assertSame('NB-auth', $driver->eppCode($this->domain()));
        $info = $driver->info($this->domain());
        $this->assertSame('2027-05-05', $info['expires_at']->toDateString());
        $this->assertFalse($info['locked']);
        $this->assertSame(['ns1.host.in', 'ns2.host.in'], $info['nameservers']);
        $driver->setDnsRecords($this->domain(), $this->records()->push($this->srv()));

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.namebright.com/auth/token' && $r['grant_type'] === 'client_credentials' && $r['client_id'] === 'ahapp' && $r['client_secret'] === 'NBSECRET');
        Http::assertSentCount(1 + 1 + 1 + 1 + 1 + 2 + 1 + 2 + 5);   // one token for the driver's lifetime
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/domains/myshop.in/nameservers') && $r->method() === 'PUT' && $r->header('Authorization') === ['Bearer JWT123'] && $r['nameServers'] === ['ns1.host.in', 'ns2.host.in']);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.namebright.com/domains/myshop.in' && $r->method() === 'PUT' && $r['locked'] === true);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/hostrecords/a/7'));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/hostrecords/mx/8'));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/hostrecords/a') && $r->data() === ['subdomain' => '@', 'ipV4Address' => '203.0.113.10']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/hostrecords/mx') && $r->data() === ['subdomain' => '@', 'mailServer' => 'mail.myshop.in', 'priority' => 10]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/hostrecords/srv')
            && $r->data() === ['subdomain' => null, 'service' => 'sip', 'protocol' => 'tcp', 'priority' => 1, 'weight' => 5, 'port' => 5060, 'target' => 'sip.myshop.in']);
    }

    public function test_namebright_errors_raise_registrar_exceptions(): void
    {
        Http::fake([
            'api.namebright.com/auth/token' => Http::response(['access_token' => 'JWT123']),
            '*' => Http::response(['title' => 'Not Found', 'status' => 404, 'detail' => 'Domain myshop.in is not in this account'], 404),
        ]);
        $driver = new NameBrightDriver($this->registrar('namebright', ['client_id' => 'ahapp', 'client_secret' => 'NBSECRET']));

        try {
            $driver->setLock($this->domain(), true);
            $this->fail('Expected a RegistrarException');
        } catch (RegistrarException $e) {
            $this->assertStringContainsString('is not in this account', $e->getMessage());
        }
    }

    public function test_namebright_refused_credentials_fail_the_connection_test(): void
    {
        Http::fake(['api.namebright.com/auth/token' => Http::response(['error' => 'invalid_client'], 400)]);
        $result = (new NameBrightDriver($this->registrar('namebright', ['client_id' => 'ahapp', 'client_secret' => 'NBSECRET'])))->testConnection();
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('invalid_client', $result['message']);
        $this->assertStringNotContainsString('NBSECRET', $result['message']);
    }

    // Vebonix (LogicBoxes) ---------------------------------------------------------------------------------------------

    public function test_vebonix_logicboxes_connection_nameservers_lock_epp_info_and_dns(): void
    {
        Http::fake(function (HttpRequest $r) {
            $path = (string) parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                str_ends_with($path, '/billing/reseller-balance.json') => Http::response(['sellingcurrencysymbol' => 'INR', 'sellingcurrencybalance' => '1500.00']),
                str_ends_with($path, '/domains/orderid.json') => Http::response('5551234'),
                str_ends_with($path, '/domains/details.json') => Http::response(['orderid' => '5551234', 'domsecret' => 'LB-secret']),
                str_ends_with($path, '/domains/details-by-name.json') => Http::response(['orderid' => '5551234', 'endtime' => '1830297600', 'orderstatus' => ['transferlock'], 'ns1' => 'DNS1.VEBONIX.COM', 'ns2' => 'dns2.vebonix.com']),
                str_ends_with($path, '/dns/manage/search-records.json') => Http::response(match ($this->q($r)['type']) {
                    'A' => ['recsonpage' => '1', 'recsindb' => '1', '1' => ['host' => 'www', 'value' => '1.2.3.4', 'type' => 'A', 'timetolive' => '14400']],
                    'NS' => ['recsonpage' => '1', 'recsindb' => '1', '1' => ['host' => 'myshop.in', 'value' => 'dns1.vebonix.com', 'type' => 'NS']],
                    default => ['recsonpage' => '0', 'recsindb' => '0'],
                }),
                default => Http::response(['status' => 'Success']),
            };
        });
        $driver = new VebonixDriver($this->registrar('vebonix', ['auth_userid' => '777', 'api_key' => 'LBKEY'], sandbox: true));

        $this->assertSame(['ok' => true, 'message' => 'Connected to Vebonix (LogicBoxes) test API. Balance INR 1500.00.'], $driver->testConnection());
        $driver->setNameservers($this->domain(), ['ns1.host.in', 'ns2.host.in']);
        $driver->setLock($this->domain(), false);
        $this->assertSame('LB-secret', $driver->eppCode($this->domain()));
        $info = $driver->info($this->domain());
        $this->assertSame(1830297600, $info['expires_at']->getTimestamp());
        $this->assertTrue($info['locked']);
        $this->assertSame(['dns1.vebonix.com', 'dns2.vebonix.com'], $info['nameservers']);
        $driver->setDnsRecords($this->domain(), $this->records()->push($this->srv()));

        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://test.httpapi.com/api/billing/reseller-balance.json?')
            && ($q = $this->q($r))['auth-userid'] === '777' && $q['api-key'] === 'LBKEY' && $q['reseller-id'] === '777');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://test.httpapi.com/api/domains/modify-ns.json' && $r->method() === 'POST'
            && str_contains($r->body(), 'order-id=5551234') && str_contains($r->body(), 'ns=ns1.host.in&ns=ns2.host.in') && str_contains($r->body(), 'api-key=LBKEY'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/domains/disable-theft-protection.json') && str_contains($r->body(), 'order-id=5551234'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/dns/manage/delete-ipv4-record.json') && str_contains($r->body(), 'host=www') && str_contains($r->body(), 'value=1.2.3.4'));
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/dns/manage/delete-ns-record.json'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/dns/manage/add-ipv4-record.json') && str_contains($r->body(), 'value=203.0.113.10') && ! str_contains($r->body(), 'host=') && str_contains($r->body(), 'ttl=3600'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/dns/manage/add-mx-record.json') && str_contains($r->body(), 'priority=10'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/dns/manage/add-cname-record.json') && str_contains($r->body(), 'host=www') && ! str_contains($r->body(), 'ttl='));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/dns/manage/add-srv-record.json')
            && str_contains($r->body(), 'host=_sip._tcp.myshop.in') && str_contains($r->body(), 'value=sip.myshop.in') && str_contains($r->body(), 'port=5060') && str_contains($r->body(), 'weight=5') && str_contains($r->body(), 'priority=1'));
    }

    public function test_vebonix_errors_raise_registrar_exceptions(): void
    {
        Http::fake(['*' => Http::response(['status' => 'ERROR', 'message' => 'Website doesn\'t exist for myshop.in'], 500)]);
        $driver = new VebonixDriver($this->registrar('vebonix', ['auth_userid' => '777', 'api_key' => 'LBKEY']));

        try {
            $driver->setNameservers($this->domain(), ['ns1.host.in']);
            $this->fail('Expected a RegistrarException');
        } catch (RegistrarException $e) {
            $this->assertStringContainsString("Website doesn't exist", $e->getMessage());
            $this->assertStringNotContainsString('LBKEY', $e->getMessage());
        }
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://httpapi.com/api/'));
        $this->assertFalse($driver->testConnection()['ok']);
        $this->expectException(RegistrarException::class);
        $driver->setDnsRecords($this->domain(), collect([new DnsRecord(['type' => 'CAA', 'name' => '@', 'content' => '0 issue "letsencrypt.org"', 'ttl' => 3600])]));
    }

    // Sav -------------------------------------------------------------------------------------------------------------

    public function test_sav_connection_nameservers_and_info(): void
    {
        Http::fake([
            'api.sav.com/domains_api_v1/get_active_domains_in_account*' => Http::response(['domains' => [
                ['domain_name' => 'other.com', 'expiration_date' => '2026-01-01'],
                ['domain_name' => 'myshop.in', 'expiration_date' => '2027-08-08', 'nameservers' => ['NS1.SAV.COM', 'ns2.sav.com']],
            ]]),
            'api.sav.com/*' => Http::response(['status' => 'success']),
        ]);
        $driver = new SavDriver($this->registrar('sav', ['api_key' => 'SAVKEY']));

        $this->assertSame(['ok' => true, 'message' => 'Connected to Sav.'], $driver->testConnection());
        $driver->setNameservers($this->domain(), ['ns1.host.in', 'ns2.host.in']);
        $info = $driver->info($this->domain());
        $this->assertSame('2027-08-08', $info['expires_at']->toDateString());
        $this->assertNull($info['locked']);
        $this->assertSame(['ns1.sav.com', 'ns2.sav.com'], $info['nameservers']);

        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api.sav.com/domains_api_v1/update_domain_nameservers?') && $r->method() === 'GET'
            && $r->header('APIKEY') === ['SAVKEY'] && ($q = $this->q($r))['domain_name'] === 'myshop.in' && $q['ns_1'] === 'ns1.host.in' && $q['ns_2'] === 'ns2.host.in');
    }

    public function test_sav_errors_and_missing_calls_raise_registrar_exceptions(): void
    {
        Http::fake(['*' => Http::response(['error_message' => 'Domain not found in account'], 400)]);
        $driver = new SavDriver($this->registrar('sav', ['api_key' => 'SAVKEY']));

        try {
            $driver->setNameservers($this->domain(), ['ns1.host.in']);
            $this->fail('Expected a RegistrarException');
        } catch (RegistrarException $e) {
            $this->assertSame('Sav update_domain_nameservers failed: Domain not found in account', $e->getMessage());
        }
        foreach ([fn () => $driver->setLock($this->domain(), true), fn () => $driver->eppCode($this->domain()), fn () => $driver->renew($this->domain(), 1)] as $call) {
            try {
                $call();
                $this->fail('Expected a RegistrarException');
            } catch (RegistrarException $e) {
                $this->assertStringContainsString('Sav', $e->getMessage());
            }
        }
    }

    public function test_sav_unauthorised_key_or_ip_fails_the_connection_test(): void
    {
        Http::fake(['*' => Http::response(null, 401)]);
        $result = (new SavDriver($this->registrar('sav', ['api_key' => 'SAVKEY'])))->testConnection();
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('not whitelisted', $result['message']);
    }
}
