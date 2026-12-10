<?php

namespace Tests\Feature\Vps;

use App\Models\AuditLog;
use App\Models\HostingPlan;
use App\Models\Service;
use App\Models\SshKey;
use App\Models\User;
use App\Models\VpsNode;
use App\Services\Pricing\PricingService;
use App\Services\Provisioning\Provisioner;
use App\Services\Virtualization\VpsManager;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

class KvmDriverTest extends BillingTestCase
{
    private const PLAN = 'vps-dev-in-launch';

    private const ED25519 = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl asha@laptop';

    private function kvmNode(array $attrs = []): VpsNode
    {
        return VpsNode::create($attrs + [
            'name' => 'Mumbai Self-Hosted KVM',
            'driver' => 'kvm',
            'hostname' => 'kvm-in1.example.net',
            'port' => 8443,
            'credentials' => ['api_token' => 'KVM-SECRET-TOKEN'],
            'verify_tls' => true,
            'location' => 'Mumbai, India',
            'is_active' => true,
            'os_templates' => ['ubuntu-24.04' => 'ubuntu-24.04', 'debian-12' => 'debian-12'],
            'create_options' => [
                'bridge' => 'br0',
                'storage_pool' => 'nvme',
                'ip_pool' => 'dhcp',
                'vnc_public_url' => 'https://vnc.example.net:6080',
            ],
        ]);
    }

    private function admin(): User
    {
        config(['admin.require_two_factor' => false]);

        return User::factory()->create(['role' => 'admin']);
    }

    public function test_kvm_driver_full_provisioning_and_client_control_lifecycle(): void
    {
        HostingPlan::where('slug', self::PLAN)->update([
            'server_module' => Provisioner::VPS_MODULE,
            'server_package' => 'kvm=default',
        ]);

        $node = $this->kvmNode();
        $user = User::factory()->billedIn()->create();
        $key = $user->sshKeys()->create([
            'name' => 'Workstation',
            'public_key' => self::ED25519,
            'fingerprint' => SshKey::parse(self::ED25519)[1],
        ]);

        $service = Service::create([
            'user_id' => $user->id,
            'plan_slug' => self::PLAN,
            'group' => 'vps',
            'cycle' => 'monthly',
            'domain' => 'app.myshop.in',
            'status' => 'active',
            'currency' => 'INR',
            'recurring_amount' => app(PricingService::class)->quote(self::PLAN, 'monthly', 'INR')['renewal'],
            'activated_at' => now(),
            'next_due_at' => now()->addMonth(),
        ]);

        Http::fake([
            'https://kvm-in1.example.net:8443/api/v1/health' => Http::response(['ok' => true, 'hostname' => 'kvm-in1']),
            'https://kvm-in1.example.net:8443/api/v1/vms' => Http::response(['vm_id' => 'vm-9a8b7c6d', 'ip' => '203.0.113.42']),
            'https://kvm-in1.example.net:8443/api/v1/vms/vm-9a8b7c6d/status' => Http::response([
                'state' => 'running',
                'hostname' => 'app.myshop.in',
                'ipv4' => ['203.0.113.42'],
                'ipv6' => ['2001:db8::42'],
                'os' => 'Ubuntu 24.04 LTS',
                'cpu_percent' => 14.2,
                'cpu_cores' => 2,
                'ram_used' => 1073741824,
                'ram_total' => 3221225472,
                'disk_used' => 10737418240,
                'disk_total' => 64424509440,
                'disk_read' => 4096,
                'disk_write' => 8192,
                'bandwidth_used' => 52428800,
                'bandwidth_period' => 'Since last boot',
                'uptime' => 1200,
            ]),
            'https://kvm-in1.example.net:8443/api/v1/vms/vm-9a8b7c6d/power' => Http::response(['ok' => true]),
            'https://kvm-in1.example.net:8443/api/v1/vms/vm-9a8b7c6d/reinstall' => Http::response(['ok' => true]),
            'https://kvm-in1.example.net:8443/api/v1/vms/vm-9a8b7c6d/password' => Http::response(['ok' => true]),
            'https://kvm-in1.example.net:8443/api/v1/vms/vm-9a8b7c6d/console' => Http::response([
                'host' => 'kvm-in1.example.net',
                'port' => 5903,
                'password' => 'vnc-secret-123',
            ]),
            'https://kvm-in1.example.net:8443/api/v1/vms/vm-9a8b7c6d/suspend' => Http::response(['ok' => true]),
            'https://kvm-in1.example.net:8443/api/v1/vms/vm-9a8b7c6d/unsuspend' => Http::response(['ok' => true]),
            'https://kvm-in1.example.net:8443/api/v1/vms/vm-9a8b7c6d/resize' => Http::response(['ok' => true]),
            'https://kvm-in1.example.net:8443/api/v1/vms/vm-9a8b7c6d' => Http::response(['ok' => true]),
        ]);

        $vps = app(VpsManager::class);
        $vps->driver($node)->testConnection();

        $created = $vps->provision($service, 'kvm=default');
        $this->assertSame('vm-9a8b7c6d', $created->vmId);
        $this->assertSame('203.0.113.42', $created->ipAddress);
        $service->refresh();
        $this->assertSame('vm-9a8b7c6d', $service->vm_id);
        $this->assertSame($node->id, $service->vps_node_id);

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://kvm-in1.example.net:8443/api/v1/vms'
            && $r->hasHeader('Authorization', 'Bearer KVM-SECRET-TOKEN')
            && $r['bridge'] === 'br0'
            && $r['storage_pool'] === 'nvme'
            && $r['cores'] === 2
            && $r['ssh_keys'] === [self::ED25519]);

