<?php

namespace Tests\Feature\Vps;

use App\Models\AuditLog;
use App\Models\Service;
use App\Models\SshKey;
use App\Models\User;
use App\Models\VpsNode;
use App\Services\Pricing\PricingService;
use App\Services\Virtualization\Drivers\SimulatorDriver;
use App\Services\Virtualization\VpsManager;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

/** /dashboard/vps: client VPS control panel, drivers (Virtualizor, Proxmox, SolusVM, simulator) and /admin/vps-nodes. */
class VpsControlTest extends BillingTestCase
{
    private const ED25519 = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl asha@laptop';

    private function node(array $attrs = []): VpsNode
    {
        return VpsNode::create($attrs + [
            'name' => 'Mumbai KVM 1', 'driver' => 'simulator', 'hostname' => 'kvm1.example.net', 'credentials' => [],
            'verify_tls' => true, 'location' => 'Mumbai, India', 'is_active' => true,
            'os_templates' => ['ubuntu-24.04' => 'ubuntu-24.04-x86_64', 'debian-12' => 'debian-12-x86_64', 'windows-2022' => 'win2022'],
        ]);
    }

    private function vps(User $user, VpsNode $node, array $attrs = []): Service
    {
        $pricing = app(PricingService::class);

        return Service::create($attrs + [
            'user_id' => $user->id, 'plan_slug' => 'vps-dev-usa-launch', 'group' => 'vps', 'cycle' => 'monthly', 'domain' => 'server.myshop.in',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => $pricing->quote('vps-dev-usa-launch', 'monthly', 'INR')['renewal'],
            'activated_at' => now()->subMonth(), 'next_due_at' => now()->addMonth(), 'vps_node_id' => $node->id, 'vm_id' => '101',
        ]);
    }

    private function admin(): User
    {
        config(['admin.require_two_factor' => false]);

        return User::factory()->create(['role' => 'admin']);
    }

    public function test_control_panel_shows_status_power_telemetry_and_console(): void
    {
        $user = User::factory()->billedIn()->create();
        $service = $this->vps($user, $this->node());

        $this->actingAs($user)->get(route('dashboard.vps'))->assertOk()->assertSee('vps101.example.net')->assertSee('Manage server');
        $this->get(route('dashboard.vps.show', $service))->assertOk()
            ->assertSee('Running')->assertSee('Simulated server (test mode)')->assertSee('Example figures')
            ->assertSee('vps101.example.net')->assertSee('203.0.113.')->assertSee('Mumbai, India')
            ->assertSee('Graceful reboot')->assertSee('Force power off')->assertSee('Launch HTML5 VNC console')
            ->assertSee('Ubuntu 24.04')->assertSee('Windows Server 2022')->assertDontSee('AlmaLinux 9') // only the node's templates
            ->assertSee('noindex', false);

        $json = $this->getJson(route('dashboard.vps.status', $service))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame('running', $json['state']);
        $this->assertSame(4, $json['cpu']['cores']);
        $this->assertSame('160 GB', $json['disk']['total']);

        $this->post(route('dashboard.vps.power', $service), ['action' => 'stop'])->assertRedirect(route('dashboard.vps.show', $service))->assertSessionHas('status');
        $this->assertSame('stopped', $this->getJson(route('dashboard.vps.status', $service))['state']);
        $this->post(route('dashboard.vps.power', $service), ['action' => 'start'])->assertSessionHas('status');
        $this->post(route('dashboard.vps.power', $service), ['action' => 'reboot'])->assertSessionHas('status');
        $this->post(route('dashboard.vps.power', $service), ['action' => 'format-disk'])->assertSessionHasErrors('action');
        $this->assertSame(['vps.reboot', 'vps.start', 'vps.stop'], AuditLog::where('action', 'like', 'vps.%')->orderBy('action')->pluck('action')->all());

        $this->post(route('dashboard.vps.console', $service))->assertOk()->assertSee('VNC console details')->assertSee('kvm1.example.net');
        $this->assertTrue(AuditLog::where('action', 'vps.console')->exists());
    }

