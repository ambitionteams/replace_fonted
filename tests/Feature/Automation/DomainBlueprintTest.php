<?php

namespace Tests\Feature\Automation;

use App\Mail\DomainTeamAlert;
use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\DomainTld;
use App\Models\Invoice;
use App\Models\Registrar;
use App\Models\SiteSetting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Admin\StaffNotifications;
use App\Services\Brand\BrandService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Owner's domain rules (notes/BLUEPRINT.md section 3): 60-day EPP lock + request flow (rule 2), per-TLD auto-purchase
 * (rule 3), clients kept on our nameservers with a full zone editor (rule 4).
 */
class DomainBlueprintTest extends BillingTestCase
{
    private const TOKEN = '123456:TEST-bot-token';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'admin.require_two_factor' => false,
            'notify.telegram.token' => self::TOKEN,
            'notify.telegram.chat_ids' => '-100111',
            'notify.telegram.domain_chat_ids' => '-100222',
            'notify.domain_emails' => 'domains@example.com',
            'billing.nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in'],
        ]);
        Mail::fake();
    }

    private function namecheap(): Registrar
    {
        return Registrar::create([
            'module' => 'namecheap', 'name' => 'Namecheap', 'sandbox' => true, 'is_active' => true, 'is_default' => true,
            'credentials' => ['api_user' => 'ahuser', 'api_key' => 'NCKEY', 'username' => 'ahuser', 'client_ip' => '203.0.113.5'],
        ]);
    }

    private function domain(User $user, ?Registrar $registrar = null, array $attrs = []): Domain
    {
        return Domain::create($attrs + [
            'user_id' => $user->id, 'registrar_id' => $registrar?->id, 'name' => 'myshop.in', 'tld' => 'in', 'status' => 'active',
            'currency' => 'INR', 'recurring_amount' => 699, 'auto_renew' => true, 'registrar_lock' => true,
            'registered_at' => now(), 'expires_at' => now()->addYear()->startOfDay(),
        ]);
    }

    private function xml(string $inner = ''): string
    {
        return '<?xml version="1.0"?><ApiResponse Status="OK"><Errors/><CommandResponse>'.$inner.'</CommandResponse></ApiResponse>';
    }

    private function telegram(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (HttpRequest $r) => str_contains($r->url(), 'api.telegram.org'))->values()->all();
    }

    public function test_epp_code_is_locked_for_60_days_then_requested_from_the_domain_team_without_any_registrar_call(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true]), '*' => Http::response($this->xml())]);
        $user = User::factory()->billedIn()->create();
        $domain = $this->domain($user, $this->namecheap(), ['epp_code' => 'Xy7#secretEPP']);
        $this->actingAs($user);

        // Day 0 to 59: the button is shown but disabled with the date, and the server refuses the POST.
        $this->get(route('dashboard.domains.show', $domain))->assertOk()
            ->assertSee('aria-disabled="true"', false)->assertSee('Available from '.now()->addDays(60)->format('j M Y'))
            ->assertDontSee(route('dashboard.domains.epp', $domain), false)->assertDontSee('Xy7#secretEPP');
        $this->travel(59)->days();
        $this->post(route('dashboard.domains.epp', $domain))->assertRedirect()
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'available from'));
        $this->assertNull($domain->fresh()->epp_requested_at);
        $this->assertSame(0, Ticket::count());
        Http::assertNothingSent();

        // Day 60: a click records a request and a ticket, alerts the team, and never asks the registrar for the code.
        $this->travel(1)->days();
        $this->get(route('dashboard.domains.show', $domain))->assertOk()->assertSee(route('dashboard.domains.epp', $domain), false);
        $response = $this->post(route('dashboard.domains.epp', $domain));
        $ticket = Ticket::sole();
        $response->assertRedirect(route('dashboard.tickets.show', $ticket))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'reply in this ticket with the code'));
        $this->assertSame(['EPP code request for myshop.in', 'high', 'support'], [$ticket->subject, $ticket->priority, $ticket->department]);
        $this->assertStringNotContainsString('Xy7#secretEPP', $ticket->messages()->sole()->body);

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'namecheap'));
        $domain->refresh();
        $this->assertNotNull($domain->epp_requested_at);
        $this->assertSame([1, $ticket->id], [$domain->epp_request_count, $domain->epp_ticket_id]);
        $this->assertTrue(AuditLog::where('action', 'domain.epp_requested')->exists());

        $messages = $this->telegram();
        $this->assertCount(1, $messages);
        $this->assertSame('-100222', $messages[0]['chat_id']);
        $this->assertStringContainsString('requests the auth code for myshop.in', $messages[0]['text']);
        $this->assertStringNotContainsString('Xy7#secretEPP', $messages[0]['text']);
        Mail::assertQueued(DomainTeamAlert::class, fn (DomainTeamAlert $m) => $m->hasTo('domains@example.com')
            && str_contains($m->headline, 'requests the auth code for myshop.in'));

        // The client page shows the open request, no code; a second click goes to the same ticket, no new alerts.
        $this->get(route('dashboard.domains.show', $domain))->assertOk()->assertSee('Request sent on')->assertDontSee('Xy7#secretEPP');
        $this->post(route('dashboard.domains.epp', $domain))->assertRedirect(route('dashboard.tickets.show', $ticket));
        $this->assertSame(1, Ticket::count());
        $this->assertSame(1, $domain->fresh()->epp_request_count);
        $this->assertCount(1, $this->telegram());
        Mail::assertQueued(DomainTeamAlert::class, 1);

        // Staff bell for the domain team.
        $staff = User::factory()->create(['role' => 'billing']);
        $this->assertTrue(app(StaffNotifications::class)->for($staff)->contains(fn ($a) => str_contains($a['text'], 'waiting for an EPP code')));

        // Admin: open request listed; the code from the registrar is shown once in the response (Namecheap has none
        // over the API, so the error explains it); Mark sent closes the request and the ticket.
        $this->actingAs($staff)->get(route('admin.domains', ['epp' => 1]))->assertOk()
            ->assertSee('EPP code requested')->assertSee('Mark sent')->assertSee('Get EPP code from registrar');
        $this->post(route('admin.domains.epp', $domain))->assertSessionHas('error', fn ($m) => str_contains($m, 'emails the EPP code'));
        $this->post(route('admin.domains.action', $domain), ['action' => 'epp_sent'])->assertSessionHas('status');
        $domain->refresh();
        $this->assertNull($domain->epp_requested_at);
        $this->assertNotNull($domain->epp_sent_at);
        $this->assertSame('closed', $ticket->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'domain.epp_sent')->exists());
        $this->assertFalse(app(StaffNotifications::class)->for($staff)->contains(fn ($a) => str_contains($a['text'], 'EPP code')));
    }

    public function test_admin_gets_a_code_once_from_the_registrar_api(): void
    {
        $registrar = Registrar::create([
            'module' => 'connectreseller', 'name' => 'ConnectReseller', 'is_active' => true, 'is_default' => true,
            'credentials' => ['api_key' => 'CRKEY', 'client_id' => '42'],
        ]);
        $ok = fn ($data = null) => Http::response(['responseMsg' => ['statusCode' => 200, 'message' => 'Success'], 'responseData' => $data]);
        Http::fake([
            '*/ESHOP/ViewDomain*' => $ok(['domainNameId' => 777, 'websiteId' => 555]),
            '*/ESHOP/ViewEPPCode*' => $ok('EPP-123'),
            '*' => $ok(),
        ]);
        $domain = $this->domain(User::factory()->billedIn()->create(), $registrar, ['registered_at' => now()->subDays(90)]);

        $staff = User::factory()->create(['role' => 'billing']);
        $response = $this->actingAs($staff)->post(route('admin.domains.epp', $domain));
        $response->assertOk()->assertSee('EPP-123')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertFalse(AuditLog::where('meta', 'like', '%EPP-123%')->exists());
        $this->get(route('admin.domains'))->assertDontSee('EPP-123');

        // The support role cannot fetch codes.
        $this->actingAs(User::factory()->create(['role' => 'support']))->post(route('admin.domains.epp', $domain))->assertForbidden();
    }

    /** Staff press Accept on the paid order (owner 2026-12-30: a domain is never bought before that). */
    private function acceptOrder(Domain $domain): Domain
    {
        Http::assertNotSent(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.create');
        $client = auth()->user();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.orders.status', $domain->order_id), ['action' => 'accept'])->assertSessionHas('status');
        $this->actingAs($client);

        return $domain->refresh();
    }

    private function buyDomain(User $user): Domain
    {
        $this->actingAs($user)->post(route('cart.add'), ['type' => 'domain', 'domain' => 'myshop.in', 'action' => 'register']);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertSessionHasNoErrors();
        $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);

        return Domain::sole();
    }

    public function test_auto_purchase_on_registers_through_the_api_when_the_order_is_accepted(): void
    {
        $registrar = $this->namecheap();
        DomainTld::where('tld', 'in')->update(['auto_purchase' => true]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true]),
            'api.sandbox.namecheap.com/*' => Http::response($this->xml('<DomainCreateResult Domain="myshop.in" Registered="true"/>')),
            '*' => Http::response('', 404)]);

        $domain = $this->acceptOrder($this->buyDomain(User::factory()->billedIn('29')->create()));

        Http::assertSent(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.create' && $r['DomainName'] === 'myshop.in'
            && $r['Nameservers'] === 'ns1.ambitionhost.in,ns2.ambitionhost.in' && (int) $r['Years'] === 1);
        $this->assertSame(['active', $registrar->id, null], [$domain->status, $domain->registrar_id, $domain->pending_action]);
        $this->assertTrue($domain->expires_at->isSameDay(now()->addYear()));
        $this->assertTrue(AuditLog::where('action', 'domain.auto_purchased')->exists());

        // Renewal of an auto-purchase TLD also goes through the API.
        $expires = $domain->expires_at;
        $this->post(route('dashboard.domains.renew', $domain), ['years' => 2]);
        $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);
        Http::assertSent(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.renew' && (int) $r['Years'] === 2);
        $domain->refresh();
        $this->assertNull($domain->pending_action);
        $this->assertTrue($domain->expires_at->eq($expires->copy()->addYears(2)));
        $this->assertTrue(AuditLog::where('action', 'domain.auto_renewed')->exists());
    }

    public function test_auto_purchase_off_keeps_the_manual_flow(): void
    {
        $this->namecheap();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true]), 'api.sandbox.namecheap.com/*' => Http::response($this->xml()), '*' => Http::response('', 404)]);

        $domain = $this->buyDomain(User::factory()->billedIn('29')->create());

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'namecheap'));
        $this->assertSame(['pending', 'register'], [$domain->status, $domain->pending_action]);
    }

    public function test_auto_purchase_api_failure_falls_back_to_staff(): void
    {
        $this->namecheap();
        DomainTld::where('tld', 'in')->update(['auto_purchase' => true]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true]),
            'api.sandbox.namecheap.com/*' => Http::response('<?xml version="1.0"?><ApiResponse Status="ERROR"><Errors><Error Number="2033409">Insufficient funds</Error></Errors></ApiResponse>'),
            '*' => Http::response('', 404)]);

        $domain = $this->acceptOrder($this->buyDomain(User::factory()->billedIn('29')->create()));

        Http::assertSent(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.create');
        $this->assertSame(['pending', 'register'], [$domain->status, $domain->pending_action]);
        $this->assertStringContainsString('Insufficient funds', $domain->sync_error);
        $this->assertStringContainsString('Automatic registration', $domain->manual_task);
        $this->assertTrue(AuditLog::where('action', 'domain.auto_purchase_failed')->exists());
        Mail::assertQueued(DomainTeamAlert::class, fn (DomainTeamAlert $m) => str_contains($m->headline, 'Automatic registration failed for myshop.in'));
        $this->assertTrue(collect($this->telegram())->contains(fn ($r) => str_contains($r['text'], 'Automatic registration failed')));

        // Staff can still finish it by hand.
        $this->actingAs(User::factory()->create(['role' => 'billing']))->get(route('admin.domains'))->assertOk()->assertSee('Mark active');
    }

    public function test_transfers_stay_manual_even_with_auto_purchase(): void
    {
        $this->namecheap();
        DomainTld::where('tld', 'in')->update(['auto_purchase' => true]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true]), 'api.sandbox.namecheap.com/*' => Http::response($this->xml()), '*' => Http::response('', 404)]);

        $this->actingAs(User::factory()->billedIn('29')->create())
            ->post(route('cart.add'), ['type' => 'domain', 'domain' => 'mybrand.in', 'action' => 'transfer', 'epp_code' => 'Ab3#xYz9!']);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertSessionHasNoErrors();
        $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'namecheap'));
        $this->assertSame('transfer', Domain::sole()->pending_action);
    }

    public function test_admin_toggles_auto_purchase_per_tld(): void
    {
        // Owner 2026-12-14: the switch moved from Pricing to Registrars > How each extension is bought.
        $tld = DomainTld::where('tld', 'in')->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.pricing.domains'))->assertOk()->assertSee(route('admin.registrars').'#buying', false)
            ->assertDontSee('name="tlds['.$tld->id.'][auto_purchase]"', false);

        $this->post(route('admin.registrars.buying'), ['tlds' => [$tld->id => ['mode' => 'auto']]])->assertRedirect();
        $this->assertTrue($tld->fresh()->auto_purchase);
        $this->post(route('admin.registrars.buying'), ['tlds' => [$tld->id => ['mode' => 'manual']]]);
        $this->assertFalse($tld->fresh()->auto_purchase);

        // Staff without registrars.manage cannot change it.
        $this->actingAs(User::factory()->create(['role' => 'support']))->post(route('admin.registrars.buying'), ['tlds' => [$tld->id => ['mode' => 'auto']]])->assertForbidden();
    }

    public function test_clients_keep_our_nameservers_unless_an_admin_allows_changes(): void
    {
        Http::fake();
        $user = User::factory()->billedIn()->create();
        $domain = $this->domain($user, null, ['nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']]);

        // Default (owner 2026-12-19): the client may always ask; an unmapped domain keeps its nameservers and the
        // request waits as Pending for the domain team (manual task), with no registrar call.
        $this->actingAs($user)->get(route('dashboard.domains.show', $domain))->assertOk()
            ->assertSee('ns1.ambitionhost.in')->assertSee('Change nameservers')->assertSee('Check live')
            ->assertDontSee('Registrar lock')->assertDontSee('How renewal works');
        $this->put(route('dashboard.domains.nameservers', $domain), ['ns' => ['ns1.cloudflare.com', 'ns2.cloudflare.com', 'ns3.cloudflare.com', 'ns4.cloudflare.com']])
            ->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, 'Pending'));
        $this->assertSame(['ns1.ambitionhost.in', 'ns2.ambitionhost.in'], $domain->fresh()->nameservers);
        $this->assertSame(['ns1.cloudflare.com', 'ns2.cloudflare.com', 'ns3.cloudflare.com', 'ns4.cloudflare.com'], $domain->fresh()->ns_requested);
        $this->assertStringContainsString('Client asked: set nameservers to ns1.cloudflare.com', $domain->fresh()->manual_task);
        $this->get(route('dashboard.domains.show', $domain))->assertSee('data-ns-pending', false)->assertSee('ns4.cloudflare.com');
        // Once public DNS shows them, Check live closes the request.
        app(\App\Services\Dns\NsLookup::class)->answer = ['ns1.cloudflare.com', 'ns2.cloudflare.com', 'ns3.cloudflare.com', 'ns4.cloudflare.com'];
        $this->get(route('dashboard.domains.show', [$domain, 'check' => 1]))->assertOk()->assertDontSee('data-ns-pending', false);
        $this->assertNull($domain->fresh()->ns_requested);
        $this->assertNull($domain->fresh()->manual_task);
        $this->assertSame(['ns1.cloudflare.com', 'ns2.cloudflare.com', 'ns3.cloudflare.com', 'ns4.cloudflare.com'], $domain->fresh()->nameservers);
        $domain->forceFill(['nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']])->save();

        // The zone editor still works for the client: add, edit and delete A, AAAA, CNAME, MX, TXT, SRV and CAA.
        $records = [
            ['type' => 'A', 'name' => 'www', 'content' => '203.0.113.10', 'ttl' => 3600],
            ['type' => 'AAAA', 'name' => 'v6', 'content' => '2001:db8::1', 'ttl' => 3600],
            ['type' => 'CNAME', 'name' => 'shop', 'content' => 'myshop.in', 'ttl' => 3600],
            ['type' => 'MX', 'name' => '@', 'content' => 'mail.myshop.in', 'ttl' => 3600, 'priority' => 10],
            ['type' => 'TXT', 'name' => '@', 'content' => 'v=spf1 a mx ~all', 'ttl' => 3600],
            ['type' => 'SRV', 'name' => '_sip._tcp', 'content' => '5 5060 sip.myshop.in', 'ttl' => 3600, 'priority' => 10],
            ['type' => 'CAA', 'name' => '@', 'content' => '0 issue "letsencrypt.org"', 'ttl' => 3600],
        ];
        $this->nameserversAreOurs($domain);
        foreach ($records as $record) {
            $this->post(route('dashboard.domains.dns.store', $domain), $record)->assertSessionHasNoErrors()->assertSessionHas('status');
        }
        $this->assertSame(7, $domain->dnsRecords()->count());
        $a = $domain->dnsRecords()->where('type', 'A')->sole();
        $this->put(route('dashboard.domains.dns.update', [$domain, $a]), ['type' => 'A', 'name' => 'www', 'content' => '203.0.113.20', 'ttl' => 600])->assertSessionHas('status');
        $this->assertSame('203.0.113.20', $a->fresh()->content);
        $this->delete(route('dashboard.domains.dns.destroy', [$domain, $a]))->assertSessionHas('status');
        $this->assertSame(6, $domain->dnsRecords()->count());
        $this->get(route('dashboard.domains.show', $domain))->assertOk()->assertSee('sip.myshop.in')->assertSee('letsencrypt.org');

        // Admin switches it on at DNS providers: the client form comes back and the change goes through.
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.dns.providers'))->assertOk()->assertSee('Clients can change nameservers');
        $this->put(route('admin.dns.providers.policy'), ['clients_can_change_nameservers' => '1'])->assertRedirect();
        $this->assertSame('1', SiteSetting::find('clients_can_change_nameservers')?->value ?? SiteSetting::where('key', 'clients_can_change_nameservers')->value('value'));

        $this->actingAs($user)->get(route('dashboard.domains.show', $domain))->assertOk()->assertSee('Change nameservers');
        $this->put(route('dashboard.domains.nameservers', $domain), ['ns' => ['ns1.cloudflare.com', 'ns2.cloudflare.com', '', '']])->assertSessionHas('status');
        $this->assertSame(['ns1.cloudflare.com', 'ns2.cloudflare.com'], $domain->fresh()->nameservers);

        // Off again; staff can still set nameservers from the admin domain list.
        $this->actingAs($admin)->put(route('admin.dns.providers.policy'), ['clients_can_change_nameservers' => '0']);
        app(BrandService::class)->flush();
        $this->actingAs($user)->put(route('dashboard.domains.nameservers', $domain), ['ns' => ['ns1.other.com', 'ns2.other.com', '', '']])->assertSessionHas('status', fn ($m) => str_contains($m, 'Pending'));
        $this->assertSame(['ns1.other.com', 'ns2.other.com'], $domain->fresh()->ns_requested);
        $this->actingAs($admin)->post(route('admin.domains.action', $domain), ['action' => 'nameservers', 'ns' => 'ns1.ambitionhost.in, ns2.ambitionhost.in'])->assertSessionHas('warning'); // no registrar account: a task, not "done"
        $this->assertSame(['ns1.ambitionhost.in', 'ns2.ambitionhost.in'], $domain->fresh()->nameservers);
        $this->post(route('admin.domains.action', $domain), ['action' => 'nameservers', 'ns' => 'only-one.com'])->assertSessionHas('error');
    }
}
