<?php

namespace Tests\Feature\Admin;

use App\Mail\TicketReplied;
use App\Models\AuditLog;
use App\Models\DomainTld;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Registrar;
use App\Models\Server;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Pricing\PricingService;
use App\Services\Support\TicketService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

class AdminTest extends BillingTestCase
{
    private function staff(string $role = 'admin'): User
    {
        config(['admin.require_two_factor' => false]);

        return User::factory()->create(['role' => $role]);
    }

    public function test_clients_get_404_and_roles_are_enforced(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.dashboard'))->assertNotFound();
        $this->get(route('admin.pricing'))->assertNotFound();

        $support = $this->staff('support');
        $this->actingAs($support)->get(route('admin.tickets'))->assertOk();
        $this->get(route('admin.pricing'))->assertForbidden();
        $this->get(route('admin.invoices'))->assertForbidden();

        $billing = $this->staff('billing');
        $this->actingAs($billing)->get(route('admin.invoices'))->assertOk();
        $this->get(route('admin.settings'))->assertForbidden();
    }

    public function test_staff_must_use_two_factor_by_default(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        config(['admin.require_two_factor' => true]);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertRedirect(route('admin.security'));
    }

    public function test_staff_login_lands_on_admin(): void
    {
        config(['admin.require_two_factor' => false]);
        User::factory()->create(['email' => 'ops@example.in', 'password' => 'Password123', 'role' => 'billing']);
        $this->post(route('login.store'), ['email' => 'ops@example.in', 'password' => 'Password123'])->assertRedirect(route('admin.dashboard'));
    }

    public function test_every_admin_page_link_resolves_for_an_admin(): void
    {
        $admin = $this->staff();
        $client = User::factory()->billedIn()->create();
        $this->withPlanInCart($client);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        app(TicketService::class)->open($client, 'support', 'Help', 'Please help');
        Server::create(['name' => 'Web 1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root', 'credentials' => 'x']);

        $this->actingAs($admin);
        $queue = ['/admin'];
        $seen = [];
        while ($path = array_shift($queue)) {
            if (isset($seen[$path])) {
                continue;
            }
            $response = $this->get($path);
            $seen[$path] = $response->getStatusCode();
            $this->assertLessThan(400, $seen[$path], "Broken admin link: {$path}");
            if (! str_starts_with($path, '/admin')) {
                continue;
            }
            $response->assertSee('noindex', false);
            preg_match_all('/<a\s[^>]*href="([^"]+)"/i', $response->getContent(), $m);
            foreach ($m[1] as $href) {
                $href = html_entity_decode($href);
                $href = str_starts_with($href, url('/')) ? (substr($href, strlen(url('/'))) ?: '/') : $href;
                if (str_starts_with($href, '/admin') && ! str_contains($href, '#')) {
                    $queue[] = $href;
                }
            }
        }
        $this->assertGreaterThan(12, count($seen));
    }

    public function test_pricing_lists_only_sold_plans_and_old_plans_are_removed_unless_a_service_uses_them(): void
    {
        // Two plans from an old catalogue: one still on a client service, one unused.
        $old = fn (string $slug) => HostingPlan::create(['slug' => $slug, 'group' => 'reseller', 'name' => ucfirst($slug), 'is_active' => true, 'sort_order' => 1]);
        $used = $old('reseller-pro');
        $used->prices()->create(['currency_code' => 'INR', 'billing_cycle' => 'monthly', 'price' => 999, 'renewal_price' => 999]);
        $unused = $old('ssl-dv');
        $unused->prices()->create(['currency_code' => 'INR', 'billing_cycle' => 'annually', 'price' => 499, 'renewal_price' => 499]);
        Service::create(['user_id' => User::factory()->billedIn()->create()->id, 'plan_slug' => 'reseller-pro', 'group' => 'reseller', 'cycle' => 'monthly',
            'domain' => 'old-client.in', 'status' => 'active', 'activated_at' => now(), 'currency' => 'INR', 'recurring_amount' => 999]);

        $this->actingAs($this->staff())->get(route('admin.pricing'))->assertOk()
            ->assertSee('agent-maple')->assertSee('agency-starter')->assertDontSee('AI Hosting')
            ->assertDontSee('reseller-pro')->assertDontSee('ssl-dv')->assertSee('2 old plans no longer sold are hidden here');

        $sold = HostingPlan::whereIn('slug', ['shared-plus', 'agent-maple'])->count();
        (require database_path('migrations/2026_12_16_000004_remove_retired_plans.php'))->up();

        $this->assertNull(HostingPlan::where('slug', 'ssl-dv')->first());
        $this->assertSame(0, DB::table('hosting_plan_prices')->where('hosting_plan_id', $unused->id)->count());
        $this->assertFalse(HostingPlan::where('slug', 'reseller-pro')->sole()->is_active); // kept for its service, off sale
        $this->assertSame($sold, HostingPlan::whereIn('slug', ['shared-plus', 'agent-maple'])->count());
        $this->get(route('admin.pricing'))->assertSee('1 old plan no longer sold is hidden here');
    }