    public function test_reinstall_and_password_reset_show_the_new_password_once(): void
    {
        $user = User::factory()->billedIn()->create();
        $node = $this->node();
        $service = $this->vps($user, $node);
        $key = $user->sshKeys()->create(['name' => 'Laptop', 'public_key' => self::ED25519, 'fingerprint' => SshKey::parse(self::ED25519)[1]]);

        $this->actingAs($user)->post(route('dashboard.vps.reinstall', $service), ['os' => 'debian-12'])->assertSessionHasErrors('confirm');
        $this->post(route('dashboard.vps.reinstall', $service), ['os' => 'almalinux-9', 'confirm' => '1'])->assertSessionHasErrors('os');

        $response = $this->post(route('dashboard.vps.reinstall', $service), ['os' => 'debian-12', 'confirm' => '1', 'ssh_keys' => [$key->id]])
            ->assertOk()->assertSee('New root password')->assertSee('Reinstall started');
        preg_match('/data-copy="([^"]{20})"/', $response->getContent(), $m);
        $password = html_entity_decode($m[1] ?? '');
        $this->assertSame(20, strlen($password));

        $vm = (new SimulatorDriver($node))->vm('101');
        $this->assertSame('debian-12', $vm['os']);
        $this->assertSame(hash('sha256', $password), $vm['password']);
        $this->assertSame(1, $vm['ssh_keys']);
        // Never stored or logged in clear.
        $this->get(route('dashboard.vps.show', $service))->assertDontSee($password);
        $this->assertStringNotContainsString($password, AuditLog::where('action', 'vps.reinstall')->sole()->toJson());
        $this->assertSame(0, DB::table('sessions')->where('payload', 'like', '%'.$password.'%')->count());

        $this->post(route('dashboard.vps.password', $service))->assertOk()->assertSee('The root password was changed');
        $this->assertNotSame(hash('sha256', $password), (new SimulatorDriver($node))->vm('101')['password']);

        // Panel refusal: friendly message, technical reason only in the audit log.
        $this->post(route('dashboard.vps.power', $service), ['action' => 'stop']);
        $this->post(route('dashboard.vps.password', $service))->assertRedirect()->assertSessionHas('error');
        $this->assertStringContainsString('must be running', AuditLog::where('action', 'vps.password_failed')->sole()->meta['error']);
    }

    public function test_other_accounts_unlinked_and_suspended_servers_are_refused(): void
    {
        $owner = User::factory()->billedIn()->create();
        $node = $this->node();
        $service = $this->vps($owner, $node);
        $stranger = User::factory()->billedIn()->create();

        foreach ([
            fn () => $this->get(route('dashboard.vps.show', $service)),
            fn () => $this->getJson(route('dashboard.vps.status', $service)),
            fn () => $this->post(route('dashboard.vps.power', $service), ['action' => 'stop']),
            fn () => $this->post(route('dashboard.vps.password', $service)),
        ] as $call) {
            $this->actingAs($stranger);
            $call()->assertNotFound();
        }

        $unlinked = $this->vps($owner, $node, ['vps_node_id' => null, 'vm_id' => null]);
        $this->actingAs($owner)->get(route('dashboard.vps.show', $unlinked))->assertNotFound();
        $node->update(['is_active' => false]);
        $this->get(route('dashboard.vps.show', $service))->assertNotFound();
        $node->update(['is_active' => true]);

        $service->update(['status' => 'suspended']);
        $this->get(route('dashboard.vps.show', $service))->assertOk()->assertSee('suspended');
        $this->post(route('dashboard.vps.power', $service), ['action' => 'start'])->assertForbidden();
        $this->post(route('dashboard.vps.reinstall', $service), ['os' => 'debian-12', 'confirm' => '1'])->assertForbidden();
        $this->post(route('dashboard.vps.console', $service))->assertForbidden();

        $this->get(route('dashboard.services.show', $service))->assertSee('Manage VPS');
    }

    public function test_ssh_key_manager_validates_dedupes_and_owns_keys(): void
    {
        $user = User::factory()->billedIn()->create();
        $this->actingAs($user)->from(route('dashboard.vps'));

        $this->post(route('dashboard.ssh-keys.store'), ['name' => 'Laptop', 'public_key' => self::ED25519."\n"])->assertSessionHas('status');
        $key = $user->sshKeys()->sole();
        $this->assertStringStartsWith('SHA256:', $key->fingerprint);
        $this->post(route('dashboard.ssh-keys.store'), ['name' => 'Again', 'public_key' => self::ED25519])->assertSessionHasErrorsIn('ssh', 'public_key');
        $this->post(route('dashboard.ssh-keys.store'), ['name' => 'Bad', 'public_key' => 'ssh-rsa notbase64!!'])->assertSessionHasErrorsIn('ssh', 'public_key');
        $this->post(route('dashboard.ssh-keys.store'), ['name' => 'Private', 'public_key' => "-----BEGIN OPENSSH PRIVATE KEY-----\nabc"])->assertSessionHasErrorsIn('ssh', 'public_key');
        // A key whose blob says a different type than its label is rejected.
        $this->post(route('dashboard.ssh-keys.store'), ['name' => 'Mismatch', 'public_key' => 'ssh-rsa AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl'])->assertSessionHasErrorsIn('ssh', 'public_key');
        $this->assertSame(1, $user->sshKeys()->count());

        $this->actingAs(User::factory()->create())->delete(route('dashboard.ssh-keys.destroy', $key))->assertNotFound();
        $this->actingAs($user)->delete(route('dashboard.ssh-keys.destroy', $key))->assertSessionHas('status');
        $this->assertSame(0, $user->sshKeys()->count());
    }

