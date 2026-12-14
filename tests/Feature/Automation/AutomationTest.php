<?php

namespace Tests\Feature\Automation;

use App\Models\AuditLog;
use App\Models\CronRun;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Registrar;
use App\Models\Server;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Pricing\PricingService;
use App\Services\Provisioning\Provisioner;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Billing\BillingTestCase;

/** Provisioning on payment, registrar actions, SSO, DNS, downgrades, attachments and the billing crons. */
class AutomationTest extends BillingTestCase
{
    private function whm(): Server
    {
        HostingPlan::where('slug', 'shared-plus')->update(['server_module' => 'cpanel', 'server_package' => 'ah_business']);
        HostingPlan::where('slug', 'shared-starter')->update(['server_module' => 'cpanel', 'server_package' => 'ah_starter']);

        return Server::create([
            'name' => 'Mumbai 1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root',
            'credentials' => 'WHMTOKEN123', 'is_active' => true,
        ]);
    }

    private function namecheap(): Registrar
    {
        return Registrar::create([
            'module' => 'namecheap', 'name' => 'Namecheap', 'sandbox' => true, 'is_active' => true, 'is_default' => true,
            'credentials' => ['api_user' => 'ahuser', 'api_key' => 'NCKEY', 'username' => 'ahuser', 'client_ip' => '203.0.113.5'],
        ]);
    }

    private function ok(): string
    {
        return '<?xml version="1.0"?><ApiResponse Status="OK"><Errors/><CommandResponse/></ApiResponse>';
    }

    private function service(User $user, array $attrs = []): Service
    {
        $pricing = app(PricingService::class);

        return Service::create($attrs + [
            'user_id' => $user->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'myshop.in', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => $pricing->quote('shared-plus', 'annually', 'INR')['renewal'],
            'activated_at' => now()->subMonths(11), 'next_due_at' => now()->addDays(10),
        ]);
    }