    public function test_pricing_grid_updates_plans_tlds_and_the_live_site(): void
    {
        $admin = $this->staff();
        $plan = HostingPlan::where('slug', 'shared-plus')->first();
        $tld = DomainTld::where('tld', 'in')->first();

        $this->actingAs($admin)->get(route('admin.pricing'))->assertOk()->assertSee('shared-plus')->assertSee(route('admin.pricing.plan', $plan), false);
        $this->get(route('admin.pricing.plan', $plan))->assertOk()->assertSee('name="prices[INR][monthly][price]" value="199"', false);
        $this->get(route('admin.pricing.domains'))->assertOk()->assertSee('.co.in');

        $this->post(route('admin.pricing.plans', 'shared'), ['plans' => [$plan->id => [
            'name' => 'Business Plus', 'tagline' => 'More sites', 'free_domain' => '.in', 'is_active' => '1', 'is_featured' => '1',
            'server_module' => 'cpanel', 'server_package' => 'ah_bizplus',
            'resources' => "cpu: 4 cores\nram: 6 GB DDR5",
            'prices' => ['INR' => ['annually' => ['price' => '79', 'renewal' => '159'], 'monthly' => ['price' => '89', 'renewal' => '']]],
        ]]])->assertRedirect();
        // The monthly price cannot be emptied: every longer term is worked out from it.
        $this->post(route('admin.pricing.plans', 'shared'), ['plans' => [$plan->id => ['name' => 'X', 'prices' => ['INR' => ['monthly' => ['price' => '']]]]]])->assertSessionHasErrors('prices');

        $plan->refresh();
        $this->assertSame('Business Plus', $plan->name);
        $this->assertSame('ah_bizplus', $plan->server_package);
        $this->assertSame(['cpu' => '4 cores', 'ram' => '6 GB DDR5'], $plan->resources);
        $this->assertEquals(89, (float) $plan->prices()->where(['currency_code' => 'INR', 'billing_cycle' => 'monthly'])->value('price'));
        $this->assertEquals(89.0, app(PricingService::class)->quote('shared-plus', 'annually', 'INR')['per_unit']);

        $this->post(route('admin.pricing.tlds'), ['tlds' => [$tld->id => ['is_active' => '1', 'prices' => ['INR' => ['register' => '449', 'renew' => '799', 'transfer' => '']]]]])->assertRedirect();
        $this->assertEquals(449.0, app(PricingService::class)->tldPrice('in', 'register', 'INR'));
        $this->assertEquals(449.0, app(PricingService::class)->tldPrice('in', 'transfer', 'INR'));

        $this->post(route('admin.pricing.tlds.add'), ['tld' => '.guru', 'category' => 'new'])->assertRedirect();
        $this->assertFalse(DomainTld::where('tld', 'guru')->first()->is_active);

        $this->get(route('hosting.shared'))->assertSee('Business Plus');
        $this->assertTrue(AuditLog::where('action', 'pricing.plans_updated')->exists());
    }

