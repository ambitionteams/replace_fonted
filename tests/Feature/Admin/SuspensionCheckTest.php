<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Server;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Provisioning\Provisioner;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

/** Suspended here must mean suspended on the server (owner 2026-12-30): imported WHMCS services had only the status. */
class SuspensionCheckTest extends BillingTestCase
{
    private function staff(string $role = 'administrator'): User
    {
        config(['admin.require_two_factor' => false]);

        return User::factory()->create(['role' => $role === 'administrator' ? 'admin' : 'support', 'staff_role_id' => StaffRole::where('slug', $role)->firstOrFail()->id]);
    }

    private function server(string $module = 'cpanel'): Server
    {
        return Server::create(['name' => 'Mumbai 1', 'module' => $module, 'hostname' => 'web1.example.net', 'username' => 'root', 'auth_type' => 'token', 'credentials' => 'TOKEN', 'is_active' => true]);
    }

    private function service(Server $server, string $username, string $status = 'suspended', array $more = []): Service
    {
        $service = new Service;
        $service->forceFill($more + [
            'user_id' => User::factory()->create()->id, 'plan_slug' => 'shared-business', 'group' => 'shared', 'cycle' => 'monthly', 'status' => $status,
            'currency' => 'INR', 'recurring_amount' => 100, 'server_id' => $server->id, 'username' => $username, 'domain' => $username.'.in',
            'activated_at' => now()->subYear(), 'next_due_at' => now()->subMonth(), 'legacy_whmcs_service_id' => random_int(1000, 99999999),
        ])->saveQuietly();

        return $service;
    }

    private function fakeWhm(array $accounts): void
    {
        Http::fake([
            '*json-api/listaccts*' => Http::response(['metadata' => ['result' => 1], 'data' => ['acct' => collect($accounts)->map(fn ($s, $u) => ['user' => $u, 'suspended' => $s])->values()->all()]]),
            '*json-api/unsuspendacct*' => Http::response(['metadata' => ['result' => 1], 'data' => []]),
            '*json-api/suspendacct*' => Http::response(['metadata' => ['result' => 1], 'data' => []]),
        ]);
    }