    public function test_paid_order_creates_the_cpanel_account_and_queues_the_domain_for_staff(): void
    {
        $this->whm();
        $this->namecheap();
        Http::fake([
            'web1.example.net:2087/json-api/createacct*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => []]),
            'api.sandbox.namecheap.com/*' => Http::response($this->ok()),
            '*' => Http::response('', 404),
        ]);

        $user = User::factory()->billedIn('29')->create();
        $this->withPlanInCart($user);
        $this->post(route('cart.add'), ['type' => 'domain', 'domain' => 'myshop.in', 'action' => 'register']);
        $planLine = collect(session('cart.items'))->search(fn ($item) => ($item['type'] ?? null) === 'plan');
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$planLine => 'myshop.in']])->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->first();
        $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);

        $service = Service::first();
        $this->assertSame('active', $service->status);
        $this->assertSame('myshop', $service->username);
        $this->assertNotNull($service->server_id);
        $this->assertNull($service->provisioning_error);
        $this->assertNotSame($service->password, $service->getRawOriginal('password')); // encrypted at rest

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'createacct') && $r['plan'] === 'ah_business'
            && $r->header('Authorization')[0] === 'whm root:WHMTOKEN123');
        // Buying a domain is manual: no registrar call, the domain waits for staff (RegistrarPolicyTest).
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'namecheap'));
        $this->assertSame('pending', Domain::first()->status);
        $this->assertSame('register', Domain::first()->pending_action);
        $this->assertTrue(AuditLog::where('action', 'service.provisioned')->exists());
    }

    public function test_provisioning_failure_is_recorded_not_shown(): void
    {
        $this->whm();
        Http::fake(['*' => Http::response(['metadata' => ['result' => 0, 'reason' => 'Package does not exist']])]);
        $service = $this->service(User::factory()->billedIn()->create(), ['status' => 'pending']);

        $this->assertFalse(app(Provisioner::class)->create($service));
        $this->assertStringContainsString('Package does not exist', $service->fresh()->provisioning_error);
    }

    public function test_single_sign_on_redirects_to_a_one_time_cpanel_url(): void
    {
        $server = $this->whm();
        $user = User::factory()->billedIn()->create();
        $service = $this->service($user, ['server_id' => $server->id, 'username' => 'myshop']);
        Http::fake(['*create_user_session*' => Http::response(['metadata' => ['result' => 1], 'data' => ['url' => 'https://web1.example.net:2083/cpsess123/login/?session=x']])]);

        $this->actingAs($user)->get(route('dashboard.services.show', $service))->assertSee('Log in to control panel');
        $this->post(route('dashboard.services.sso', $service))->assertRedirect('https://web1.example.net:2083/cpsess123/login/?session=x');
        $this->post(route('dashboard.services.sso', $service), ['target' => 'webmail'])->assertRedirect('https://web1.example.net:2083/cpsess123/login/?session=x');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'create_user_session') && str_contains($r->url(), 'service=webmaild'));
        $this->get(route('dashboard'))->assertSee('Login to cPanel')->assertSee('Login to Webmail');

        $other = User::factory()->create();
        $this->actingAs($other)->post(route('dashboard.services.sso', $service))->assertNotFound();
    }

    public function test_domain_lock_nameservers_and_dns_reach_the_registrar(): void
    {
        $registrar = $this->namecheap();
        Http::fake(['*' => Http::response($this->ok())]);
        $user = User::factory()->billedIn()->create();
        $domain = Domain::create([
            'user_id' => $user->id, 'registrar_id' => $registrar->id, 'name' => 'myshop.co.in', 'tld' => 'co.in', 'status' => 'active',
            'currency' => 'INR', 'recurring_amount' => 599, 'registrar_lock' => true, 'expires_at' => now()->addYear(),
        ]);

        $this->actingAs($user)->put(route('dashboard.domains.lock', $domain), ['registrar_lock' => '0'])->assertSessionHas('status');
        $this->assertFalse($domain->fresh()->registrar_lock);
        Http::assertSent(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.setRegistrarLock' && $r['LockAction'] === 'UNLOCK');

        config(['registrars.clients_can_change_nameservers' => true]); // owner rule 4: off by default
        $this->put(route('dashboard.domains.nameservers', $domain), ['ns' => ['ns1.cloudflare.com', 'ns2.cloudflare.com', '', '']])->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.dns.setCustom' && $r['SLD'] === 'myshop' && $r['TLD'] === 'co.in');

        $this->nameserversAreOurs($domain);
        $this->post(route('dashboard.domains.dns.store', $domain), ['type' => 'A', 'name' => 'www', 'content' => '999.1.1.1', 'ttl' => 3600])->assertSessionHasErrors('content', null, 'dns');
        $this->post(route('dashboard.domains.dns.store', $domain), ['type' => 'A', 'name' => 'www', 'content' => '203.0.113.10', 'ttl' => 3600])->assertSessionHas('status');
        $this->post(route('dashboard.domains.dns.store', $domain), ['type' => 'MX', 'name' => '@', 'content' => 'mail.myshop.co.in', 'ttl' => 3600, 'priority' => 10])->assertSessionHas('status');
        $this->assertSame(2, $domain->dnsRecords()->count());
        Http::assertSent(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.dns.setHosts' && ($r['RecordType2'] ?? null) === 'MX');

        $record = $domain->dnsRecords()->first();
        $this->get(route('dashboard.domains.show', $domain))->assertOk()->assertSee('203.0.113.10');
        $this->delete(route('dashboard.domains.dns.destroy', [$domain, $record]))->assertSessionHas('status');
        $this->assertSame(1, $domain->dnsRecords()->count());

        // Owner rule 2: clients never get the EPP code from the API; within 60 days of purchase the request is refused.
        $this->post(route('dashboard.domains.epp', $domain))->assertSessionHas('error', fn ($m) => str_contains($m, 'available from'));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains((string) ($r['Command'] ?? ''), 'epp'));

        // Another client's domain is a 404.
        $this->actingAs(User::factory()->create())->put(route('dashboard.domains.lock', $domain), ['registrar_lock' => '1'])->assertNotFound();
    }

    public function test_registrar_error_keeps_local_state_and_alerts_staff(): void
    {
        $registrar = $this->namecheap();
        Http::fake(['*' => Http::response('<?xml version="1.0"?><ApiResponse Status="ERROR"><Errors><Error Number="2019166">Domain not found</Error></Errors></ApiResponse>')]);
        $user = User::factory()->billedIn()->create();
        $domain = Domain::create(['user_id' => $user->id, 'registrar_id' => $registrar->id, 'name' => 'gone.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 699, 'registrar_lock' => true]);

        $this->actingAs($user)->put(route('dashboard.domains.lock', $domain), ['registrar_lock' => '0'])->assertSessionHas('error');
        $this->assertTrue($domain->fresh()->registrar_lock);
        $this->assertStringContainsString('Domain not found', $domain->fresh()->sync_error);
    }

    public function test_downgrade_is_scheduled_and_applied_at_renewal(): void
    {
        $server = $this->whm();
        Http::fake(['*' => Http::response(['metadata' => ['result' => 1], 'data' => []])]);
        $user = User::factory()->billedIn()->create();
        $service = $this->service($user, ['server_id' => $server->id, 'username' => 'myshop']);
        $pricing = app(PricingService::class);

        $this->actingAs($user)->get(route('dashboard.services.show', $service))->assertSee('Downgrade');
        $this->post(route('dashboard.services.downgrade', $service), ['plan' => 'shared-pro'])->assertSessionHas('error');
        $this->post(route('dashboard.services.downgrade', $service), ['plan' => 'shared-starter'])->assertSessionHas('status');
        $this->assertSame('shared-starter', $service->fresh()->pending_plan_slug);

        $invoice = app(BillingService::class)->renewService($service->fresh());
        $this->assertEquals($pricing->quote('shared-starter', 'annually', 'INR')['renewal'], (float) $invoice->subtotal);
        $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);

        $service->refresh();
        $this->assertSame('shared-starter', $service->plan_slug);
        $this->assertNull($service->pending_plan_slug);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'changepackage') && $r['pkg'] === 'ah_starter');
    }

    public function test_ticket_attachments_upload_and_download_only_for_the_owner(): void
    {
        Storage::fake('local');
        Mail::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('dashboard.tickets.store'), [
            'department' => 'support', 'priority' => 'normal', 'subject' => 'Error page', 'body' => 'See screenshot',
            'attachments' => [UploadedFile::fake()->create('error.png', 12, 'image/png'), UploadedFile::fake()->create('notes.txt', 2, 'text/plain')],
        ])->assertSessionHasNoErrors();
        $ticket = Ticket::first();
        $attachment = $ticket->messages()->first()->attachments()->first();
        $this->assertCount(2, $ticket->messages()->first()->attachments);
        Storage::disk('local')->assertExists($attachment->path);

        $this->get(route('dashboard.tickets.show', $ticket))->assertSee('error.png');
        $this->get(route('dashboard.tickets.attachment', [$ticket, $attachment]))->assertOk()->assertDownload('error.png');

        $this->post(route('dashboard.tickets.reply', $ticket), ['body' => 'x', 'attachments' => [UploadedFile::fake()->create('evil.php', 1, 'application/x-php')]])
            ->assertSessionHasErrors('attachments.0');

        $this->actingAs(User::factory()->create())->get(route('dashboard.tickets.attachment', [$ticket, $attachment]))->assertNotFound();
    }

    public function test_renewal_cron_invoices_once_and_overdue_cron_suspends_then_terminates(): void
    {
        $server = $this->whm();
        Http::fake(['*' => Http::response(['metadata' => ['result' => 1], 'data' => []])]);
        Mail::fake();
        $user = User::factory()->billedIn()->create();
        $service = $this->service($user, ['server_id' => $server->id, 'username' => 'myshop', 'next_due_at' => now()->addDays(10)]); // invoiced 10 days ahead (billing.renewal_invoice_days)
        $later = $this->service($user, ['domain' => 'later.in', 'next_due_at' => now()->addMonths(3)]);
        $domain = Domain::create(['user_id' => $user->id, 'name' => 'myshop.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 699, 'auto_renew' => true, 'expires_at' => now()->addDays(7)]);

        $this->artisan('billing:generate-renewals')->assertSuccessful();
        $this->artisan('billing:generate-renewals')->assertSuccessful();
        $this->assertSame(2, Invoice::count()); // one for the service, one for the domain, not repeated
        $this->assertNull($later->openInvoice());
        $invoice = $service->openInvoice('renew_service');
        $this->assertSame($service->next_due_at->toDateString(), $invoice->due_at->toDateString());
        Mail::assertQueued(\App\Mail\InvoiceReminder::class, 2);

        // Past the due date (suspended on the due date itself, billing.automation.suspend_after_days = 0): suspended on the server.
        $this->travelTo($invoice->due_at->copy()->addDays(4));
        $this->artisan('billing:process-overdue')->assertSuccessful();
        $this->assertSame('suspended', $service->fresh()->status);
        $this->assertSame(Provisioner::OVERDUE_REASON, $service->fresh()->suspension_reason);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'suspendacct'));

        // Paying lifts it.
        $this->actingAs($user)->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);
        $this->assertSame('active', $service->fresh()->status);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'unsuspendacct'));

        // A new unpaid renewal left for 31 days: terminated, invoice cancelled; lapsed domain expires.
        $next = app(BillingService::class)->renewService($service->fresh());
        $this->travelTo($next->due_at->copy()->addDays(31));
        $this->artisan('billing:process-overdue')->assertSuccessful();
        $this->assertSame('terminated', $service->fresh()->status);
        $this->assertSame('cancelled', $next->fresh()->status);
        $this->assertSame('expired', $domain->fresh()->status);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'removeacct'));

        $this->assertSame(['ok'], CronRun::where('command', 'billing:process-overdue')->pluck('status')->unique()->values()->all());
    }
}
