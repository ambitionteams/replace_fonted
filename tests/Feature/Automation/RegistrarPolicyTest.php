<?php

namespace Tests\Feature\Automation;

use App\Models\AuditLog;
use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Registrars\Drivers\ConnectResellerDriver;
use App\Services\Registrars\Drivers\CosmotownDriver;
use App\Services\Registrars\Drivers\NamecheapDriver;
use App\Services\Registrars\DomainOperations;
use App\Services\Registrars\RegistrarException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Owner policy: buying (register / transfer / renew) is manual, staff mark it done; nameservers / DNS / lock go
 * through the registrar API; BigRock has no API, so its changes are saved here and raised as staff tasks.
 */
class RegistrarPolicyTest extends BillingTestCase
{
    private function staff(string $role = 'billing'): User
    {
        config(['admin.require_two_factor' => false]);

        return User::factory()->create(['role' => $role]);
    }

    private function namecheap(): Registrar
    {
        return Registrar::create([
            'module' => 'namecheap', 'name' => 'Namecheap', 'sandbox' => true, 'is_active' => true, 'is_default' => true,
            'credentials' => ['api_user' => 'ahuser', 'api_key' => 'NCKEY', 'username' => 'ahuser', 'client_ip' => '203.0.113.5'],
        ]);
    }

    private function bigrock(): Registrar
    {
        return Registrar::create(['module' => 'bigrock', 'name' => 'BigRock', 'is_active' => true, 'is_default' => true, 'credentials' => []]);
    }

    private function domain(User $user, ?Registrar $registrar, array $attrs = []): Domain
    {
        return Domain::create($attrs + [
            'user_id' => $user->id, 'registrar_id' => $registrar?->id, 'name' => 'myshop.co.in', 'tld' => 'co.in', 'status' => 'active',
            'currency' => 'INR', 'recurring_amount' => 649, 'auto_renew' => true, 'registrar_lock' => true,
            'registered_at' => now()->subYear(), 'expires_at' => now()->addDays(20)->startOfDay(),
        ]);
    }

    private function xml(string $inner = ''): string
    {
        return '<?xml version="1.0"?><ApiResponse Status="OK"><Errors/><CommandResponse>'.$inner.'</CommandResponse></ApiResponse>';
    }

