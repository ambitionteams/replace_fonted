<?php

namespace Tests\Feature\Vps;

use App\Mail\VpsReady;
use App\Models\AuditLog;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Models\VpsNode;
use App\Services\Billing\BillingService;
use App\Services\Pricing\PricingService;
use App\Services\Provisioning\Provisioner;
use App\Services\Virtualization\Drivers\SimulatorDriver;
use App\Services\Virtualization\VpsManager;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Automatic VPS creation on payment (server_module = vps), VM suspension / termination from the billing crons,
 * the staff VPS control panel at /admin/services/{service}, and the WHM createacct request.
 */
class VpsProvisioningTest extends BillingTestCase
{
    private const PLAN = 'vps-dev-in-launch'; // 2 vCPU, 3 GB RAM, 60 GB SSD, India

    private function automate(string $package = '7'): void
    {
        HostingPlan::where('slug', self::PLAN)->update(['server_module' => Provisioner::VPS_MODULE, 'server_package' => $package]);
    }

    private function node(array $attrs = []): VpsNode
    {
        return VpsNode::create($attrs + [
            'name' => 'Mumbai KVM 1', 'driver' => 'simulator', 'hostname' => 'kvm1.example.net', 'credentials' => [],
            'verify_tls' => true, 'location' => 'Mumbai, India', 'is_active' => true,
            'os_templates' => ['ubuntu-24.04' => 'ubuntu-24.04-x86_64', 'debian-12' => 'debian-12-x86_64'],
        ]);
    }

    private function service(User $user, array $attrs = []): Service
    {
        return Service::create($attrs + [
            'user_id' => $user->id, 'plan_slug' => self::PLAN, 'group' => 'vps', 'cycle' => 'monthly', 'domain' => 'server.myshop.in',
            'status' => 'pending', 'currency' => 'INR',
            'recurring_amount' => app(PricingService::class)->quote(self::PLAN, 'monthly', 'INR')['renewal'],
        ]);
    }

    private function staff(string $role = 'admin'): User
    {
        config(['admin.require_two_factor' => false]);

        return User::factory()->create(['role' => $role]);
    }

    public function test_paid_vps_order_builds_the_vm_on_a_node_in_the_plan_location(): void
    {
        $this->automate();
        Mail::fake();
        $usa = $this->node(['name' => 'Dallas KVM', 'location' => 'Dallas, USA']);
        $india = $this->node();
        $full = $this->node(['name' => 'Mumbai full', 'max_vms' => 1]);
        $this->service(User::factory()->create(), ['status' => 'active', 'vps_node_id' => $full->id, 'vm_id' => '1']);

        $user = $this->withPlanInCart(User::factory()->billedIn('27')->create(), self::PLAN, 'monthly');
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1'])->assertSessionHasNoErrors();
        $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);

        $service = Service::where('user_id', $user->id)->sole();
        $this->assertSame('active', $service->status);
        $this->assertSame($india->id, $service->vps_node_id);
        $this->assertNotSame($usa->id, $service->vps_node_id);
        $this->assertNotEmpty($service->vm_id);
        $this->assertMatchesRegularExpression('/^203\.0\.113\.\d+$/', $service->ip_address);
        $this->assertNull($service->provisioning_error);

        $vm = (new SimulatorDriver($india))->vm($service->vm_id);
        $this->assertSame('ubuntu-24.04', $vm['os']);
        $this->assertSame($service->domain ?: 'vps'.$service->id.'.'.config('virtualization.hostname_suffix'), $vm['hostname']);
        $this->assertSame('7', $vm['package']);
        $this->assertSame(2, $vm['cores']); // from the plan resources

        $audit = AuditLog::where('action', 'vps.created')->sole();
        $this->assertSame($service->vm_id, $audit->meta['vm_id']);
        $this->assertArrayNotHasKey('password', $audit->meta);
        Mail::assertSent(VpsReady::class, fn (VpsReady $m) => $m->hasTo($user->email) && ! str_contains($m->render(), 'Password:'));