    public function test_server_and_registrar_credentials_are_encrypted_and_write_only(): void
    {
        $admin = $this->staff();
        $this->actingAs($admin)->post(route('admin.servers.store'), [
            'name' => 'Mumbai 1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root',
            'credentials' => 'SUPERSECRETTOKEN', 'is_active' => '1', 'verify_tls' => '1',
        ])->assertRedirect(route('admin.servers'));
        $server = Server::first();
        $this->assertSame('SUPERSECRETTOKEN', $server->credentials);
        $this->assertStringNotContainsString('SUPERSECRETTOKEN', DB::table('servers')->value('credentials'));

        $this->get(route('admin.servers.edit', $server))->assertOk()->assertDontSee('SUPERSECRETTOKEN');
        $this->put(route('admin.servers.update', $server), ['name' => 'Mumbai 1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root', 'credentials' => ''])->assertRedirect();
        $this->assertSame('SUPERSECRETTOKEN', $server->fresh()->credentials);

        $this->put(route('admin.registrars.update', 'namecheap'), [
            'credentials' => ['api_user' => 'ahuser', 'api_key' => 'NCSECRETKEY', 'username' => 'ahuser', 'client_ip' => '203.0.113.5'],
            'is_active' => '1', 'is_default' => '1', 'sandbox' => '1', 'tlds' => '.com, net',
        ])->assertRedirect();
        $registrar = Registrar::where('module', 'namecheap')->first();
        $this->assertSame('NCSECRETKEY', $registrar->credential('api_key'));
        $this->assertSame(['com', 'net'], $registrar->tlds);
        $this->assertStringNotContainsString('NCSECRETKEY', DB::table('registrars')->value('credentials'));
        $this->get(route('admin.registrars'))->assertOk()->assertDontSee('NCSECRETKEY')->assertSee('ahuser');

        $this->put(route('admin.registrars.update', 'namecheap'), ['credentials' => ['api_user' => 'ahuser', 'api_key' => '', 'username' => 'ahuser', 'client_ip' => '203.0.113.5'], 'is_active' => '1'])->assertRedirect();
        $this->assertSame('NCSECRETKEY', $registrar->fresh()->credential('api_key'));

        $log = AuditLog::where('action', 'server.created')->first();
        $this->assertStringNotContainsString('SUPERSECRETTOKEN', json_encode($log->meta));
    }

    public function test_settings_rebrand_and_validate_gstin(): void
    {
        $admin = $this->staff();
        $this->actingAs($admin)->put(route('admin.settings.update'), ['brand_name' => 'NimbusCloud', 'gstin' => '29AAAAA0000A1Z0'])
            ->assertSessionHasErrors('gstin');
        $this->put(route('admin.settings.update'), ['brand_name' => 'NimbusCloud', 'gstin' => '24AAPFU0939F1Z1', 'whatsapp' => '919876543210'])
            ->assertRedirect(route('admin.settings'));
        $this->get('/')->assertSee('NimbusCloud');
        $this->assertSame('24', config('billing.seller_state'));
    }

    public function test_staff_reply_emails_the_client_and_offline_payment_activates(): void
    {
        Mail::fake();
        $admin = $this->staff();
        $client = User::factory()->billedIn()->create();
        $ticket = app(TicketService::class)->open($client, 'support', 'Site down', 'Help');

        $this->actingAs($admin)->post(route('admin.tickets.reply', $ticket), ['body' => 'Fixed, please check.', 'status' => 'answered'])->assertRedirect();
        $this->assertSame('answered', $ticket->fresh()->status);
        $this->assertTrue($ticket->messages()->reorder()->latest('id')->first()->is_staff);
        Mail::assertSent(TicketReplied::class, fn ($m) => $m->hasTo($client->email));

        $this->withPlanInCart($client);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $invoice = Invoice::latest('id')->first();
        $this->actingAs($admin)->post(route('admin.invoices.paid', $invoice), ['method' => 'bank', 'reference' => 'UTR123456'])->assertRedirect();
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('pending', Service::first()->status); // hosting waits for its control panel account
        $this->assertSame('manual', $invoice->payments()->first()->gateway);

        $this->get(route('admin.invoices.show', $invoice))->assertOk()->assertSee('Invoice #'.$invoice->fresh()->number);
    }

    public function test_admin_user_command_creates_staff(): void
    {
        $this->artisan('admin:user', ['email' => 'Boss@Example.in', '--role' => 'admin'])->assertSuccessful();
        $this->assertSame('admin', User::where('email', 'boss@example.in')->value('role'));
        $this->artisan('admin:user', ['email' => 'boss@example.in', '--role' => 'nope'])->assertFailed();
    }
}