    public function test_a_paid_domain_order_makes_no_registrar_call_and_waits_for_staff(): void
    {
        $this->namecheap();
        Http::fake(['api.sandbox.namecheap.com/*' => Http::response($this->xml()), '*' => Http::response('', 404)]); // RDAP 404 = available

        $user = User::factory()->billedIn('29')->create();
        $this->actingAs($user)->post(route('cart.add'), ['type' => 'domain', 'domain' => 'myshop.in', 'action' => 'register']);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertSessionHasNoErrors();
        $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'namecheap'));
        $domain = Domain::sole();
        $this->assertSame(['pending', 'register', 1], [$domain->status, $domain->pending_action, $domain->pending_years]);
        $this->assertNull($domain->registrar_id);
        $this->assertTrue(AuditLog::where('action', 'domain.awaiting_register')->exists());
        $this->get(route('dashboard.domains.show', $domain))->assertOk()->assertSee('Our domain team is registering it');

        $this->actingAs($this->staff())->get(route('admin.domains'))->assertOk()
            ->assertSee('Waiting for staff')->assertSee('Mark active')->assertDontSee('Retry registration');
    }

    public function test_staff_mark_active_records_the_registrar_account_and_expiry(): void
    {
        $registrar = $this->namecheap();
        Http::fake();
        $domain = $this->domain(User::factory()->billedIn()->create(), null, [
            'status' => 'pending', 'pending_action' => 'transfer', 'pending_years' => 1, 'pending_since' => now(), 'expires_at' => null,
        ]);

        $this->actingAs($this->staff());
        $this->post(route('admin.domains.action', $domain), ['action' => 'mark_active', 'registrar_id' => $registrar->id])->assertSessionHasErrors('expires_at');
        $this->post(route('admin.domains.action', $domain), ['action' => 'mark_active', 'registrar_id' => $registrar->id, 'expires_at' => '2027-12-20'])
            ->assertSessionHas('status');

        $domain->refresh();
        $this->assertSame('active', $domain->status);
        $this->assertSame($registrar->id, $domain->registrar_id);
        $this->assertSame('2027-12-20', $domain->expires_at->toDateString());
        $this->assertNull($domain->pending_action);
        $this->assertNotNull($domain->registered_at);
        $log = AuditLog::where('action', 'domain.marked_active')->sole();
        $this->assertSame('namecheap', $log->meta['registrar'] ?? null);
        Http::assertNothingSent();
    }

    public function test_renewal_is_manual_and_mark_renewed_extends_the_expiry(): void
    {
        $registrar = $this->namecheap();
        Http::fake(['*' => Http::response($this->xml())]);
        $user = User::factory()->billedIn()->create();
        $domain = $this->domain($user, $registrar);
        $expires = $domain->expires_at->copy();

        $invoice = app(BillingService::class)->renewDomain($domain, 2);
        $this->actingAs($user)->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);

        Http::assertNothingSent();
        $domain->refresh();
        $this->assertTrue($domain->expires_at->eq($expires));
        $this->assertSame(['renew', 2], [$domain->pending_action, $domain->pending_years]);

        // No expiry email while staff are on it, and nothing raises a second invoice.
        $domain->forceFill(['expires_at' => now()->addDays(7)])->save();
        $this->artisan('renewals:send-reminders')->assertSuccessful();
        $this->assertSame(0, \App\Models\ExpiryReminder::count());
        $domain->forceFill(['expires_at' => $expires])->save();
        $this->assertSame(1, Invoice::count());

        $this->actingAs($this->staff())->post(route('admin.domains.action', $domain), ['action' => 'mark_renewed'])->assertSessionHas('status');
        $domain->refresh();
        $this->assertTrue($domain->expires_at->eq($expires->copy()->addYears(2)));
        $this->assertNull($domain->pending_action);
        $this->assertTrue(AuditLog::where('action', 'domain.marked_renewed')->exists());
        $this->post(route('admin.domains.action', $domain), ['action' => 'mark_renewed'])->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_nameserver_change_on_an_api_registrar_calls_the_api(): void
    {
        config(['registrars.clients_can_change_nameservers' => true]); // owner rule 4: off by default
        $registrar = $this->namecheap();
        Http::fake(['api.sandbox.namecheap.com/*' => Http::response($this->xml('<DomainDNSSetCustomResult Domain="myshop.co.in" Updated="true"/>'))]);
        $user = User::factory()->billedIn()->create();
        $domain = $this->domain($user, $registrar);

        $this->actingAs($user)->put(route('dashboard.domains.nameservers', $domain), ['ns' => ['ns1.cloudflare.com', 'ns2.cloudflare.com', '', '']])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'updated at the registry'));

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r->url() === 'https://api.sandbox.namecheap.com/xml.response'
            && $r['Command'] === 'namecheap.domains.dns.setCustom' && $r['SLD'] === 'myshop' && $r['TLD'] === 'co.in'
            && $r['Nameservers'] === 'ns1.cloudflare.com,ns2.cloudflare.com' && $r['ApiKey'] === 'NCKEY' && $r['ClientIp'] === '203.0.113.5');
        $this->assertNull($domain->fresh()->manual_task);
    }

    public function test_bigrock_changes_are_saved_locally_and_raised_as_staff_tasks(): void
    {
        config(['registrars.clients_can_change_nameservers' => true]); // owner rule 4: off by default
        $registrar = $this->bigrock();
        Http::fake();
        $user = User::factory()->billedIn()->create();
        $domain = $this->domain($user, $registrar);

        $this->actingAs($user);
        $this->put(route('dashboard.domains.nameservers', $domain), ['ns' => ['ns1.cloudflare.com', 'ns2.cloudflare.com', '', '']])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'within a few hours'));
        $this->put(route('dashboard.domains.lock', $domain), ['registrar_lock' => '0'])->assertSessionHas('status');
        $this->nameserversAreOurs($domain);
        $this->post(route('dashboard.domains.dns.store', $domain), ['type' => 'A', 'name' => 'www', 'content' => '203.0.113.10', 'ttl' => 3600])->assertSessionHas('status');

        Http::assertNothingSent();
        $domain->refresh();
        $this->assertSame(['ns1.cloudflare.com', 'ns2.cloudflare.com'], $domain->nameservers);
        $this->assertFalse($domain->registrar_lock);
        $this->assertStringContainsString('BigRock: Set nameservers to ns1.cloudflare.com, ns2.cloudflare.com', $domain->manual_task);
        $this->assertStringContainsString('Turn the registrar lock off', $domain->manual_task);
        $this->assertStringContainsString('update the DNS records', $domain->manual_task);
        $this->assertTrue(AuditLog::where('action', 'domain.manual_task')->exists());

        // The same change asked twice stays one line.
        $this->put(route('dashboard.domains.nameservers', $domain), ['ns' => ['ns1.cloudflare.com', 'ns2.cloudflare.com', '', '']]);
        $this->assertSame(1, substr_count($domain->fresh()->manual_task, 'Set nameservers'));

        // EPP code (owner rule 2): a request + ticket for the domain team, the same as for API registrars.
        $this->post(route('dashboard.domains.epp', $domain))->assertRedirect();
        $this->assertNotNull($domain->fresh()->epp_requested_at);

        // Never instantiates a driver for a manual module; sync is a no-op.
        $ops = app(DomainOperations::class);
        $this->assertFalse($ops->hasApi($domain));
        $this->assertSame([true, null], $ops->sync($domain));
        try {
            $ops->driver($registrar);
            $this->fail('A manual module must not have a driver.');
        } catch (RegistrarException) {
        }

        $staff = $this->staff('admin');
        $this->actingAs($staff)->get(route('admin.domains'))->assertOk()->assertSee('Apply by hand at the registrar')->assertDontSee('Sync from registrar');
        $this->post(route('admin.domains.action', $domain), ['action' => 'task_done'])->assertSessionHas('status');
        $this->assertNull($domain->fresh()->manual_task);
        $this->assertTrue(AuditLog::where('action', 'domain.manual_task_done')->exists());

        // Registrars page: pills, docs link, no "Test connection" for the manual module, and the test route refuses it.
        $this->get(route('admin.registrars'))->assertOk()->assertSee('Manual (no API)')->assertSee('Experimental')
            ->assertSee('https://www.bigrock.in', false)->assertDontSee(route('admin.registrars.test', 'bigrock'), false);
        $this->post(route('admin.registrars.test', 'bigrock'))->assertSessionHas('error', fn ($m) => str_contains($m, 'no API'));
        Http::assertNothingSent();
    }

    public function test_namecheap_request_shapes(): void
    {
        $registrar = $this->namecheap();
        Http::fake(function (HttpRequest $r) {
            return Http::response($this->xml(match ($r['Command']) {
                'namecheap.domains.getInfo' => '<DomainGetInfoResult Status="Ok" DomainName="myshop.co.in"><DomainDetails><CreatedDate>12/20/2024</CreatedDate><ExpiredDate>12/20/2027</ExpiredDate></DomainDetails><DnsDetails ProviderType="CUSTOM"><Nameserver>NS1.EXAMPLE.NET</Nameserver><Nameserver>ns2.example.net</Nameserver></DnsDetails></DomainGetInfoResult>',
                'namecheap.domains.getRegistrarLock' => '<DomainGetRegistrarLockResult Domain="myshop.co.in" RegistrarLockStatus="true"/>',
                'namecheap.domains.setRegistrarLock' => '<DomainSetRegistrarLockResult Domain="myshop.co.in" IsSuccess="false"/>',
                default => '<DomainDNSSetHostsResult Domain="myshop.co.in" IsSuccess="true"/>',
            }));
        });
        $domain = $this->domain(User::factory()->billedIn()->create(), $registrar);
        $driver = new NamecheapDriver($registrar);

        $info = $driver->info($domain);
        $this->assertSame('2027-12-20', $info['expires_at']->toDateString());
        $this->assertTrue($info['locked']);
        $this->assertSame(['ns1.example.net', 'ns2.example.net'], $info['nameservers']);

        foreach ([['A', '@', '203.0.113.10', 1, null], ['MX', '@', 'mail.myshop.co.in', 99999, 5], ['SRV', '_sip._tcp', '5 5060 sip.myshop.co.in', 3600, 10]] as [$type, $name, $content, $ttl, $priority]) {
            DnsRecord::create(['domain_id' => $domain->id, 'type' => $type, 'name' => $name, 'content' => $content, 'ttl' => $ttl, 'priority' => $priority]);
        }
        $driver->setDnsRecords($domain, $domain->dnsRecords()->get());
        Http::assertSent(fn (HttpRequest $r) => $r['Command'] === 'namecheap.domains.dns.setHosts' && $r['EmailType'] === 'MX'
            && $r['RecordType1'] === 'A' && $r['HostName1'] === '@' && (int) $r['TTL1'] === 1800
            && $r['RecordType2'] === 'MX' && (int) $r['MXPref2'] === 5 && (int) $r['TTL2'] === 60000
            && ! isset($r['RecordType3'])); // SRV is not a setHosts type

        $this->expectException(RegistrarException::class); // IsSuccess="false" is a failure even with Status OK
        $driver->setLock($domain, false);
    }

    public function test_connectreseller_request_shapes(): void
    {
        $registrar = Registrar::create(['module' => 'connectreseller', 'name' => 'ConnectReseller', 'is_active' => true,
            'credentials' => ['api_key' => 'CRKEY', 'client_id' => '4242']]);
        $ok = fn ($data = null) => Http::response(['responseMsg' => ['statusCode' => 200, 'message' => 'Success'], 'responseData' => $data]);
        Http::fake([
            '*/ESHOP/ViewDomain*' => $ok([
                'domainNameId' => 777, 'websiteId' => 555, 'dnszoneId' => 999, 'expirationDate' => '2027-12-20T00:00:00',
                'nameserver1' => 'ns1.example.net', 'nameserver2' => 'ns2.example.net', 'isDomainLocked' => 'true', 'Authcode' => 'FALLBACK',
            ]),
            '*/ESHOP/ViewDNSRecord*' => $ok([
                ['dnsZoneRecordId' => 1, 'recordName' => 'myshop.co.in', 'recordType' => 'A', 'recordValue' => '203.0.113.10'],
                ['dnsZoneRecordId' => 2, 'recordName' => 'old', 'recordType' => 'A', 'recordValue' => '198.51.100.1'],
                ['dnsZoneRecordId' => 3, 'recordName' => 'myshop.co.in', 'recordType' => 'SOA', 'recordValue' => 'x'],
            ]),
            '*/ESHOP/ViewEPPCode*' => $ok('EPP-123'),
            '*' => $ok(),
        ]);
        $domain = $this->domain(User::factory()->billedIn()->create(), $registrar);
        $driver = new ConnectResellerDriver($registrar);

        $driver->setNameservers($domain, ['ns1.cloudflare.com', 'ns2.cloudflare.com']);
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api.connectreseller.com/ConnectReseller/ESHOP/UpdateNameServer?')
            && $r->method() === 'GET' && $r['APIKey'] === 'CRKEY' && (int) $r['domainNameId'] === 777 && $r['websiteName'] === 'myshop.co.in'
            && $r['nameServer1'] === 'ns1.cloudflare.com' && $r['nameServer2'] === 'ns2.cloudflare.com');

        $driver->setLock($domain, false);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/ManageDomainLock?') && $r['isDomainLocked'] === 'false' && (int) $r['domainNameId'] === 777);

        $driver->renew($domain, 2);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/RenewalOrder?') && (int) $r['OrderType'] === 2 && (int) $r['Duration'] === 2 && $r['Id'] === '4242');

        $this->assertSame('EPP-123', $driver->eppCode($domain));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/ViewEPPCode?') && (int) $r['domainNameId'] === 777);

        $info = $driver->info($domain);
        $this->assertSame('2027-12-20', $info['expires_at']->toDateString());
        $this->assertSame(['ns1.example.net', 'ns2.example.net'], $info['nameservers']);
        $this->assertTrue($info['locked']);

        DnsRecord::create(['domain_id' => $domain->id, 'type' => 'A', 'name' => '@', 'content' => '203.0.113.10', 'ttl' => 3600]);
        DnsRecord::create(['domain_id' => $domain->id, 'type' => 'MX', 'name' => '@', 'content' => 'mail.myshop.co.in', 'ttl' => 3600, 'priority' => 10]);
        $driver->setDnsRecords($domain, $domain->dnsRecords()->get());

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/DeleteDNSRecord?') && (int) $r['DNSZoneID'] === 999 && (int) $r['DNSZoneRecordID'] === 2);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/DeleteDNSRecord?') && in_array((int) $r['DNSZoneRecordID'], [1, 3], true));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/AddDNSRecord?') && (int) $r['DNSZoneID'] === 999
            && $r['RecordName'] === 'myshop.co.in' && $r['RecordType'] === 'MX' && $r['RecordValue'] === 'mail.myshop.co.in' && (int) $r['RecordPriority'] === 10);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/AddDNSRecord?') && $r['RecordType'] === 'A'); // already there
    }

    public function test_cosmotown_request_shape_and_no_dns_api_raises_a_task(): void
    {
        $registrar = Registrar::create(['module' => 'cosmotown', 'name' => 'Cosmotown', 'is_active' => true, 'is_default' => true,
            'credentials' => ['api_key' => 'CTKEY', 'base_url' => 'https://api.cosmotown.example/v1']]);
        Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);
        $domain = $this->domain(User::factory()->billedIn()->create(), $registrar);

        (new CosmotownDriver($registrar))->setNameservers($domain, ['ns1.cloudflare.com', 'ns2.cloudflare.com']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r->url() === 'https://api.cosmotown.example/v1/domains/myshop.co.in/nameservers'
            && $r->header('Authorization')[0] === 'Bearer CTKEY' && $r['nameservers'] === ['ns1.cloudflare.com', 'ns2.cloudflare.com']);

        DnsRecord::create(['domain_id' => $domain->id, 'type' => 'A', 'name' => '@', 'content' => '203.0.113.10', 'ttl' => 3600]);
        $this->assertSame([true, null], app(DomainOperations::class)->pushDns($domain));
        $this->assertStringContainsString('Cosmotown has no DNS API', $domain->fresh()->manual_task);
    }
}