    private function suspendCalls(string $function = '/suspendacct'): array
    {
        return Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), $function))->map(fn ($pair) => $pair[0]['user'])->values()->all();
    }

    public function test_the_page_lists_the_differences_and_changes_nothing(): void
    {
        $server = $this->server();
        $this->service($server, 'running1');
        $this->service($server, 'already1');
        $this->service($server, 'ahead1', more: ['next_due_at' => now()->addMonth()]);
        $this->service($server, 'stopped1', 'active');
        $this->service($server, 'gone1', 'active');
        $this->fakeWhm(['running1' => 0, 'already1' => 1, 'ahead1' => 0, 'stopped1' => 1]);

        $this->actingAs($this->staff())->get(route('admin.servers.suspensions'))->assertOk()->assertSee('Mumbai 1');
        Http::assertNothingSent();

        $page = $this->get(route('admin.servers.suspensions', ['server' => $server->id]))->assertOk()
            ->assertSee('still running on the server (2)')->assertSee('Not overdue: check first')
            ->assertSee('Active here, suspended on the server (1)')->assertSee('Not found on this server (1)');
        $this->assertStringNotContainsString('already1', $page->getContent());
        $this->assertSame([], $this->suspendCalls());
    }

    public function test_ticked_accounts_are_suspended_on_the_server_once(): void
    {
        $server = $this->server();
        $run = $this->service($server, 'running1', more: ['suspension_reason' => 'Overdue on Payment']);
        $done = $this->service($server, 'already1');
        $paid = $this->service($server, 'paid1', 'active');
        $other = $this->service(Server::create(['name' => 'Other', 'module' => 'cpanel', 'hostname' => 'web2.example.net', 'username' => 'root', 'credentials' => 'T', 'is_active' => true]), 'other1');
        $this->fakeWhm(['running1' => 0, 'already1' => 1, 'paid1' => 0, 'other1' => 0]);

        $this->actingAs($this->staff())->post(route('admin.servers.suspensions.apply', $server), ['do' => 'suspend', 'ids' => [$run->id, $done->id, $paid->id, $other->id]])->assertSessionHas('status');

        $this->assertSame(['running1'], $this->suspendCalls());
        $this->assertSame(['suspended', 'Overdue on Payment'], [$run->fresh()->status, $run->fresh()->suspension_reason]);
        $this->assertSame('active', $paid->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'service.suspended_on_server')->count());
    }

    public function test_suspend_on_an_imported_suspended_service_reaches_the_server_and_errors_are_kept(): void
    {
        $server = $this->server();
        $service = $this->service($server, 'running1');
        $missing = $this->service($server, 'gone1');
        $this->fakeWhm(['running1' => 0]);
        $provisioner = app(Provisioner::class);

        $this->assertTrue($provisioner->suspend($service, 'Order cancelled'));
        $this->assertSame(['running1'], $this->suspendCalls());
        $this->assertFalse($provisioner->suspend($missing, 'Order cancelled'));
        $this->assertStringContainsString('no account gone1', $missing->fresh()->provisioning_error);
    }

    public function test_directadmin_accounts_are_read_one_by_one(): void
    {
        $server = $this->server('directadmin');
        Http::fake([
            '*CMD_API_SHOW_USERS*' => Http::response('list[]=run1&list[]=stop1&list[]=someoneelse'),
            '*CMD_API_SHOW_USER_CONFIG*' => fn (HttpRequest $r) => Http::response('username='.$r['user'].'&suspended='.($r['user'] === 'stop1' ? 'yes' : 'no')),
        ]);

        $this->assertSame(['run1' => false, 'stop1' => true], app(Provisioner::class)->driver($server)->suspensions(['run1', 'stop1', 'gone1']));
    }

    public function test_only_staff_who_manage_services_get_in(): void
    {
        $server = $this->server();
        $service = $this->service($server, 'running1');
        Http::fake();
        $this->actingAs(User::factory()->create())->get(route('admin.servers.suspensions'))->assertNotFound();
        $this->actingAs($this->staff('sales'))->get(route('admin.servers.suspensions'))->assertForbidden();
        $this->post(route('admin.servers.suspensions.apply', $server), ['do' => 'suspend', 'ids' => [$service->id]])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_all_found_services_are_suspended_or_unsuspended_in_one_press(): void
    {
        $server = $this->server();
        $names = ['aa1', 'aa2', 'aa3', 'aa4', 'aa5'];
        foreach ($names as $n) {
            $this->service($server, $n);
        }
        $other = $this->service($server, 'zz1');
        $pending = $this->service($server, 'aa9', 'pending');
        $this->fakeWhm(array_fill_keys([...$names, 'zz1'], 0));
        $this->actingAs($this->staff());

        $this->get(route('admin.services', ['q' => 'aa']))->assertOk()->assertSee('Select all 5 found');
        $this->get(route('admin.services'))->assertOk()->assertDontSee('found, on every page');

        $this->post(route('admin.services.bulk', ['q' => 'aa']), ['bulk_action' => 'suspend', 'all' => 1])->assertSessionHas('status');
        $this->assertEqualsCanonicalizing($names, $this->suspendCalls());
        $this->assertSame('pending', $pending->fresh()->status);

        $this->post(route('admin.services.bulk', ['q' => 'aa', 'status' => 'suspended']), ['bulk_action' => 'unsuspend', 'all' => 1])->assertSessionHas('status');
        $this->assertEqualsCanonicalizing($names, $this->suspendCalls('/unsuspendacct'));
        $this->assertSame(5, Service::where('username', 'like', 'aa%')->where('status', 'active')->count());
        $this->assertSame('suspended', $other->fresh()->status);
    }

    public function test_all_without_a_search_and_nothing_ticked_are_refused(): void
    {
        $service = $this->service($this->server(), 'aa1', 'active');
        Http::fake();
        $this->actingAs($this->staff());
        $this->post(route('admin.services.bulk'), ['bulk_action' => 'suspend', 'all' => 1])->assertSessionHas('error');
        $this->post(route('admin.services.bulk', ['page' => 2]), ['bulk_action' => 'suspend', 'all' => 1])->assertSessionHas('error');
        $this->post(route('admin.services.bulk'), ['bulk_action' => 'suspend'])->assertSessionHasErrors('ids');
        $this->assertSame('active', $service->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_active_here_but_suspended_there_is_unsuspended_and_a_running_account_is_no_error(): void
    {
        $server = $this->server();
        $stopped = $this->service($server, 'stopped1', 'active');
        $running = $this->service($server, 'running1');
        Http::fake([
            '*json-api/listaccts*' => Http::response(['metadata' => ['result' => 1], 'data' => ['acct' => [['user' => 'stopped1', 'suspended' => 1], ['user' => 'running1', 'suspended' => 0]]]]),
            '*json-api/unsuspendacct*' => fn (HttpRequest $r) => Http::response(['metadata' => $r['user'] === 'running1' ? ['result' => 0, 'reason' => 'not suspended'] : ['result' => 1], 'data' => []]),
        ]);
        $this->actingAs($this->staff())->post(route('admin.servers.suspensions.apply', $server), ['do' => 'unsuspend', 'ids' => [$stopped->id, $running->id]])->assertSessionHas('status');
        $this->assertSame(['stopped1'], $this->suspendCalls('/unsuspendacct'));

        $this->assertTrue(app(Provisioner::class)->unsuspend($running));
        $this->assertSame('active', $running->fresh()->status);
    }
}