        // Client portal renders telemetry, noVNC console button, password reset & OS reinstall.
        $this->actingAs($user)->get(route('dashboard.vps.show', $service))
            ->assertOk()
            ->assertSee('203.0.113.42')
            ->assertSee('14.2%')
            ->assertSee('Launch HTML5 VNC console')
            ->assertSee('Reinstall OS')
            ->assertSee('Reset root password');

        $this->post(route('dashboard.vps.power', $service), ['action' => 'reboot'])->assertSessionHas('status');

        $reinstallRes = $this->post(route('dashboard.vps.reinstall', $service), [
            'os' => 'debian-12',
            'confirm' => '1',
            'ssh_keys' => [$key->id],
        ])->assertOk()->assertSee('New root password');
        preg_match('/data-copy="([^"]{20})"/', $reinstallRes->getContent(), $m);
        $newPassword = html_entity_decode($m[1] ?? '');
        $this->assertSame(20, strlen($newPassword));
        $this->assertStringNotContainsString($newPassword, AuditLog::where('action', 'vps.reinstall')->latest('id')->first()->toJson());

        $this->post(route('dashboard.vps.password', $service))->assertOk()->assertSee('The root password was changed');

        $this->post(route('dashboard.vps.console', $service))
            ->assertRedirect('https://vnc.example.net:6080/vnc.html?autoconnect=true&port=5903&password=vnc-secret-123');

