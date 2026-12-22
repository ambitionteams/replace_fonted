<?php

namespace Tests\Feature\Billing;

use App\Mail\TicketUpdated;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Mail;

class ClientAreaTest extends BillingTestCase
{
    private function activeService(User $user, string $slug = 'shared-starter', string $cycle = 'annually', ?\DateTimeInterface $due = null): Service
    {
        return Service::create([
            'user_id' => $user->id, 'plan_slug' => $slug, 'group' => app(PricingService::class)->plan($slug)['group'], 'cycle' => $cycle,
            'domain' => 'myshop.in', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => app(PricingService::class)->quote($slug, $cycle, 'INR')['renewal'],
            'activated_at' => now()->subMonths(6), 'next_due_at' => $due ?? now()->addMonths(6),
        ]);
    }

    private function activeDomain(User $user, array $attrs = []): Domain
    {
        return Domain::create($attrs + [
            'user_id' => $user->id, 'name' => 'myshop.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => 799, 'auto_renew' => true, 'nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in'],
            'registered_at' => now()->subYear(), 'expires_at' => now()->addDays(20),
        ]);
    }

    public function test_every_client_area_link_resolves(): void
    {
        $user = User::factory()->billedIn()->create();
        $service = $this->activeService($user);
        $this->activeDomain($user);
        app(BillingService::class)->renewService($service);
        $this->actingAs($user)->post(route('dashboard.tickets.store'), ['department' => 'support', 'priority' => 'normal', 'subject' => 'Help', 'body' => 'Site is slow']);

        $queue = ['/dashboard'];
        $seen = [];
        while ($path = array_shift($queue)) {
            if (isset($seen[$path])) {
                continue;
            }
            $response = $this->get($path);
            $seen[$path] = $response->getStatusCode();
            $this->assertLessThan(400, $seen[$path], "Broken link: {$path}");
            if (! str_starts_with($path, '/dashboard') || $response->isRedirect()) {
                continue; // public pages are covered by RouteAuditTest
            }
            if (! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
                $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'), "Download without noindex: {$path}");
                continue; // a download (zone file, invoice PDF)
            }
            $response->assertSee('noindex', false);
            preg_match_all('/<a\s[^>]*href="([^"]+)"/i', $response->getContent(), $m);
            foreach ($m[1] as $href) {
                $href = html_entity_decode($href);
                $href = str_starts_with($href, url('/')) ? (substr($href, strlen(url('/'))) ?: '/') : $href;
                if (str_starts_with($href, '/') && ! str_starts_with($href, '//') && ! str_starts_with($href, '/currency/')) {
                    $queue[] = strtok($href, '#');
                }
            }
        }

        foreach (['/dashboard/services', '/dashboard/domains', '/dashboard/invoices', '/dashboard/tickets', '/dashboard/tickets/new', '/dashboard/account'] as $page) {
            $this->assertArrayHasKey($page, $seen);
        }
    }

    public function test_records_of_another_account_answer_404(): void
    {
        $owner = User::factory()->billedIn()->create();
        $service = $this->activeService($owner);
        $domain = $this->activeDomain($owner);
        $invoice = app(BillingService::class)->renewService($service);
        $ticket = Ticket::create(['user_id' => $owner->id, 'number' => '123456', 'department' => 'support', 'subject' => 'x', 'status' => 'open']);

        $this->actingAs(User::factory()->billedIn()->create());
        $this->get(route('dashboard.services.show', $service))->assertNotFound();
        $this->get(route('dashboard.domains.show', $domain))->assertNotFound();
        $this->get(route('dashboard.invoices.show', $invoice))->assertNotFound();
        $this->get(route('dashboard.tickets.show', $ticket))->assertNotFound();
        $this->post(route('dashboard.services.renew', $service))->assertNotFound();
        $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success'])->assertNotFound();
        $this->assertSame('unpaid', $invoice->fresh()->status);
    }

    public function test_one_click_renewal_extends_the_service_by_its_cycle(): void
    {
        $user = User::factory()->billedIn()->create();
        $due = now()->addDays(10)->startOfSecond();
        $service = $this->activeService($user, due: $due);

        $this->actingAs($user)->get(route('dashboard.services.show', $service))->assertOk()->assertSee('Renew for 12 months')->assertSee('Storage');
        $this->post(route('dashboard.services.renew', $service))->assertRedirect();
        $this->post(route('dashboard.services.renew', $service)); // reuses the open invoice

        $invoice = Invoice::sole();
        $this->assertSame('renew_service', $invoice->items->sole()->kind);
        $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);

