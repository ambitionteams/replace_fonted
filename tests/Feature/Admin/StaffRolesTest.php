<?php

namespace Tests\Feature\Admin;

use App\Mail\TicketReplied;
use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\User;
use App\Models\VpsNode;
use App\Services\Admin\StaffNotifications;
use App\Services\Pricing\PricingService;
use App\Services\Support\TicketService;
use App\Services\Virtualization\Drivers\SimulatorDriver;
use App\Support\Permissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/** WHMCS-style staff roles: permission catalogue, system roles, route guards, the Team admin pages. */
class StaffRolesTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    private function member(string $slug): User
    {
        $role = StaffRole::where('slug', $slug)->firstOrFail();

        return User::factory()->create(['role' => $role->legacyRole(), 'staff_role_id' => $role->id]);
    }

    private function domain(array $attrs = []): Domain
    {
        return Domain::create($attrs + [
            'user_id' => User::factory()->billedIn()->create()->id, 'name' => 'myshop.co.in', 'tld' => 'co.in', 'status' => 'pending',
            'currency' => 'INR', 'recurring_amount' => 649, 'pending_action' => 'register', 'pending_years' => 1, 'pending_since' => now(),
        ]);
    }

    public function test_system_roles_are_seeded_and_legacy_staff_keep_their_access(): void
    {
        $this->assertSame(['administrator', 'billing', 'domains', 'managed', 'sales', 'support'],
            StaffRole::where('is_system', true)->orderBy('slug')->pluck('slug')->all());

        // An old-style users.role is mapped to the matching system role.
        $billing = User::factory()->create(['role' => 'billing']);
        $this->assertSame(StaffRole::where('slug', 'billing')->value('id'), $billing->staff_role_id);
        $this->assertTrue($billing->hasPermission('invoices.mark_paid'));
        $this->assertFalse($billing->hasPermission('settings.brand'));
        $this->assertTrue($billing->hasRole('billing'));
        $this->assertFalse($billing->hasRole('admin'));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->assertSame(Permissions::all(), $admin->permissions());
        $this->assertTrue($admin->can('staff.manage'));
        $this->assertTrue(Gate::forUser($billing)->allows('coupons.manage'));
        $this->assertFalse(Gate::forUser($billing)->allows('staff.manage'));

        $client = User::factory()->create();
        $this->assertSame([], $client->permissions());
        $this->assertFalse($client->can('clients.view'));

        // Every permission named by a role or a route exists in the catalogue.
        foreach (config('permissions.roles') as $role) {
            $this->assertSame([], array_diff($role['permissions'], [...Permissions::all(), '*']));
        }
        foreach (config('permissions.routes') as $needs) {
            $this->assertSame([], array_diff((array) $needs, Permissions::all()));
        }
    }

    public function test_role_defaults_migration_adds_blueprint_permissions_and_keeps_edits(): void
    {
        // An installation seeded before the blueprint defaults: Sales without the report and wallet top-up, plus an admin edit.
        $sales = StaffRole::where('slug', 'sales')->firstOrFail();
        $sales->update(['permissions' => ['clients.view', 'orders.view', 'audit.view']]);
        StaffRole::where('slug', 'administrator')->delete();

        $migration = require database_path('migrations/2026_12_15_000008_update_staff_role_defaults_and_server_auth.php');
        $migration->up();
        $migration->up(); // idempotent

        $grants = $sales->fresh()->grants();
        foreach (['reports.view', 'wallet.view', 'orders.accept', 'clients.view', 'orders.view', 'pricing.view', 'audit.view'] as $permission) {
            $this->assertContains($permission, $grants, $permission);
        }
        $this->assertSame(1, StaffRole::where('slug', 'sales')->count());
        $this->assertSame(Permissions::all(), StaffRole::where('slug', 'administrator')->sole()->grants());

        $support = StaffRole::where('slug', 'support')->sole()->grants();
        foreach (['tickets.view', 'tickets.reply', 'tickets.manage', 'clients.view', 'services.view', 'domains.view', 'dns.view', 'dns.manage', 'vps.control'] as $permission) {
            $this->assertContains($permission, $support, $permission);
        }
        $this->assertContains('wallet.topup', $support);
        $domains = StaffRole::where('slug', 'domains')->sole()->grants();
        foreach (['domains.view', 'domains.manage', 'dns.view', 'registrars.view'] as $permission) {
            $this->assertContains($permission, $domains, $permission);
        }
        $this->assertNotContains('reports.view', $domains);
    }

    public function test_domain_team_activates_domains_but_cannot_open_settings_or_billing(): void
    {
        Http::fake();
        $domain = $this->domain();
        $team = $this->member('domains');

        $this->actingAs($team)->get(route('admin.dashboard'))->assertOk()->assertSee('Domains')->assertDontSee('Revenue this month');
        $this->get(route('admin.domains'))->assertOk()->assertSee('myshop.co.in');
        $this->get(route('admin.dns'))->assertOk();
        $this->get(route('admin.registrars'))->assertOk();
        $this->assertCount(1, app(StaffNotifications::class)->for($team)->where('icon', 'globe'));

        $this->post(route('admin.domains.action', $domain), ['action' => 'mark_active', 'expires_at' => now()->addYear()->toDateString()])->assertSessionHas('status');
        $this->assertSame('active', $domain->fresh()->status);

        $this->get(route('admin.settings'))->assertForbidden();
        $this->get(route('admin.invoices'))->assertForbidden();
        $this->get(route('admin.services'))->assertForbidden();
        $this->get(route('admin.staff'))->assertForbidden();
        $this->put(route('admin.registrars.update', 'namecheap'), [])->assertForbidden();
        $this->get(route('admin.dns.providers'))->assertForbidden();
    }

    public function test_sales_sees_sales_figures_and_adds_wallet_money_but_cannot_change_billing(): void
    {
        $client = User::factory()->billedIn()->create();
        $this->withPlanInCart($client);
        $this->actingAs($client)->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $invoice = Invoice::latest('id')->firstOrFail();
        $this->actingAs($this->member('sales'));

        // Blueprint §2: sales data on the dashboard. Sales and support add money to a wallet too (owner 2027-01-01).
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Plan-wise sales')->assertSee('Status report');
        $this->get(route('admin.reports.sales'))->assertOk();
        $this->get(route('admin.wallet'))->assertOk();
        $this->get(route('admin.clients'))->assertOk();
        $this->get(route('admin.clients.show', $client))->assertOk()->assertSee('Save to wallet')->assertDontSee('Save access');
        $this->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'amount' => 100, 'currency' => 'INR', 'method' => 'upi', 'reference' => 'UPI-R1'])
            ->assertSessionHasNoErrors();
        $this->assertEquals(100, (float) $client->fresh()->wallet_balance);
        $this->get(route('admin.invoices'))->assertOk();
        $this->get(route('admin.pricing'))->assertOk();
        $this->get(route('admin.coupons'))->assertOk();

        $this->post(route('admin.invoices.paid', $invoice), ['reference' => 'X'])->assertForbidden();
        $this->post(route('admin.invoices.cancel', $invoice))->assertForbidden();
        $this->get(route('admin.coupons.create'))->assertForbidden();
        $this->post(route('admin.pricing.currencies'), [])->assertForbidden();
        $this->get(route('admin.settings'))->assertForbidden();
        $this->assertSame('unpaid', $invoice->fresh()->status);
    }

    public function test_support_replies_to_tickets_but_cannot_see_servers(): void
    {
        Mail::fake();
        $ticket = app(TicketService::class)->open(User::factory()->billedIn()->create(), 'support', 'Site down', 'Help');
        $this->actingAs($this->member('support'));

        $this->get(route('admin.tickets.show', $ticket))->assertOk();
        $this->post(route('admin.tickets.reply', $ticket), ['body' => 'Looking now.', 'status' => 'answered'])->assertRedirect();
        Mail::assertSent(TicketReplied::class);

        // Client issue resolution: look up the client, their services and domains.
        $this->get(route('admin.clients.show', $ticket->user))->assertOk();
        $this->get(route('admin.services'))->assertOk();
        $this->get(route('admin.domains'))->assertOk();
        $this->get(route('admin.dns'))->assertOk();

        $this->get(route('admin.servers'))->assertForbidden();
        $this->get(route('admin.vps-nodes'))->assertForbidden();
        $this->get(route('admin.invoices'))->assertForbidden();
        $this->get(route('admin.reports.sales'))->assertForbidden();
        $this->get(route('admin.wallet'))->assertOk();
        $this->get(route('admin.staff.roles'))->assertForbidden();
    }

    public function test_managed_team_powers_a_vps_and_views_but_cannot_edit_servers(): void
    {
        $node = VpsNode::create(['name' => 'Mumbai KVM 1', 'driver' => 'simulator', 'hostname' => 'kvm1.example.net', 'credentials' => [],
            'verify_tls' => true, 'location' => 'Mumbai, India', 'is_active' => true, 'os_templates' => ['debian-12' => 'debian-12-x86_64']]);
        $plan = 'vps-dev-in-launch';
        $service = Service::create(['user_id' => User::factory()->billedIn()->create()->id, 'plan_slug' => $plan, 'group' => 'vps', 'cycle' => 'monthly',
            'domain' => 'server.myshop.in', 'status' => 'active', 'activated_at' => now(), 'currency' => 'INR', 'vps_node_id' => $node->id, 'vm_id' => '101',
            'recurring_amount' => app(PricingService::class)->quote($plan, 'monthly', 'INR')['renewal']]);
        $this->actingAs($this->member('managed'));

        $this->get(route('admin.services.show', $service))->assertOk()->assertSee('Reinstall OS');
        $this->post(route('admin.services.vps.power', $service), ['action' => 'stop'])->assertSessionHas('status');
        $this->assertSame('stopped', (new SimulatorDriver($node))->vm('101')['state']);

        $this->get(route('admin.servers'))->assertOk();
        $this->get(route('admin.vps-nodes'))->assertOk();
        $this->get(route('admin.servers.create'))->assertForbidden();
        $this->get(route('admin.vps-nodes.edit', $node))->assertForbidden();
        $this->get(route('admin.invoices'))->assertForbidden();
        $this->get(route('admin.settings'))->assertForbidden();
    }

    public function test_administrator_opens_everything_and_clients_get_404(): void
    {
        $this->actingAs($this->member('administrator'));
        foreach (['admin.staff', 'admin.staff.roles', 'admin.staff.roles.create', 'admin.settings', 'admin.servers', 'admin.invoices', 'admin.audit'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Roles & permissions')->assertSee('Revenue this month');

        $this->actingAs(User::factory()->create());
        $this->get(route('admin.staff'))->assertNotFound();
        $this->get(route('admin.staff.roles'))->assertNotFound();
        $this->post(route('admin.staff.roles.store'), ['name' => 'X'])->assertNotFound();
    }

    public function test_custom_role_from_the_ui_grants_exactly_the_ticked_permissions(): void
    {
        Mail::fake();
        $admin = $this->member('administrator');
        $this->actingAs($admin);

        $this->post(route('admin.staff.roles.store'), ['name' => 'Ticket triage', 'description' => 'Reads tickets',
            'permissions' => ['tickets.view', 'clients.view']])->assertRedirect(route('admin.staff.roles'));
        $role = StaffRole::where('name', 'Ticket triage')->sole();
        $this->assertFalse($role->is_system);
        $this->assertSame(['clients.view', 'tickets.view'], $role->grants());
        $this->post(route('admin.staff.roles.store'), ['name' => 'Bad', 'permissions' => ['root.everything']])->assertSessionHasErrors('permissions.0');

        // A new staff member on that role (invite emailed: no link).
        $this->post(route('admin.staff.store'), ['name' => 'Asha', 'email' => 'Asha@Example.in', 'staff_role_id' => $role->id])->assertSessionHas('status');
        // No password typed: a branded invite (no link, no password) tells them to use Forgot password? (owner 2026-12-19).
        Mail::assertSent(\App\Mail\StaffInviteMail::class, function (\App\Mail\StaffInviteMail $mail) {
            $text = $mail->render();

            return $mail->hasTo('asha@example.in') && str_contains($text, 'Forgot password?') && str_contains($text, config('ambition.brand'))
                && ! str_contains($text, 'Laravel') && ! str_contains($text, 'http');
        });
        $asha = User::where('email', 'asha@example.in')->sole();
        $this->assertSame(['staff', $role->id], [$asha->role, $asha->staff_role_id]);
        $this->assertTrue($asha->isStaff());

        $ticket = app(TicketService::class)->open(User::factory()->billedIn()->create(), 'support', 'Billing question', 'Hi');
        $this->actingAs($asha);
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Ticket triage')->assertDontSee(route('admin.services'));
        $this->get(route('admin.tickets'))->assertOk();
        $this->get(route('admin.clients'))->assertOk();
        $this->post(route('admin.tickets.reply', $ticket), ['body' => 'Hi', 'status' => 'answered'])->assertForbidden();
        $this->get(route('admin.services'))->assertForbidden();
        $this->get(route('admin.domains'))->assertForbidden();

        // Ticking one more box grants exactly that.
        $this->actingAs($admin)->put(route('admin.staff.roles.update', $role), ['name' => 'Ticket triage', 'permissions' => ['tickets.view', 'clients.view', 'tickets.reply']])
            ->assertRedirect(route('admin.staff.roles'));
        $this->actingAs($asha->fresh())->post(route('admin.tickets.reply', $ticket), ['body' => 'Hi', 'status' => 'answered'])->assertRedirect();
        $this->get(route('admin.tickets.show', $ticket))->assertOk();

        // Duplicate pre-fills the form; a role in use cannot be deleted.
        $this->actingAs($admin)->get(route('admin.staff.roles.create', ['from' => $role->id]))->assertOk()->assertSee('Ticket triage (copy)');
        $this->delete(route('admin.staff.roles.destroy', $role))->assertSessionHas('error');

        // Disabled staff are shut out (404, like clients); enabling restores access.
        $this->post(route('admin.staff.toggle', $asha))->assertSessionHas('status');
        $this->actingAs($asha->fresh())->get(route('admin.tickets'))->assertNotFound();
        $this->actingAs($admin)->post(route('admin.staff.toggle', $asha));
        $this->actingAs($asha->fresh())->get(route('admin.tickets'))->assertOk();

        // Removing access makes them a client; then the empty role can go.
        $this->actingAs($admin)->delete(route('admin.staff.destroy', $asha))->assertSessionHas('status');
        $this->assertSame(['client', null], [$asha->fresh()->role, $asha->fresh()->staff_role_id]);
        $this->delete(route('admin.staff.roles.destroy', $role))->assertSessionHas('status');
        $this->assertNull(StaffRole::find($role->id));

        foreach (['staff_role.created', 'staff_role.updated', 'staff_role.deleted', 'staff.added', 'staff.disabled', 'staff.enabled', 'staff.removed'] as $action) {
            $this->assertTrue(AuditLog::where('action', $action)->where('user_id', $admin->id)->exists(), $action);
        }
        $this->assertSame(['tickets.reply'], AuditLog::where('action', 'staff_role.updated')->sole()->meta['added']);
    }

    public function test_the_last_administrator_cannot_be_removed_and_the_admin_role_is_locked(): void
    {
        $admin = $this->member('administrator');
        $lead = StaffRole::create(['name' => 'Team lead', 'slug' => 'team-lead', 'permissions' => ['staff.manage']]);
        $manager = User::factory()->create(['role' => 'staff', 'staff_role_id' => $lead->id]);
        $billingRole = StaffRole::where('slug', 'billing')->first();
        $adminRole = StaffRole::where('slug', 'administrator')->first();

        $this->actingAs($manager);
        $this->put(route('admin.staff.update', $admin), ['staff_role_id' => $billingRole->id])->assertSessionHas('error', 'Only an Administrator can make someone an Administrator or change an Administrator.');
        $this->post(route('admin.staff.toggle', $admin))->assertSessionHas('error');
        $this->delete(route('admin.staff.destroy', $admin))->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->isAdministrator());

        // The Administrator role cannot be edited or deleted; other system roles cannot be deleted.
        $this->get(route('admin.staff.roles.edit', $adminRole))->assertRedirect(route('admin.staff.roles'));
        $this->put(route('admin.staff.roles.update', $adminRole), ['name' => 'Administrator', 'permissions' => []])->assertForbidden();
        $this->delete(route('admin.staff.roles.destroy', $billingRole))->assertSessionHas('error', 'System roles cannot be deleted.');
        $this->assertSame(Permissions::all(), $adminRole->fresh()->grants());

        // Nobody changes their own role or disables themselves.
        $this->actingAs($admin)->put(route('admin.staff.update', $admin), ['staff_role_id' => $billingRole->id])->assertSessionHas('error');
        $this->post(route('admin.staff.toggle', $admin))->assertSessionHas('error');

        // With a second administrator, the first can be moved to another role.
        $second = $this->member('administrator');
        $this->actingAs($second)->put(route('admin.staff.update', $admin), ['staff_role_id' => $billingRole->id])->assertSessionHas('status');
        $this->assertSame(['billing', $billingRole->id], [$admin->fresh()->role, $admin->fresh()->staff_role_id]);
        $this->assertFalse($admin->fresh()->hasPermission('staff.manage'));
        $this->assertTrue(AuditLog::where('action', 'staff.role_changed')->exists());

        // A client account cannot be made staff from the client page without staff.manage.
        $client = User::factory()->create();
        $this->actingAs($admin->fresh())->put(route('admin.clients.update', $client), ['role' => 'admin', 'status' => 'active'])->assertForbidden();
    }

    public function test_only_an_administrator_gives_or_takes_the_administrator_role(): void
    {
        // Owner 2026-12-22: a staff member who manages the team stays staff; only an Administrator decides who is one.
        $lead = StaffRole::create(['name' => 'Team lead', 'slug' => 'team-lead', 'permissions' => ['staff.manage']]);
        $teamLead = User::factory()->create(['role' => 'staff', 'staff_role_id' => $lead->id]);
        $adminRole = StaffRole::where('slug', StaffRole::ADMINISTRATOR)->sole();
        $admin = $this->member('administrator');
        $other = $this->member('support');

        $this->actingAs($teamLead);
        $this->put(route('admin.staff.update', $teamLead), ['staff_role_id' => $adminRole->id])->assertSessionHas('error');
        $this->assertFalse($teamLead->fresh()->isAdministrator());
        $this->put(route('admin.staff.update', $other), ['staff_role_id' => $adminRole->id])->assertSessionHas('error');
        $this->assertFalse($other->fresh()->isAdministrator());
        $this->post(route('admin.staff.store'), ['name' => 'X', 'email' => 'x@example.in', 'staff_role_id' => $adminRole->id])->assertSessionHas('error');
        $this->assertNull(User::where('email', 'x@example.in')->first());
        $this->put(route('admin.staff.update', $admin), ['staff_role_id' => $lead->id])->assertSessionHas('error');
        $this->post(route('admin.staff.toggle', $admin))->assertSessionHas('error');
        $this->delete(route('admin.staff.destroy', $admin))->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->isAdministrator());
        $this->assertNull($admin->fresh()->staff_disabled_at);
        $this->put(route('admin.staff.roles.update', $lead), ['name' => 'Team lead', 'permissions' => Permissions::all()])->assertSessionHas('error');
        $this->assertSame(['staff.manage'], $lead->fresh()->grants());
        // Other staff roles still work for the team lead.
        $this->put(route('admin.staff.update', $other), ['staff_role_id' => StaffRole::where('slug', 'billing')->value('id')])->assertSessionHas('status');

        // An Administrator can make anyone an Administrator.
        $this->actingAs($admin)->put(route('admin.staff.update', $teamLead), ['staff_role_id' => $adminRole->id])->assertSessionHas('status');
        $this->assertTrue($teamLead->fresh()->isAdministrator());
    }

    /** Owner 2027-01-01, full check: a role never sees a link that only answers "Your role cannot open this page". */
    public function test_no_page_links_to_something_the_role_cannot_open(): void
    {
        Http::fake();
        $client = User::factory()->billedIn()->create();
        $this->withPlanInCart($client);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $invoice = Invoice::sole();
        app(TicketService::class)->open($client, 'support', 'Help', 'Please');
        $domain = $this->domain(['user_id' => $client->id]);
        $coupon = \App\Models\PromoCode::create(['code' => 'TEST10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        $pages = [
            route('admin.dashboard'), route('admin.clients'), route('admin.clients.show', $client), route('admin.orders'), route('admin.orders.show', $invoice->order_id),
            route('admin.orders.create'), route('admin.services'), route('admin.services.show', Service::sole()), route('admin.domains'), route('admin.domains.show', $domain),
            route('admin.domains.mapping'), route('admin.coupons'), route('admin.pricing.domains'), route('admin.invoices'), route('admin.invoices.show', $invoice),
            route('admin.tickets'), route('admin.wallet'), route('admin.transactions'), route('admin.transfers'), route('admin.renewals'), route('admin.dns'), route('admin.servers'),
        ];
        $this->assertNotNull($coupon);

        $blocked = [];
        foreach (['sales', 'support', 'billing', 'domains', 'managed'] as $slug) {
            $this->actingAs($staff = $this->member($slug));
            $links = [];
            foreach ($pages as $page) {
                $response = $this->get($page);
                if ($response->getStatusCode() !== 200) {
                    continue; // this role cannot open the page itself
                }
                preg_match_all('/<a\s[^>]*href="([^"#?]+)/', $response->getContent(), $m);
                foreach ($m[1] as $href) {
                    $name = str_contains($href, '/admin') ? app('router')->getRoutes()->match(\Illuminate\Http\Request::create(html_entity_decode($href)))->getName() : null;
                    if ($name) {
                        $links[$name] ??= $page;
                    }
                }
            }
            $this->assertNotEmpty($links);
            foreach ($links as $name => $page) {
                $needs = Permissions::forRoute($name);
                if ($needs && ! $staff->hasAnyPermission(...$needs)) {
                    $blocked[] = "{$slug}: {$name} on {$page}";
                }
            }
        }
        $this->assertSame([], $blocked);
    }
}