        $vps->lifecycle($service, 'suspend');
        $vps->lifecycle($service, 'unsuspend');
        $vps->resize($service, 'kvm=default', self::PLAN);
        $vps->lifecycle($service, 'terminate');

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/api/v1/vms/vm-9a8b7c6d'));
    }

    public function test_admin_can_create_and_edit_self_hosted_kvm_node_with_encrypted_token(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.vps-nodes.create'))
            ->assertOk()
            ->assertSee('Self-Hosted KVM (License-Free)')
            ->assertSee('KVM Agent API token');

        $this->post(route('admin.vps-nodes.store'), [
            'name' => 'Delhi KVM 1',
            'driver' => 'kvm',
            'hostname' => 'kvm-del1.example.net',
            'port' => 8443,
            'location' => 'Delhi, India',
            'is_active' => '1',
            'verify_tls' => '1',
            'credentials' => ['kvm_api_token' => 'TOKEN-ABC-123'],
            'os_templates' => ['ubuntu-24.04' => 'ubuntu-24.04'],
            'create_options' => ['kvm_bridge' => 'br0', 'kvm_storage_pool' => 'default'],
        ])->assertRedirect(route('admin.vps-nodes'));

        $node = VpsNode::where('driver', 'kvm')->sole();
        $this->assertSame(['api_token' => 'TOKEN-ABC-123'], $node->credentials);
        $this->assertSame(['bridge' => 'br0', 'storage_pool' => 'default'], $node->create_options);
        $raw = DB::table('vps_nodes')->where('id', $node->id)->value('credentials');
        $this->assertStringNotContainsString('TOKEN-ABC-123', $raw);

        $this->get(route('admin.vps-nodes.edit', $node))->assertOk()->assertDontSee('TOKEN-ABC-123');
    }

    public function test_proxmox_optional_console_proxy_and_reinstall_work_when_configured(): void
    {
        $node = VpsNode::create([
            'name' => 'Mumbai Proxmox',
            'driver' => 'proxmox',
            'hostname' => 'pve1.example.net',
            'port' => 8006,
            'credentials' => ['token_id' => 'root@pam!api', 'token_secret' => 'pve-secret'],
            'verify_tls' => true,
            'location' => 'Mumbai, India',
            'is_active' => true,
            'os_templates' => ['debian-12' => 'pve1/9002'],
            'create_options' => [
                'vnc_proxy_url' => 'https://pve-vnc.example.net',
                'allow_reinstall' => '1',
            ],
        ]);

        $user = User::factory()->billedIn()->create();
        $service = Service::create([
            'user_id' => $user->id,
            'plan_slug' => self::PLAN,
            'group' => 'vps',
            'cycle' => 'monthly',
            'domain' => 'pve.myshop.in',
            'status' => 'active',
            'currency' => 'INR',
            'recurring_amount' => 999,
            'activated_at' => now(),
            'next_due_at' => now()->addMonth(),
            'vps_node_id' => $node->id,
            'vm_id' => 'pve1/105',
        ]);

        Http::fake([
            '*/status/current' => Http::response(['data' => ['status' => 'running', 'name' => 'pve.myshop.in', 'cpu' => 0.1, 'cpus' => 2, 'mem' => 512000000, 'maxmem' => 2048000000, 'maxdisk' => 42949672960, 'uptime' => 100]]),
            '*/config' => Http::response(['data' => ['name' => 'pve.myshop.in', 'cores' => 2, 'memory' => 3072, 'ipconfig0' => 'ip=dhcp']]),
            '*/vncproxy' => Http::response(['data' => ['port' => 5901, 'ticket' => 'PVEVNC-TICKET']]),
            '*/status/stop' => Http::response(['data' => 'UPID:pve1:stop']),
            '*/qemu/105*' => Http::response(['data' => 'UPID:pve1:delete']),
            '*/qemu/9002/clone' => Http::response(['data' => 'UPID:pve1:clone']),
            '*/tasks/*/status' => Http::response(['data' => ['status' => 'stopped', 'exitstatus' => 'OK']]),
            '*/status/start' => Http::response(['data' => 'UPID:pve1:start']),
        ]);

        $this->actingAs($user)->get(route('dashboard.vps.show', $service))
            ->assertOk()
            ->assertSee('Launch HTML5 VNC console')
            ->assertSee('Reinstall OS');

        [$console, $err] = app(VpsManager::class)->console($service);
        $this->assertSame('', $err);
        $this->assertNotNull($console);
        $this->assertStringContainsString('https://pve-vnc.example.net/?', (string) $console->url);
        $this->assertStringContainsString('PVEVNC-TICKET', (string) $console->url);

        [$ok, , $pwd] = app(VpsManager::class)->reinstall($service, 'debian-12');
        $this->assertTrue($ok);
        $this->assertSame(20, strlen((string) $pwd));
    }
}