        $this->assertTrue($service->fresh()->next_due_at->eq($due->copy()->addYear()));
    }

    public function test_upgrade_is_prorated_and_switches_the_plan_when_paid(): void
    {
        $user = User::factory()->billedIn()->create();
        $pricing = app(PricingService::class);
        $service = $this->activeService($user, 'shared-starter', 'annually', now()->addMonths(6));
        $options = app(BillingService::class)->upgradeOptions($service);

        $this->assertArrayHasKey('shared-plus', $options);
        $diff = $pricing->quote('shared-plus', 'annually', 'INR')['renewal'] - $pricing->quote('shared-starter', 'annually', 'INR')['renewal'];
        $this->assertEqualsWithDelta($diff / 2, $options['shared-plus']['charge'], $diff * 0.02); // about half the term left

        $this->actingAs($user)->post(route('dashboard.services.upgrade', $service), ['plan' => 'shared-plus'])->assertRedirect();
        $invoice = Invoice::sole();
        $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);

        $this->assertSame('shared-plus', $service->fresh()->plan_slug);
        $this->post(route('dashboard.services.upgrade', $service), ['plan' => 'vps-dev-usa-spark'])->assertSessionHas('error'); // other group
    }

    public function test_an_old_upgrade_invoice_cannot_buy_the_bigger_plan_for_a_new_term(): void
    {
        // Audit 2026-12-22: an upgrade prorated to the last minutes of a term, paid after the renewal, gave a whole year.
        $user = User::factory()->billedIn()->create();
        $billing = app(BillingService::class);
        $service = $this->activeService($user, 'shared-starter', 'annually', now()->addMinutes(30));

        $upgrade = $billing->upgradeService($service, 'shared-plus');
        $this->assertNotNull($upgrade);
        $this->assertSame('term_end', array_key_last($upgrade->items->sole()->meta));

        // The renewal is raised: the unpaid upgrade is cancelled, and no new upgrade until the renewal is paid.
        $renewal = $billing->renewService($service->fresh());
        $this->assertSame('cancelled', $upgrade->fresh()->status);
        $this->assertNull($billing->upgradeService($service->fresh(), 'shared-plus'));
        $this->actingAs($user)->post(route('dashboard.services.upgrade', $service), ['plan' => 'shared-plus'])->assertSessionHas('error');

        // Even an upgrade invoice paid after the term moved on does not change the plan.
        $this->post(route('invoices.test.complete', $renewal), ['outcome' => 'success']);
        $service->refresh();
        $this->assertSame('shared-starter', $service->plan_slug);
        $service->forceFill(['next_due_at' => now()->addMinutes(30)])->save(); // back to the old term to raise an upgrade
        $stale = $billing->upgradeService($service, 'shared-plus');
        $service->forceFill(['next_due_at' => now()->addMinutes(30)->addYear()])->save(); // the term moved on (e.g. staff renewed it)
        $this->post(route('invoices.test.complete', $stale), ['outcome' => 'success']);
        $this->assertSame('shared-starter', $service->fresh()->plan_slug);
        $this->assertTrue(\App\Models\AuditLog::where('action', 'service.upgrade_stale')->exists());
    }
    public function test_domain_manager_nameservers_auto_renew_epp_and_renewal(): void
    {
        $user = User::factory()->billedIn()->create();
        $domain = $this->activeDomain($user, ['epp_code' => 'Xy7#secretEPP']);
        $this->actingAs($user);

        $this->get(route('dashboard.domains.show', $domain))->assertOk()->assertSee('Get EPP code')->assertDontSee('Xy7#secretEPP');
        $this->assertStringNotContainsString('secretEPP', $domain->fresh()->toJson());
        // Owner rule 2: the code is never shown to the client, even one on file; the domain team replies in a ticket.
        $this->post(route('dashboard.domains.epp', $domain))->assertRedirect();
        $this->followingRedirects()->get(route('dashboard.domains.show', $domain))->assertDontSee('Xy7#secretEPP')->assertSee('Request sent on');

        config(['registrars.clients_can_change_nameservers' => true]); // owner rule 4: off by default

        $this->put(route('dashboard.domains.nameservers', $domain), ['ns' => ['NS1.Cloudflare.com', 'bad host', '', '']])->assertSessionHasErrors('ns.1');
        $this->put(route('dashboard.domains.nameservers', $domain), ['ns' => ['NS1.Cloudflare.com', 'ns2.cloudflare.com', '', '']])->assertSessionHas('status');
        $this->assertSame(['ns1.cloudflare.com', 'ns2.cloudflare.com'], $domain->fresh()->nameservers);


        $this->post(route('dashboard.domains.renew', $domain), ['years' => 2]);
        $invoice = Invoice::sole();
        // WHMCS rule: the domain's own recurring amount (799 a year here) is billed, not the catalogue renew price.
        $this->assertEquals(2 * 799.0, (float) $invoice->subtotal);
        $expires = $domain->fresh()->expires_at;
        $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);
        // Renewals are manual: paid, waiting for staff, expiry moves only on "Mark renewed".
        $this->assertTrue($domain->fresh()->expires_at->eq($expires));
        $this->assertSame(['renew', 2], [$domain->fresh()->pending_action, $domain->fresh()->pending_years]);
        app(\App\Services\Registrars\DomainOperations::class)->markRenewed($domain->fresh());
        $this->assertTrue($domain->fresh()->expires_at->eq($expires->copy()->addYears(2)));
    }

    public function test_epp_code_request_opens_a_ticket(): void
    {
        Mail::fake();
        $user = User::factory()->billedIn()->create();
        $domain = $this->activeDomain($user);

        $this->actingAs($user)->post(route('dashboard.domains.epp', $domain))->assertRedirect();
        $this->assertSame('EPP code request for myshop.in', Ticket::sole()->subject);
    }

    public function test_support_ticket_thread(): void
    {
        Mail::fake();
        $user = User::factory()->billedIn()->create();
        $service = $this->activeService($user);
        $this->actingAs($user);

        $this->get(route('dashboard.tickets.create', ['service' => $service->id]))->assertOk()->assertSee('Technical support');
        $this->post(route('dashboard.tickets.store'), ['department' => 'support', 'priority' => 'high', 'subject' => 'Site down', 'body' => 'Error 500', 'service_id' => $service->id])
            ->assertRedirect();
        $ticket = Ticket::sole();
        $this->assertSame(['open', $service->id], [$ticket->status, $ticket->service_id]);

        $this->post(route('dashboard.tickets.reply', $ticket), ['body' => 'Still down'])->assertRedirect();
        $this->get(route('dashboard.tickets.show', $ticket))->assertOk()->assertSee('Error 500')->assertSee('Still down')->assertSee('Awaiting our reply');

        $this->post(route('dashboard.tickets.close', $ticket));
        $this->assertSame('closed', $ticket->fresh()->status);
        $this->post(route('dashboard.tickets.reply', $ticket), ['body' => 'Back again']);
        $this->assertSame('customer_reply', $ticket->fresh()->status);

        Mail::assertSent(TicketUpdated::class, 3);
        $other = User::factory()->create();
        $this->post(route('dashboard.tickets.store'), ['department' => 'support', 'priority' => 'normal', 'subject' => 'x', 'body' => 'y',
            'service_id' => $this->activeService($other)->id])->assertSessionHasErrors('service_id');
    }

    public function test_account_details_and_password(): void
    {
        $user = User::factory()->billedIn()->create();
        $this->actingAs($user)->get(route('dashboard.account'))->assertOk()->assertSee('Maharashtra');

        $this->put(route('dashboard.account.update'), [
            'email' => $user->email, 'name' => 'New Name', 'phone' => '+91 90000 00000', 'address_line1' => '1 Park St',
            'city' => 'Kolkata', 'country' => 'IN', 'state' => '19', 'postcode' => '700016',
        ])->assertSessionHas('status');
        $this->assertSame(['New Name', '19'], [$user->fresh()->name, $user->fresh()->state]);

        $this->put(route('dashboard.account.password'), ['current_password' => 'wrong', 'password' => 'abcdefgh12', 'password_confirmation' => 'abcdefgh12'])
            ->assertSessionHasErrorsIn('password', 'current_password');
    }
}
