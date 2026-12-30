<?php

namespace Tests\Feature\Vps;

use App\Models\AuditLog;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VpsNode;
use App\Services\Servers\ServerShell;
use App\Services\Servers\ServerShellException;
use App\Services\Servers\ServerShellFactory;
use App\Services\Virtualization\VpsManager;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Owner 2026-12-14: a VPS handed over with its root login gets a control panel over SSH (usage, reboot, password,
 * web console, force-restart ticket) until our own KVM node exists; then nodes carve VPS orders out of their size.
 */
class SshServerPanelTest extends BillingTestCase
{
    private const PLAN = 'vps-dev-in-launch'; // 2 vCPU, 3 GB RAM, 60 GB, India

    /** @var list<array{script: string, sudo: bool, password: ?string}> */
    public array $ran = [];

    public ?string $fail = null;

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(ServerShellFactory::class, new class($test) extends ServerShellFactory
        {
            public function __construct(private readonly SshServerPanelTest $test) {}

            public function make(Service $service, ?string $password = null): ServerShell
            {
                return new class($this->test, $password) implements ServerShell
                {
                    public function __construct(private readonly SshServerPanelTest $test, private readonly ?string $password) {}

                    public function run(string $script, int $timeout = 30, bool $sudo = false): array
                    {
                        if ($this->test->fail && ! ($this->password === 'Right#Pass99')) {
                            throw new ServerShellException($this->test->fail, 'fake '.$this->test->fail);
                        }
                        $this->test->ran[] = ['script' => $script, 'sudo' => $sudo, 'password' => $this->password];

                        return match (true) {
                            str_contains($script, '/proc/stat') => [0, implode("\n", [
                                'os=Ubuntu 24.04.1 LTS', 'host=server1.ravikumar.in', 'uptime=93784', 'cores=2', 'cpu_total=200', 'cpu_busy=50',
                                'mem_total=3221225472', 'mem_used=1073741824', 'disk_total=64424509440', 'disk_used=16106127360',
                                'io_read=1048576', 'io_write=2097152', 'net=5368709120', 'ip4=203.0.113.10', 'ip6=2001:db8::10', 'ip6=fe80::1',
                            ]), false],
                            str_contains($script, 'systemctl reboot') => [0, "queued\n", false],
                            str_contains($script, 'chpasswd') => [0, "changed\n", false],
                            str_contains($script, 'pwd') && ! str_contains($script, '__AH_PWD__') => [0, "/var/www\n", false],
                            str_contains($script, '__AH_PWD__') => [0, "Filesystem  Size\n/dev/vda1   60G\n\e[32mok\e[0m\n__AH_PWD__/root", false],
                            default => [0, "ok\n", false],
                        };
                    }
                };
            }
        });
    }

    private function server(User $user, array $attrs = []): Service
    {
        return Service::create($attrs + [
            'user_id' => $user->id, 'plan_slug' => self::PLAN, 'group' => 'vps', 'cycle' => 'monthly', 'domain' => 'server1.ravikumar.in',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 899, 'activated_at' => now(), 'next_due_at' => now()->addMonth(),
            'ip_address' => '203.0.113.10', 'username' => 'root', 'password' => 'Rt7#kqP2vLx9', 'provider_data' => ['vps' => ['port' => 22, 'os' => 'Ubuntu 24.04']],
        ]);
    }

    public function test_client_sees_live_usage_power_console_and_password_tools(): void
    {
        $user = User::factory()->billedIn()->create();
        $service = $this->server($user);

        $this->actingAs($user)->get(route('dashboard.servers.show', $service))->assertOk()
            ->assertSee('Running')->assertSee('Managed over SSH')->assertSee('Ubuntu 24.04.1 LTS')->assertSee('1d 2h')
            ->assertSee('25%')->assertSee('1.0 GB')->assertSee('3.0 GB')->assertSee('15.0 GB')->assertSee('5.0 GB')
            ->assertSee('Reboot')->assertSee('Force restart')->assertSee('Web console')->assertSee('Reset password')
            ->assertSee('ssh root@203.0.113.10')->assertDontSee('Rt7#kqP2vLx9');

        $json = $this->getJson(route('dashboard.servers.status', $service))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['running', 25.0, 2, ['2001:db8::10'], null], [$json['state'], (float) $json['cpu']['percent'], $json['cpu']['cores'], $json['ipv6'], $json['problem']]);

        // Reboot runs detached with sudo for non-root users; password reset sets and stores a new one, shown in the response.
        $this->post(route('dashboard.servers.reboot', $service))->assertRedirect(route('dashboard.servers.show', $service))->assertSessionHas('status');
        $this->assertTrue(collect($this->ran)->contains(fn ($r) => str_contains($r['script'], 'systemctl reboot') && $r['sudo']));

        $page = $this->post(route('dashboard.servers.password', $service))->assertOk()->assertSee('New password for root');
        $new = $service->fresh()->password;
        $this->assertNotSame('Rt7#kqP2vLx9', $new);
        $page->assertSee($new, false);
        $this->assertStringContainsString("'root:{$new}'", collect($this->ran)->firstWhere(fn ($r) => str_contains($r['script'], 'chpasswd'))['script']);

        $this->post(route('dashboard.servers.reveal', $service))->assertOk()->assertSee($new, false);

        // Web console: output without colour codes, the folder follows cd; commands are never written to the audit log.
        $out = $this->postJson(route('dashboard.servers.terminal', $service), ['command' => 'df -h', 'cwd' => '~'])->assertOk()->json();
        $this->assertSame([true, 0, '/root'], [$out['ok'], $out['exit'], $out['cwd']]);
        $this->assertSame("Filesystem  Size\n/dev/vda1   60G\nok", $out['output']);
        $this->assertStringContainsString("timeout -k 5 45 bash -c 'df -h'", end($this->ran)['script']);
        $cd = $this->postJson(route('dashboard.servers.terminal', $service), ['command' => 'cd /var/www', 'cwd' => '/root'])->json();
        $this->assertSame(['', '/var/www'], [$cd['output'], $cd['cwd']]);

        $this->assertSame(['server.password', 'server.reboot', 'server.terminal', 'server.terminal'],
            AuditLog::where('action', 'like', 'server.%')->orderBy('action')->pluck('action')->all());
        $this->assertStringNotContainsString('df -h', AuditLog::where('action', 'server.terminal')->get()->toJson());
        $this->assertStringNotContainsString($new, AuditLog::all()->toJson());
    }

    public function test_changed_password_unreachable_server_and_force_restart_ticket(): void
    {
        $user = User::factory()->billedIn()->create();
        $service = $this->server($user);

        // The client changed the password with passwd: the panel says so and takes the new one once it logs in.
        $this->fail = 'login';
        $this->actingAs($user)->get(route('dashboard.servers.show', $service))->assertOk()->assertSee('We could not log in to your server');
        $this->post(route('dashboard.servers.saved-password', $service), ['password' => 'Wrong#Pass1'])->assertSessionHas('error');
        $this->assertSame('Rt7#kqP2vLx9', $service->fresh()->password);
        $this->post(route('dashboard.servers.saved-password', $service), ['password' => 'Right#Pass99'])->assertSessionHas('status');
        $this->assertSame('Right#Pass99', $service->fresh()->password);

        // Not answering: reboot is refused with a plain message, and Force restart opens one urgent ticket for the team.
        $this->fail = 'unreachable';
        $this->get(route('dashboard.servers.show', $service))->assertSee('Your server is not answering');
        $this->post(route('dashboard.servers.reboot', $service))->assertSessionHas('error', fn ($m) => str_contains($m, 'not answering'));
        $this->assertFalse($this->postJson(route('dashboard.servers.terminal', $service), ['command' => 'uptime'])->json('ok'));

        $this->post(route('dashboard.servers.force-restart', $service), ['note' => 'Website down since 10 am']);
        $this->post(route('dashboard.servers.force-restart', $service))->assertRedirect(); // without a note too
        $ticket = Ticket::where('user_id', $user->id)->sole();
        $this->assertSame(['Force restart request: 203.0.113.10', 'high', $service->id], [$ticket->subject, $ticket->priority, $ticket->service_id]);
        $this->assertStringContainsString('Website down since 10 am', $ticket->messages()->first()->body);
    }

    public function test_only_the_owner_of_an_active_handed_over_server_gets_the_panel(): void
    {
        $owner = User::factory()->billedIn()->create();
        $service = $this->server($owner);
        $this->actingAs(User::factory()->billedIn()->create())->get(route('dashboard.servers.show', $service))->assertNotFound();

        $pending = $this->server($owner, ['status' => 'pending', 'ip_address' => null]);
        $this->actingAs($owner)->get(route('dashboard.servers.show', $pending))->assertNotFound();

        $service->update(['status' => 'suspended']);
        $this->get(route('dashboard.servers.show', $service))->assertOk()->assertSee('This server is suspended');
        $this->post(route('dashboard.servers.reboot', $service))->assertForbidden();
        $this->postJson(route('dashboard.servers.terminal', $service), ['command' => 'ls'])->assertForbidden();
    }

    public function test_dedicated_node_gives_out_vcpu_ram_and_disk_until_full(): void
    {
        $vps = app(VpsManager::class);
        $this->assertSame(['cores' => 2, 'ram' => 3, 'disk' => 60], $vps->planSize(self::PLAN));

        $small = VpsNode::create(['name' => 'Mumbai small', 'driver' => 'simulator', 'hostname' => 'kvm1.example.net', 'credentials' => [],
            'location' => 'Mumbai, India', 'is_active' => true, 'max_cores' => 4, 'max_ram_gb' => 6, 'max_disk_gb' => 1000]);
        $big = VpsNode::create(['name' => 'Mumbai big', 'driver' => 'simulator', 'hostname' => 'kvm2.example.net', 'credentials' => [],
            'location' => 'Mumbai, India', 'is_active' => true, 'max_cores' => 64, 'max_ram_gb' => 256, 'max_disk_gb' => 4000]);
        $user = User::factory()->create();
        foreach ([1, 2] as $vm) {
            $this->server($user, ['vps_node_id' => $small->id, 'vm_id' => (string) $vm, 'ip_address' => null]);
        }

        $this->assertSame(['cores' => 4, 'ram' => 6, 'disk' => 120], $small->allocated());
        $this->assertFalse($small->hasCapacity($vps->planSize(self::PLAN)));
        $this->assertTrue($big->hasCapacity($vps->planSize(self::PLAN)));
        $this->assertSame($big->id, $vps->pickNode($this->server($user, ['status' => 'pending', 'ip_address' => null]), '7')->id);

        config(['admin.require_two_factor' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.vps-nodes'))->assertOk()
            ->assertSee('Your own dedicated server for VPS')->assertSee('4 / 4 vCPU')->assertSee('6 / 6 GB RAM')->assertSee('120 / 1000 GB disk');
        $this->put(route('admin.vps-nodes.update', $big), ['name' => 'Mumbai big', 'driver' => 'simulator', 'hostname' => 'kvm2.example.net',
            'location' => 'Mumbai, India', 'is_active' => '1', 'max_cores' => 32, 'max_ram_gb' => 128, 'max_disk_gb' => ''])->assertSessionHasNoErrors();
        $this->assertSame([32, 128, null], [$big->fresh()->max_cores, $big->fresh()->max_ram_gb, $big->fresh()->max_disk_gb]);
    }
}