    public function test_virtualizor_driver_speaks_the_admin_api(): void
    {
        $node = $this->node(['driver' => 'virtualizor', 'credentials' => ['api_key' => 'VZKEY', 'api_pass' => 'VZPASS']]);
        $service = $this->vps(User::factory()->billedIn()->create(), $node);
        Http::fake(fn (HttpRequest $r) => match (true) {
            str_contains($r->url(), 'act=rebuild') => Http::response(['done' => 1]),
            isset($r['vs_status']) => Http::response(['status' => ['101' => ['status' => 1, 'used_cpu' => '12.5', 'used_ram' => 1024, 'used_bandwidth' => 50]]]),
            default => Http::response(['vs' => ['101' => ['hostname' => 'vz.myshop.in', 'ips' => ['198.51.100.7', '2001:db8::7'], 'os_name' => 'ubuntu-24.04', 'cores' => 2, 'ram' => 4096, 'space' => 80, 'bandwidth' => 2048]], 'done' => true]),
        });
        $vps = app(VpsManager::class);

        $status = $vps->status($service);
        $this->assertSame('running', $status->state);
        $this->assertSame(['198.51.100.7'], $status->ipv4);
        $this->assertSame(['2001:db8::7'], $status->ipv6);
        $this->assertSame(12.5, $status->cpuPercent);

        $this->assertTrue($vps->power($service, 'reboot')[0]);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'act=vs') && str_contains($r->url(), 'action=restart')
            && str_contains($r->url(), 'apikey=VZKEY') && str_contains($r->url(), 'vpsid=101'));

        [$ok, , $password] = $vps->reinstall($service, 'debian-12');
        $this->assertTrue($ok);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'act=rebuild') && $r['osid'] === 'debian-12-x86_64' && $r['newpass'] === $password);
    }

    public function test_proxmox_driver_uses_api_token_and_hides_what_it_cannot_do(): void
    {
        $node = $this->node(['driver' => 'proxmox', 'credentials' => ['token_id' => 'root@pam!portal', 'token_secret' => 'uuid-secret']]);
        $user = User::factory()->billedIn()->create();
        $service = $this->vps($user, $node, ['vm_id' => 'pve1/101']);
        Http::fake([
            '*/status/current' => Http::response(['data' => ['status' => 'running', 'name' => 'pve-vm', 'cpu' => 0.25, 'cpus' => 2, 'mem' => 1073741824, 'maxmem' => 4294967296, 'maxdisk' => 85899345920, 'netin' => 10, 'netout' => 20, 'uptime' => 3600]]),
            '*/config' => Http::response(['data' => ['name' => 'pve-vm', 'ostype' => 'l26', 'ipconfig0' => 'ip=198.51.100.9/24,gw=198.51.100.1']]),
            '*/status/shutdown' => Http::response(['data' => 'UPID:pve1:stop']),
        ]);

        $this->actingAs($user)->get(route('dashboard.vps.show', $service))->assertOk()
            ->assertSee('198.51.100.9')->assertDontSee('Launch HTML5 VNC console')->assertDontSee('modal-reinstall', false);
        $this->assertSame(25.0, app(VpsManager::class)->status($service)->cpuPercent);

        $this->post(route('dashboard.vps.power', $service), ['action' => 'stop'])->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api2/json/nodes/pve1/qemu/101/status/shutdown')
            && $r->header('Authorization')[0] === 'PVEAPIToken=root@pam!portal=uuid-secret');
    }

    public function test_solusvm_driver_posts_commands_and_reports_failures(): void
    {
        $node = $this->node(['driver' => 'solusvm', 'credentials' => ['api_id' => 'SVID', 'api_key' => 'SVKEY']]);
        $service = $this->vps(User::factory()->billedIn()->create(), $node);
        Http::fakeSequence('*command.php')
            ->push(['status' => 'success', 'statusmsg' => 'rebooted'])
            ->push(['status' => 'error', 'statusmsg' => 'Virtual server not found']);
        $vps = app(VpsManager::class);

        $this->assertTrue($vps->power($service, 'reboot')[0]);
        Http::assertSent(fn (HttpRequest $r) => $r['action'] === 'vserver-reboot' && $r['vserverid'] === '101' && $r['id'] === 'SVID' && $r['rdtype'] === 'json');

        [$ok, $message] = $vps->power($service, 'start');
        $this->assertFalse($ok);
        $this->assertStringNotContainsString('not found', $message);
        $this->assertStringContainsString('Virtual server not found', AuditLog::where('action', 'vps.start_failed')->sole()->meta['error']);
    }

    public function test_admin_manages_nodes_with_write_only_encrypted_credentials_and_links_services(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.vps-nodes'))->assertOk();
        $this->get(route('admin.vps-nodes.create'))->assertOk()->assertSee('Virtualizor')->assertSee('Proxmox VE')->assertSee('SolusVM');

        $this->post(route('admin.vps-nodes.store'), ['name' => 'VZ', 'driver' => 'virtualizor', 'hostname' => 'vz1.example.net', 'credentials' => ['virtualizor_api_key' => 'KEY1']])
            ->assertSessionHasErrors('credentials');
        $this->post(route('admin.vps-nodes.store'), [
            'name' => 'VZ', 'driver' => 'virtualizor', 'hostname' => 'vz1.example.net', 'is_active' => '1', 'verify_tls' => '1',
            'credentials' => ['virtualizor_api_key' => 'KEY1', 'virtualizor_api_pass' => 'PASS1', 'proxmox_token_id' => 'ignored'],
            'os_templates' => ['ubuntu-24.04' => '100', 'not-an-os' => '9'],
        ])->assertRedirect(route('admin.vps-nodes'));

        $node = VpsNode::sole();
        $this->assertSame(['api_key' => 'KEY1', 'api_pass' => 'PASS1'], $node->credentials);
        $this->assertSame(['ubuntu-24.04' => '100'], $node->os_templates);
        $raw = DB::table('vps_nodes')->value('credentials');
        $this->assertStringNotContainsString('KEY1', $raw);
        $this->get(route('admin.vps-nodes.edit', $node))->assertOk()->assertDontSee('KEY1')->assertDontSee('PASS1');

        // Blank keeps the stored secret; a new value replaces only that field.
        $this->put(route('admin.vps-nodes.update', $node), ['name' => 'VZ Mumbai', 'driver' => 'virtualizor', 'hostname' => 'vz1.example.net', 'credentials' => ['virtualizor_api_key' => '', 'virtualizor_api_pass' => 'PASS2']])
            ->assertRedirect();
        $this->assertEquals(['api_key' => 'KEY1', 'api_pass' => 'PASS2'], $node->fresh()->credentials);
        $this->assertStringNotContainsString('PASS2', AuditLog::where('action', 'vps_node.updated')->sole()->toJson());

        $service = Service::create(['user_id' => User::factory()->create()->id, 'plan_slug' => 'vps-dev-usa-launch', 'group' => 'vps', 'cycle' => 'monthly',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999]);
        $this->get(route('admin.vps-nodes'))->assertSee('#'.$service->id);
        $this->put(route('admin.vps-nodes.link', $service), ['vps_node_id' => $node->id, 'vm_id' => '42; rm -rf /'])->assertSessionHasErrors('vm_id');
        $this->put(route('admin.vps-nodes.link', $service), ['vps_node_id' => $node->id, 'vm_id' => '42'])->assertSessionHas('status');
        $this->assertSame('42', $service->fresh()->vm_id);
        $this->delete(route('admin.vps-nodes.destroy', $node))->assertSessionHas('error');

        Http::fake(['*' => Http::response('Forbidden', 403)]);
        $this->post(route('admin.vps-nodes.test', $node))->assertSessionHas('error');

        // Clients and non-admin staff never see nodes.
        $this->actingAs(User::factory()->create())->get(route('admin.vps-nodes'))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'support']))->get(route('admin.vps-nodes'))->assertForbidden();
    }

    public function test_the_simulator_is_refused_in_production(): void
    {
        $node = $this->node();
        $this->app['env'] = 'production';
        $this->assertArrayNotHasKey('simulator', VpsNode::drivers());
        $this->expectException(\InvalidArgumentException::class);
        app(VpsManager::class)->driver($node);
    }
}