        // The client now has the live panel.
        $this->actingAs($user)->get(route('dashboard.vps.show', $service))->assertOk()->assertSee('Reset root password');
        // Running create again (queue retry, staff click) never builds a second VM.
        $this->assertTrue(app(Provisioner::class)->create($service->fresh()));
        $this->assertSame(1, AuditLog::where('action', 'vps.created')->count());
    }

    public function test_failure_leaves_the_service_pending_with_the_error_and_staff_can_retry(): void
    {
        $this->automate();
        $service = $this->service(User::factory()->billedIn()->create(), ['status' => 'active', 'activated_at' => now()]);

        // No node in India yet.
        $this->node(['location' => 'Dallas, USA']);
        $this->assertFalse(app(Provisioner::class)->create($service));
        $service->refresh();
        $this->assertSame('pending', $service->status);
        $this->assertStringContainsString('No active VPS node in India', $service->provisioning_error);
        $this->assertNull($service->vm_id);

        $admin = $this->staff();
        $this->actingAs($admin)->get(route('admin.services.show', $service))->assertOk()->assertSee('Retry provisioning')->assertSee('No active VPS node in India');
        $this->get(route('admin.services'))->assertSee('Retry provisioning');

        $this->node();
        $this->post(route('admin.services.action', $service), ['action' => 'provision'])->assertSessionHas('status');
        $service->refresh();
        $this->assertSame('active', $service->status);
        $this->assertNotNull($service->vm_id);
        $this->assertNull($service->provisioning_error);
    }

    public function test_virtualizor_creates_suspends_unsuspends_and_deletes_through_the_admin_api(): void
    {
        $this->automate('virtualizor=7; solusvm=KVM-3G');
        $node = $this->node(['driver' => 'virtualizor', 'credentials' => ['api_key' => 'VZKEY', 'api_pass' => 'VZPASS'], 'create_options' => ['serid' => '2']]);
        Http::fake(fn (HttpRequest $r) => match (true) {
            str_contains($r->url(), 'act=addvs') => Http::response(['done' => 1, 'vs_info' => ['vpsid' => '555', 'ips' => ['198.51.100.20']]]),
            default => Http::response(['done' => 1]),
        });
        $service = $this->service(User::factory()->billedIn()->create());

        $this->assertTrue(app(Provisioner::class)->create($service));
        $service->refresh();
        $this->assertSame(['active', '555', '198.51.100.20', $node->id], [$service->status, $service->vm_id, $service->ip_address, $service->vps_node_id]);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'act=addvs') && str_contains($r->url(), 'apikey=VZKEY')
            && $r['addvps'] == 1 && $r['plid'] === '7' && $r['osid'] === 'ubuntu-24.04-x86_64' && $r['serid'] === '2' && $r['virt'] === 'kvm'
            && $r['hostname'] === 'server.myshop.in' && strlen($r['rootpass']) === 20 && $r['user_email'] === $service->user->email && ! isset($r['node_select']));

        $provisioner = app(Provisioner::class);
        $this->assertTrue($provisioner->suspend($service, Provisioner::OVERDUE_REASON));
        $this->assertTrue($provisioner->unsuspend($service->fresh()));
        $this->assertTrue($provisioner->terminate($service->fresh()));
        foreach (['suspend', 'unsuspend', 'delete'] as $what) {
            Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'act=vs') && str_contains($r->url(), "{$what}=555"));
        }
        $this->assertSame('terminated', $service->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'vps.terminate')->exists());
    }

    public function test_virtualizor_refusal_is_recorded_and_the_service_stays_pending(): void
    {
        $this->automate();
        $this->node(['driver' => 'virtualizor', 'credentials' => ['api_key' => 'K', 'api_pass' => 'P']]);
        Http::fake(['*' => Http::response(['error' => ['Plan not found']])]);
        $service = $this->service(User::factory()->billedIn()->create());

        $this->assertFalse(app(Provisioner::class)->create($service));
        $this->assertSame('pending', $service->fresh()->status);
        $this->assertStringContainsString('Plan not found', $service->fresh()->provisioning_error);
        $this->assertTrue(AuditLog::where('action', 'service.provisioning_failed')->exists());
    }

    public function test_proxmox_clones_the_template_sizes_it_from_the_plan_and_starts_it(): void
    {
        $this->automate('proxmox=9000');
        $this->node(['driver' => 'proxmox', 'credentials' => ['token_id' => 'root@pam!portal', 'token_secret' => 'uuid'],
            'os_templates' => ['ubuntu-24.04' => '9000'], 'create_options' => ['storage' => 'local-lvm', 'ipconfig' => 'ip=198.51.100.30/24,gw=198.51.100.1']]);
        Http::fake(fn (HttpRequest $r) => match (true) {
            str_contains($r->url(), '/cluster/resources') => Http::response(['data' => [['vmid' => 9000, 'node' => 'pve1', 'template' => 1]]]),
            str_contains($r->url(), '/cluster/nextid') => Http::response(['data' => '123']),
            str_contains($r->url(), '/clone') => Http::response(['data' => 'UPID:pve1:0001:clone']),
            str_contains($r->url(), '/tasks/') => Http::response(['data' => ['status' => 'stopped', 'exitstatus' => 'OK']]),
            default => Http::response(['data' => null]),
        });
        $service = $this->service(User::factory()->billedIn()->create());

        $this->assertTrue(app(Provisioner::class)->create($service));
        $service->refresh();
        $this->assertSame(['active', 'pve1/123', '198.51.100.30'], [$service->status, $service->vm_id, $service->ip_address]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/nodes/pve1/qemu/9000/clone') && $r['newid'] === 123 && $r['full'] === 1
            && $r['storage'] === 'local-lvm' && $r['name'] === 'server.myshop.in' && $r->header('Authorization')[0] === 'PVEAPIToken=root@pam!portal=uuid');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/nodes/pve1/qemu/123/config')
            && $r['cores'] === 2 && $r['memory'] === 3072 && $r['ciuser'] === 'root' && filled($r['cipassword']));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/nodes/pve1/qemu/123/resize') && $r['size'] === '60G' && $r['disk'] === 'scsi0');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/nodes/pve1/qemu/123/status/start'));
    }

    public function test_solusvm_creates_the_client_and_the_server(): void
    {
        $this->automate('solusvm=KVM-3G');
        $this->node(['driver' => 'solusvm', 'credentials' => ['api_id' => 'SVID', 'api_key' => 'SVKEY'], 'os_templates' => ['ubuntu-24.04' => 'ubuntu-24.04-x86_64-kvm'], 'create_options' => ['nodegroup' => '3']]);
        Http::fake(fn (HttpRequest $r) => match ($r['action']) {
            'client-checkexists' => Http::response(['status' => 'error', 'statusmsg' => 'Client not found']),
            'vserver-create' => Http::response(['status' => 'success', 'vserverid' => '77', 'mainipaddress' => '198.51.100.40']),
            default => Http::response(['status' => 'success']),
        });
        $service = $this->service($user = User::factory()->billedIn()->create());

        $this->assertTrue(app(Provisioner::class)->create($service));
        $this->assertSame(['77', '198.51.100.40'], [$service->fresh()->vm_id, $service->fresh()->ip_address]);
        Http::assertSent(fn (HttpRequest $r) => $r['action'] === 'client-create' && $r['username'] === 'ah'.$user->id && $r['email'] === $user->email);
        Http::assertSent(fn (HttpRequest $r) => $r['action'] === 'vserver-create' && $r['plan'] === 'KVM-3G' && $r['nodegroup'] === '3'
            && $r['template'] === 'ubuntu-24.04-x86_64-kvm' && $r['type'] === 'kvm' && $r['username'] === 'ah'.$user->id);
    }

    public function test_with_auto_suspend_on_the_overdue_cron_suspends_then_terminates_the_vm(): void
    {
        config(['billing.automation.suspend_unpaid' => true]);
        Mail::fake();
        $node = $this->node();
        $user = User::factory()->billedIn()->create();
        $service = $this->service($user, ['status' => 'active', 'activated_at' => now()->subMonth(), 'next_due_at' => now()->addDays(5), 'vps_node_id' => $node->id, 'vm_id' => '101']);
        $sim = new SimulatorDriver($node);

        $invoice = app(BillingService::class)->renewService($service);
        $this->travelTo($invoice->due_at->copy()->addDays(4));
        $this->artisan('billing:process-overdue')->assertSuccessful();
        $this->assertSame('suspended', $service->fresh()->status);
        $this->assertSame('suspended', $sim->vm('101')['state']);
        $this->assertTrue(AuditLog::where('action', 'vps.suspend')->exists());

        // Paying lifts the suspension on the VM too.
        $this->actingAs($user)->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);
        $this->assertSame('active', $service->fresh()->status);
        $this->assertSame('running', $sim->vm('101')['state']);

        $next = app(BillingService::class)->renewService($service->fresh());
        $this->travelTo($next->due_at->copy()->addDays(31));
        $this->artisan('billing:process-overdue')->assertSuccessful();
        $this->assertSame('terminated', $service->fresh()->status);
        $this->assertTrue($sim->vm('101')['deleted'] ?? false);
    }

    public function test_staff_run_the_vps_panel_from_the_admin_service_screen(): void
    {
        $node = $this->node();
        $user = User::factory()->billedIn()->create();
        $service = $this->service($user, ['status' => 'active', 'activated_at' => now(), 'vps_node_id' => $node->id, 'vm_id' => '101']);
        $admin = $this->staff();

        $this->actingAs($admin)->get(route('admin.services.show', $service))->assertOk()
            ->assertSee('Server control')->assertSee('Graceful reboot')->assertSee('Force power off')->assertSee('Launch HTML5 VNC console')
            ->assertSee('Reinstall OS')->assertSee('Reset root password')->assertSee('Save link')->assertSee(route('admin.services.vps.status', $service), false);
        $this->get(route('admin.services.vps.status', $service))->assertOk()->assertJsonPath('state', 'running');

        $this->post(route('admin.services.vps.power', $service), ['action' => 'stop'])->assertRedirect(route('admin.services.show', $service))->assertSessionHas('status');
        $this->assertSame('stopped', (new SimulatorDriver($node))->vm('101')['state']);
        $this->assertSame($admin->id, AuditLog::where('action', 'vps.stop')->sole()->user_id);
        $this->post(route('admin.services.vps.power', $service), ['action' => 'start']);

        $this->post(route('admin.services.vps.reinstall', $service), ['os' => 'debian-12', 'confirm' => '1'])->assertOk()->assertSee('New root password');
        $this->assertSame('debian-12', (new SimulatorDriver($node))->vm('101')['os']);
        $this->post(route('admin.services.vps.password', $service))->assertOk()->assertSee('The root password was changed');
        $this->post(route('admin.services.vps.console', $service))->assertOk()->assertSee('VNC console details');
        $this->get(route('admin.services.show', $service))->assertDontSee('New root password');

        // Staff suspend from the screen: the VM is suspended and power controls lock.
        $this->post(route('admin.services.action', $service), ['action' => 'suspend', 'reason' => 'Abuse report'])->assertSessionHas('status');
        $this->assertSame('suspended', (new SimulatorDriver($node))->vm('101')['state']);
        $this->post(route('admin.services.vps.power', $service), ['action' => 'start'])->assertForbidden();
        $this->post(route('admin.services.action', $service), ['action' => 'unsuspend'])->assertSessionHas('status');
        $this->assertSame('running', (new SimulatorDriver($node))->vm('101')['state']);

        // Support staff can view and power, but not reinstall or run lifecycle actions.
        $support = $this->staff('support');
        $this->actingAs($support)->get(route('admin.services.show', $service))->assertOk()->assertSee('Graceful reboot')->assertDontSee('Reinstall OS')->assertDontSee('Save link');
        $this->post(route('admin.services.vps.power', $service), ['action' => 'reboot'])->assertSessionHas('status');
        $this->post(route('admin.services.vps.reinstall', $service), ['os' => 'debian-12', 'confirm' => '1'])->assertForbidden();
        $this->post(route('admin.services.action', $service), ['action' => 'terminate'])->assertForbidden();

        // Clients (even the owner) never reach the admin routes.
        $this->actingAs($user)->get(route('admin.services.show', $service))->assertNotFound();
        $this->post(route('admin.services.vps.power', $service), ['action' => 'stop'])->assertNotFound();
        $this->get(route('admin.services.vps.status', $service))->assertNotFound();
        $this->assertSame('running', (new SimulatorDriver($node))->vm('101')['state']);
    }

    public function test_whm_createacct_request_shape_and_failure_back_to_pending(): void
    {
        HostingPlan::where('slug', 'shared-plus')->update(['server_module' => 'cpanel', 'server_package' => 'ah_business']);
        Server::create(['name' => 'Mumbai 1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root', 'credentials' => 'WHMTOKEN', 'is_active' => true]);
        Http::fake([
            'web1.example.net:2087/json-api/createacct*' => Http::sequence()
                ->push(['metadata' => ['result' => 0, 'reason' => 'Sorry, a group for that username already exists.']])
                ->push(['metadata' => ['result' => 1, 'reason' => 'Account Creation Ok'], 'data' => ['ip' => '198.51.100.2']]),
        ]);
        $user = User::factory()->billedIn()->create();
        $service = Service::create(['user_id' => $user->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually', 'domain' => 'myshop.in',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999, 'activated_at' => now()]);

        $this->assertFalse(app(Provisioner::class)->create($service));
        $this->assertSame('pending', $service->fresh()->status);
        $this->assertStringContainsString('already exists', $service->fresh()->provisioning_error);

        $this->assertTrue(app(Provisioner::class)->create($service->fresh()));
        $this->assertSame('active', $service->fresh()->status);
        Http::assertSent(function (HttpRequest $r) use ($user) {
            $q = $r->data();

            // A form post: the new password is never part of the address.
            return $r->method() === 'POST' && $r->url() === 'https://web1.example.net:2087/json-api/createacct?api.version=1'
                && $q['username'] === 'myshop' && $q['domain'] === 'myshop.in' && $q['plan'] === 'ah_business'
                && strlen($q['password']) === 18 && $q['contactemail'] === $user->email
                && $r->header('Authorization')[0] === 'whm root:WHMTOKEN';
        });
    }

    public function test_plan_package_mapping_per_panel(): void
    {
        $this->assertSame('12', VpsManager::packageFor('12', 'virtualizor'));
        $this->assertSame('KVM-2G', VpsManager::packageFor('virtualizor=12; solusvm=KVM-2G', 'solusvm'));
        $this->assertNull(VpsManager::packageFor('virtualizor=12', 'proxmox'));
        $this->assertNull(VpsManager::packageFor('', 'virtualizor'));
    }
}
