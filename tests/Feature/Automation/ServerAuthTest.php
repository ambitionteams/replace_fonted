<?php

namespace Tests\Feature\Automation;

use App\Models\AuditLog;
use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Pricing\PricingService;
use App\Services\Provisioning\Provisioner;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

/** Blueprint §4: WHM root login (token or root password), "Load packages", the plan => package select, cPanel SSO. */
class ServerAuthTest extends BillingTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        $role = StaffRole::where('slug', 'administrator')->firstOrFail();
        $this->admin = User::factory()->create(['role' => 'admin', 'staff_role_id' => $role->id]);
    }

    private function whm(array $attrs = []): Server
    {
        return Server::create($attrs + [
            'name' => 'Mumbai 1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root',
            'auth_type' => 'token', 'credentials' => 'WHMTOKEN123', 'is_active' => true,
        ]);
    }

    private function listpkgs(): array
    {
        return ['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => ['pkg' => [['name' => 'ah_starter'], ['name' => 'ah_business'], ['name' => 'Default']]]];
    }

    public function test_whm_token_auth_and_loading_packages(): void
    {
        $server = $this->whm();
        Http::fake(['web1.example.net:2087/json-api/listpkgs*' => Http::response($this->listpkgs())]);

        $this->actingAs($this->admin)->post(route('admin.servers.packages', $server))->assertSessionHas('status');
        $this->assertSame(['ah_business', 'ah_starter', 'Default'], $server->fresh()->packages);
        $this->assertNotNull($server->fresh()->packages_loaded_at);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/json-api/listpkgs') && $r->header('Authorization') === ['whm root:WHMTOKEN123']);
        $this->assertTrue(AuditLog::where('action', 'server.packages_loaded')->exists());

        $this->get(route('admin.servers.edit', $server))->assertOk()->assertSee('ah_business')->assertSee('Load packages')->assertDontSee('WHMTOKEN123');
    }

    public function test_account_count_is_read_from_whm_and_shown_on_the_servers_list(): void
    {
        $server = $this->whm(['max_accounts' => 500]);
        Http::fake([
            '*json-api/listaccts*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => ['acct' => [
                ['user' => 'alpha', 'suspended' => 0], ['user' => 'beta', 'suspended' => 1], ['user' => 'gamma', 'suspended' => 0],
            ]]]),
            '*json-api/version*' => Http::response(['metadata' => ['result' => 1], 'data' => ['version' => '11.136.0.58']]),
        ]);

        $this->actingAs($this->admin)->get(route('admin.servers'))->assertOk()->assertSee('Refresh account count')->assertSee('Server count not read yet', false);

        $this->post(route('admin.servers.accounts', $server))->assertSessionHas('status', 'Mumbai 1: 3 accounts on the server (2 active, 1 suspended).');
        $this->assertSame(['total' => 3, 'active' => 2, 'suspended' => 1], $server->fresh()->account_stats);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/json-api/listaccts') && str_contains($r->url(), 'want=user%2Csuspended'));

        $this->get(route('admin.servers'))->assertSee('3 / 500 total')->assertSee('2 active')->assertSee('1 suspended')->assertSee('0 linked to clients here');

        // Test connection refreshes it too.
        $server->update(['account_stats' => null]);
        $this->post(route('admin.servers.test', $server))->assertSessionHas('status');
        $this->assertSame(3, $server->fresh()->account_stats['total']);
    }

    public function test_nameservers_are_read_from_whm_and_shown_on_the_servers_list(): void
    {
        $server = $this->whm(['nameservers' => ['old1.example.net']]);
        Http::fake([
            '*json-api/get_nameserver_config*' => Http::response(['metadata' => ['result' => 1], 'data' => ['nameservers' => ['NS1.Ambition.Example.', 'ns2.ambition.example', '', 'bad host!']]]),
            '*json-api/version*' => Http::response(['metadata' => ['result' => 1], 'data' => ['version' => '11.136.0.58']]),
        ]);

        $this->actingAs($this->admin)->get(route('admin.servers'))->assertSee('Check nameservers')->assertSee('old1.example.net')->assertSee('Typed in by staff');

        $this->post(route('admin.servers.nameservers', $server))->assertSessionHas('status', 'Mumbai 1 nameservers: ns1.ambition.example, ns2.ambition.example.');
        $this->assertSame(['ns1.ambition.example', 'ns2.ambition.example'], $server->fresh()->nameservers);
        $this->get(route('admin.servers'))->assertSee('ns2.ambition.example')->assertSee('From the panel')->assertDontSee('old1.example.net');

        // Test connection refreshes them too.
        $server->update(['nameservers' => null, 'nameservers_checked_at' => null]);
        $this->post(route('admin.servers.test', $server))->assertSessionHas('status');
        $this->assertSame(['ns1.ambition.example', 'ns2.ambition.example'], $server->fresh()->nameservers);
    }

    public function test_opening_the_servers_page_refreshes_counts_and_nameservers_in_the_background(): void
    {
        $server = $this->whm(['nameservers' => ['old1.example.net']]);
        $off = $this->whm(['name' => 'Old box', 'hostname' => 'old.example.net', 'is_active' => false]);
        $down = false;
        Http::fake([
            '*' => function () use (&$down) { return $down ? Http::response('down', 500) : null; },
            '*json-api/listaccts*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => ['acct' => [
                ['user' => 'a', 'suspended' => 0], ['user' => 'b', 'suspended' => 1], ['user' => 'c', 'suspended' => 0],
            ]]]),
            '*json-api/get_nameserver_config*' => Http::response(['metadata' => ['result' => 1], 'data' => ['nameservers' => ['ns1.ambition.example', 'ns2.ambition.example']]]),
        ]);

        // The page itself never waits for a panel: each active row carries its refresh URL.
        $this->actingAs($this->admin)->get(route('admin.servers'))->assertOk()
            ->assertSee(route('admin.servers.live', $server), false)->assertDontSee(route('admin.servers.live', $off), false);
        Http::assertNothingSent();

        $json = $this->postJson(route('admin.servers.live', $server))->assertOk()->assertJson(['error' => null])->json();
        $this->assertStringContainsString('3 total', $json['accounts']);
        $this->assertStringContainsString('1 suspended', $json['accounts']);
        $this->assertStringContainsString('ns2.ambition.example', $json['host']);
        $this->assertSame(['ns1.ambition.example', 'ns2.ambition.example'], $server->fresh()->nameservers);
        Http::assertSentCount(2);

        // Opened again within a minute: no second call to the panel.
        $this->postJson(route('admin.servers.live', $server))->assertOk();
        Http::assertSentCount(2);

        // A panel that fails shows the error on the row, keeps the saved figures and writes no audit line per visit.
        $this->travel(5)->minutes();
        $down = true;
        $json = $this->postJson(route('admin.servers.live', $server))->assertOk()->json();
        $this->assertNotNull($json['error']);
        $this->assertStringContainsString('3 total', $json['accounts']);
        $this->assertFalse(AuditLog::where('action', 'server.accounts_failed')->exists());

        // Support staff without servers.view cannot use it.
        $support = User::factory()->create(['role' => 'support', 'staff_role_id' => StaffRole::where('slug', 'support')->value('id')]);
        $this->actingAs($support)->postJson(route('admin.servers.live', $server))->assertForbidden();
    }
    public function test_log_in_to_whm_opens_a_one_time_session_without_the_root_login(): void
    {
        $server = $this->whm();
        Http::fake(['*json-api/create_user_session*' => Http::response(['metadata' => ['result' => 1], 'data' => ['url' => 'https://web1.example.net:2087/cpsess123/login/?session=root:abc']])]);

        $this->actingAs($this->admin)->get(route('admin.servers'))->assertSee('Log in to WHM')->assertSee(route('admin.servers.login', $server), false);
        $this->post(route('admin.servers.login', $server))->assertRedirect('https://web1.example.net:2087/cpsess123/login/?session=root:abc');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'service=whostmgrd') && str_contains($r->url(), 'user=root'));
        $this->assertTrue(AuditLog::where('action', 'server.login')->exists());

        $da = $this->whm(['name' => 'DA', 'module' => 'directadmin', 'hostname' => 'da.example.net']);
        $this->post(route('admin.servers.login', $da))->assertNotFound();
    }

    public function test_whm_root_password_uses_basic_auth_and_is_never_shown(): void
    {
        Http::fake([
            '*json-api/version*' => Http::response(['metadata' => ['result' => 1], 'data' => ['version' => '11.120.0.5']]),
            '*json-api/listpkgs*' => Http::response($this->listpkgs()),
        ]);
        $this->actingAs($this->admin);

        $this->post(route('admin.servers.store'), [
            'name' => 'Mumbai 2', 'module' => 'cpanel', 'hostname' => 'web2.example.net', 'username' => 'root',
            'auth_type' => 'password', 'credentials' => 'R00t-Secret!', 'is_active' => '1', 'verify_tls' => '1',
        ])->assertRedirect(route('admin.servers'));
        $server = Server::where('name', 'Mumbai 2')->sole();
        $this->assertTrue($server->usesPassword());
        $this->assertNotSame('R00t-Secret!', $server->getRawOriginal('credentials')); // encrypted at rest

        $this->post(route('admin.servers.test', $server))->assertSessionHas('status');
        $this->post(route('admin.servers.packages', $server))->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'web2.example.net:2087/json-api/version')
            && $r->header('Authorization') === ['Basic '.base64_encode('root:R00t-Secret!')]);

        $this->get(route('admin.servers.edit', $server))->assertOk()->assertDontSee('R00t-Secret!')->assertSee('Switch to an API token');
        $this->get(route('admin.servers'))->assertOk()->assertSee('Root password sign-in');
        $this->assertFalse(AuditLog::where('meta', 'like', '%R00t-Secret%')->exists());

        // Switching back to a token needs the new token; blank keeps the stored secret only when the method is unchanged.
        $form = ['name' => 'Mumbai 2', 'module' => 'cpanel', 'hostname' => 'web2.example.net', 'username' => 'root', 'is_active' => '1'];
        $this->put(route('admin.servers.update', $server), $form + ['auth_type' => 'token', 'credentials' => ''])->assertSessionHasErrors('credentials');
        $this->put(route('admin.servers.update', $server), $form + ['auth_type' => 'password', 'credentials' => ''])->assertSessionHasNoErrors();
        $this->assertSame('R00t-Secret!', $server->fresh()->credentials);
        $this->put(route('admin.servers.update', $server), $form + ['auth_type' => 'token', 'credentials' => 'NEWTOKEN'])->assertSessionHasNoErrors();
        $this->assertFalse($server->fresh()->usesPassword());
    }

    public function test_one_click_cpanel_login_works_with_root_password_auth(): void
    {
        $server = $this->whm(['auth_type' => 'password', 'credentials' => 'R00t-Secret!']);
        HostingPlan::where('slug', 'shared-plus')->update(['server_module' => 'cpanel', 'server_package' => 'ah_business']);
        $user = User::factory()->billedIn()->create();
        $service = Service::create([
            'user_id' => $user->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually', 'domain' => 'myshop.in',
            'status' => 'active', 'currency' => 'INR', 'server_id' => $server->id, 'username' => 'myshop',
            'recurring_amount' => app(PricingService::class)->quote('shared-plus', 'annually', 'INR')['renewal'], 'next_due_at' => now()->addYear(),
        ]);
        Http::fake(['*create_user_session*' => Http::response(['metadata' => ['result' => 1], 'data' => ['url' => 'https://web1.example.net:2083/cpsess9/login/?session=y']])]);

        $this->actingAs($user)->post(route('dashboard.services.sso', $service))->assertRedirect('https://web1.example.net:2083/cpsess9/login/?session=y');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'create_user_session') && str_contains($r->url(), 'user=myshop')
            && $r->header('Authorization') === ['Basic '.base64_encode('root:R00t-Secret!')]);
    }

    public function test_directadmin_packages_and_the_pricing_select(): void
    {
        $da = Server::create(['name' => 'DA Delhi', 'module' => 'directadmin', 'hostname' => 'da1.example.net', 'username' => 'admin',
            'auth_type' => 'password', 'credentials' => 'LOGINKEY', 'ip_address' => '203.0.113.5', 'is_active' => true]);
        // First answer: two packages; second: a panel error.
        Http::fake(['da1.example.net:2222/CMD_API_PACKAGES_USER*' => Http::sequence()->push('list[]=da_starter&list[]=da_pro')->push('error=1&text=Access denied')]);
        $this->actingAs($this->admin)->post(route('admin.servers.packages', $da))->assertSessionHas('status');
        $this->assertSame(['da_pro', 'da_starter'], $da->fresh()->packages);
        Http::assertSent(fn (HttpRequest $r) => $r->header('Authorization') === ['Basic '.base64_encode('admin:LOGINKEY')]);

        $plan = HostingPlan::where('slug', 'shared-plus')->firstOrFail();
        $plan->update(['server_module' => 'directadmin', 'server_package' => 'da_pro']);
        $other = HostingPlan::where('slug', 'shared-starter')->firstOrFail();
        $other->update(['server_module' => null, 'server_package' => null]);

        // The plan page lists the packages of the panel's servers, with the plan's own package picked.
        $this->get(route('admin.pricing.plan', $plan))->assertOk()->assertSee('<select id="p-package"', false)
            ->assertSee('<option value="da_pro" selected', false)->assertSee('<option value="da_starter"', false)->assertSee('Reload packages from DA Delhi');
        $this->get(route('admin.pricing.plan', $other))->assertOk()->assertSee('value="manual" class="ui-radio mt-0.5" data-setup-mode checked', false);

        // A panel error is shown and the old list is kept.
        $this->post(route('admin.servers.packages', $da))->assertSessionHas('error');
        $this->assertSame(['da_pro', 'da_starter'], $da->fresh()->packages);

        // Staff without servers.manage cannot load packages.
        $managed = StaffRole::where('slug', 'managed')->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => $managed->legacyRole(), 'staff_role_id' => $managed->id]))
            ->post(route('admin.servers.packages', $da))->assertForbidden();
        $this->assertSame('directadmin', app(Provisioner::class)->automation(Service::make(['plan_slug' => 'shared-plus']))['module']);
    }
}
