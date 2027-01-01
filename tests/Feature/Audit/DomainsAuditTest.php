<?php

namespace Tests\Feature\Audit;

use App\Models\DnsProvider;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Dns\DnsManager;
use App\Services\Dns\Drivers\VpsBindDriver;
use App\Services\Dns\NsLookup;
use App\Services\Orders\OrderManager;
use App\Services\Registrars\Contact;
use App\Services\Registrars\EppRequests;
use App\Services\Transfers\ServiceTransfers;
use Illuminate\Http\Client\Request as Req;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/** Each test states the RIGHT behaviour: a failure proves the finding. */
class DomainsAuditTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false, 'billing.nameservers' => ['ns1.ours.test', 'ns2.ours.test']]);
    }

    private function dom(User $u, array $x = []): Domain
    {
        return Domain::create($x + ['user_id' => $u->id, 'name' => 'myshop.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 500,
            'registered_at' => now()->subYear(), 'expires_at' => now()->addMonths(6)]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    /** A cPanel zone that already serves the client's website and mail. */
    private function whm(array &$zone, ?string $refuse = null): DnsProvider
    {
        $zone = [
            ['Line' => 1, 'type' => 'SOA', 'name' => 'myshop.in.'],
            ['Line' => 2, 'type' => 'NS', 'name' => 'myshop.in.', 'nsdname' => 'ns1.ours.test'],
            ['Line' => 3, 'type' => 'A', 'name' => 'myshop.in.', 'address' => '203.0.113.5'],
            ['Line' => 4, 'type' => 'MX', 'name' => 'myshop.in.', 'exchange' => 'myshop.in', 'preference' => 0],
            ['Line' => 5, 'type' => 'TXT', 'name' => 'default._domainkey.myshop.in.', 'txtdata' => 'v=DKIM1; p=abc'],
        ];
        Http::fake(function (Req $r) use (&$zone, $refuse) {
            $ok = fn ($d = []) => Http::response(['metadata' => ['result' => 1], 'data' => $d]);
            switch (basename((string) parse_url($r->url(), PHP_URL_PATH))) {
                case 'dumpzone': return $ok(['zone' => [['record' => $zone]]]);
                case 'removezonerecord':
                    $zone = array_values(array_filter($zone, fn ($x) => $x['Line'] !== (int) $r['line']));

                    return $ok();
                case 'addzonerecord':
                    if ($r['type'] === $refuse) {
                        return Http::response(['metadata' => ['result' => 0, 'reason' => 'refused']]);
                    }
                    $zone[] = ['Line' => 100 + count($zone)] + $r->data();

                    return $ok();
                default: return $ok();
            }
        });

        return DnsProvider::create(['name' => 'WHM', 'driver' => 'whm_dns', 'api_url' => 'https://whm.test:2087', 'account_id' => 'root', 'credentials' => 'x',
            'nameservers' => ['ns1.ours.test', 'ns2.ours.test'], 'is_default' => true, 'is_active' => true]);
    }

    public function test_first_dns_record_keeps_the_existing_cpanel_zone(): void
    {
        $zone = [];
        $this->whm($zone);
        $u = User::factory()->billedIn()->create();
        $d = $this->dom($u, ['nameservers' => ['ns1.ours.test', 'ns2.ours.test']]);
        app(NsLookup::class)->answer = ['ns1.ours.test', 'ns2.ours.test'];
        $this->actingAs($u)->post(route('dashboard.domains.dns.store', $d), ['type' => 'TXT', 'name' => '@', 'content' => 'google-site-verification=abc', 'ttl' => 3600])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $types = array_column($zone, 'type');
        $this->assertContains('A', $types, 'website A record gone');
        $this->assertContains('MX', $types, 'MX gone');
    }

    public function test_one_refused_record_does_not_empty_the_live_zone(): void
    {
        $zone = [];
        $p = $this->whm($zone, 'CAA');
        $d = $this->dom(User::factory()->billedIn()->create(), ['dns_provider_id' => $p->id, 'dns_zone_id' => 'myshop.in']);
        foreach ([['A', '203.0.113.5', null], ['CAA', '0 issue "x.org"', null], ['MX', 'mail.x.org', 10], ['TXT', 'v=spf1 -all', null]] as [$t, $c, $pr]) {
            $d->dnsRecords()->create(['type' => $t, 'name' => '@', 'content' => $c, 'ttl' => 3600, 'priority' => $pr]);
        }
        app(DnsManager::class)->push($d);
        $this->assertContains('MX', array_column($zone, 'type'));
    }

    public function test_split_dkim_txt_is_published_as_one_value(): void
    {
        $u = $this->admin();
        $d = $this->dom(User::factory()->billedIn()->create());
        $this->actingAs($u)->post(route('admin.dns.records.store', $d), ['type' => 'TXT', 'name' => 'k1._domainkey', 'content' => '"v=DKIM1; p=AAAA" "BBBB"', 'ttl' => 3600])->assertSessionHasNoErrors();
        $r = $d->dnsRecords()->sole();
        $out = (new VpsBindDriver(new DnsProvider(['nameservers' => ['a.test', 'b.test']])))->render('myshop.in', [$r->toArray()]);
        $this->assertStringNotContainsString('\\"', $out);
    }

    public function test_exported_zone_splits_long_txt_and_escapes_backslash(): void
    {
        $d = $this->dom(User::factory()->billedIn()->create());
        $d->dnsRecords()->create(['type' => 'TXT', 'name' => 'k', 'content' => 'v=DKIM1; p='.str_repeat('A', 400), 'ttl' => 3600]);
        preg_match_all('/"([^"]*)"/', app(DnsManager::class)->zoneFile($d), $m);
        $this->assertLessThanOrEqual(255, max(array_map('strlen', $m[1])));
    }

    public function test_same_record_twice_is_refused(): void
    {
        $d = $this->dom(User::factory()->billedIn()->create());
        $this->actingAs($this->admin());
        $rec = ['type' => 'A', 'name' => '@', 'content' => '203.0.113.9', 'ttl' => 3600];
        $this->post(route('admin.dns.records.store', $d), $rec);
        $this->post(route('admin.dns.records.store', $d), $rec);
        $this->assertSame(1, $d->dnsRecords()->count());
    }

    public function test_unquoted_caa_value_cannot_become_a_comment(): void
    {
        $d = $this->dom(User::factory()->billedIn()->create());
        $this->actingAs($this->admin())->post(route('admin.dns.records.store', $d), ['type' => 'CAA', 'name' => '@', 'content' => '0 issue ;', 'ttl' => 3600]);
        $r = $d->dnsRecords()->first();
        $this->assertTrue($r === null || str_contains($r->content, '"'), 'stored: '.$r?->content);
    }

    public function test_open_epp_request_does_not_survive_a_transfer_to_another_account(): void
    {
        Mail::fake();
        Http::fake();
        $a = User::factory()->billedIn()->create();
        $b = User::factory()->billedIn()->create();
        $d = $this->dom($a);
        app(EppRequests::class)->request($d);
        [$t, $error] = app(ServiceTransfers::class)->sendConfirmed($a, 'domain:'.$d->id, $b->email);
        $this->assertNull($error);
        $d->refresh();
        $this->assertSame($b->id, $d->user_id);
        $ticket = \App\Models\Ticket::sole();
        $this->assertTrue($d->epp_requested_at === null || $ticket->fresh()->status === 'closed');
    }

    public function test_staff_renewal_order_bills_the_clients_own_price(): void
    {
        $c = User::factory()->billedIn()->create();
        $d = $this->dom($c, ['recurring_amount' => 500]);
        $this->actingAs($this->admin())->post(route('admin.orders.store'), ['user_id' => $c->id, 'domains' => [['action' => 'renew', 'domain_id' => $d->id, 'years' => 1]], 'payment' => 'invoice'])->assertSessionHasNoErrors();
        $staff = (float) Invoice::sole()->subtotal;
        Invoice::query()->update(['status' => 'cancelled']);
        $client = (float) app(BillingService::class)->renewDomain($d->fresh(), 1)->subtotal;
        $this->assertEquals($client, $staff);
    }

    public function test_staff_cannot_renew_a_domain_that_is_not_registered_yet(): void
    {
        $c = User::factory()->billedIn()->create();
        $d = $this->dom($c, ['status' => 'pending', 'pending_action' => 'register', 'pending_years' => 1, 'registered_at' => null, 'expires_at' => null]);
        $this->actingAs($this->admin())->post(route('admin.orders.store'), ['user_id' => $c->id, 'domains' => [['action' => 'renew', 'domain_id' => $d->id, 'years' => 2]], 'payment' => 'paid', 'received' => 'gst', 'method' => 'upi', 'reference' => 'UTR99887766']);
        $this->assertSame('register', $d->fresh()->pending_action);
    }

    public function test_an_extension_is_not_sold_as_a_name(): void
    {
        Http::fake(fn () => Http::response([], 404));
        $j = $this->getJson('/domains/check?domain=co.in')->json('results.0');
        $r = $this->post(route('cart.add'), ['type' => 'domain', 'domain' => 'co.in']);
        $r->assertSessionHasErrors('domain');
    }

    public function test_registrant_phone_uses_the_clients_country_code(): void
    {
        $u = User::factory()->make(['country' => 'DE', 'phone' => '+49 1512 3456789']);
        $this->assertSame('+49.15123456789', Contact::from($u)['phone']);
    }

    public function test_mapping_cannot_add_a_name_still_held_in_grace(): void
    {
        Http::fake(fn () => Http::response([], 500));
        $owner = User::factory()->billedIn()->create();
        $other = User::factory()->billedIn()->create();
        $this->dom($owner, ['status' => 'expired', 'expires_at' => now()->subDays(5)]);
        $reg = Registrar::create(['module' => 'spaceship', 'name' => 'S', 'credentials' => ['api_key' => 'a', 'api_secret' => 'b'], 'is_active' => true, 'sandbox' => false]);
        $this->actingAs($this->admin())->post(route('admin.domains.mapping.store'), ['name' => 'myshop.in', 'email' => $other->email, 'registrar_id' => $reg->id]);
        $this->assertSame(1, Domain::where('name', 'myshop.in')->count());
    }

    public function test_cloudflare_two_year_registration_is_not_recorded_as_two_years(): void
    {
        Http::fake(fn () => Http::response(['success' => true, 'result' => []]));
        $c = User::factory()->billedIn()->create();
        $reg = Registrar::create(['module' => 'cloudflare', 'name' => 'CF', 'credentials' => ['api_token' => 'a', 'account_id' => 'b'], 'is_active' => true, 'sandbox' => false, 'is_default' => true]);
        $d = $this->dom($c, ['status' => 'pending', 'pending_action' => 'register', 'pending_years' => 2, 'registered_at' => null, 'expires_at' => null]);
        app(\App\Services\Registrars\DomainOperations::class)->purchaseNow($d);
        $d->refresh();
        $this->assertNotSame(now()->addYears(2)->toDateString(), $d->expires_at?->toDateString());
    }

    public function test_spaceship_registration_uses_our_nameservers(): void
    {
        Http::fake(fn () => Http::response(['contactId' => 'c1']));
        $c = User::factory()->billedIn()->create();
        Registrar::create(['module' => 'spaceship', 'name' => 'S', 'credentials' => ['api_key' => 'a', 'api_secret' => 'b'], 'is_active' => true, 'sandbox' => false, 'is_default' => true]);
        $d = $this->dom($c, ['status' => 'pending', 'pending_action' => 'register', 'pending_years' => 1, 'registered_at' => null, 'expires_at' => null]);
        app(\App\Services\Registrars\DomainOperations::class)->purchaseNow($d);
        $this->assertSame('active', $d->fresh()->status);
        $this->assertTrue(collect(Http::recorded())->contains(fn ($x) => str_contains(json_encode($x[0]->data()), 'ns1.ours.test')));
    }

    public function test_dynadot_registered_but_nameserver_error_is_not_a_failed_registration(): void
    {
        Http::fake(fn (Req $r) => str_contains($r->url(), 'command=set_ns')
            ? Http::response(['SetNsResponse' => ['ResponseCode' => '-1', 'Error' => 'nameserver not found']]) : Http::response(['RegisterResponse' => ['ResponseCode' => '0', 'Status' => 'success']]));
        $c = User::factory()->billedIn()->create();
        Registrar::create(['module' => 'dynadot', 'name' => 'D', 'credentials' => ['api_key' => 'a'], 'is_active' => true, 'sandbox' => false, 'is_default' => true]);
        $d = $this->dom($c, ['status' => 'pending', 'pending_action' => 'register', 'pending_years' => 1, 'registered_at' => null, 'expires_at' => null]);
        app(\App\Services\Registrars\DomainOperations::class)->purchaseNow($d);
        $this->assertSame('active', $d->fresh()->status);
    }
}
