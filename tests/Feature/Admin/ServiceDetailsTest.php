<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Server;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

/** Owner 2026-12-16: WHMCS-style product details on a service (assign server + username, plan, status, change package). */
class ServiceDetailsTest extends BillingTestCase
{
    public function test_staff_assign_a_server_change_the_plan_and_the_package_on_the_server(): void
    {
        config(['admin.require_two_factor' => false]);
        $server = Server::create(['name' => 'CentreServer', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root',
            'credentials' => 'WHMTOKEN123', 'is_active' => true, 'packages' => ['ah_starter', 'ah_business']]);
        $client = User::factory()->create(['role' => 'client']);
        $service = Service::create(['user_id' => $client->id, 'plan_slug' => 'shared-starter', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'richesx.site', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999, 'next_due_at' => now()->addYear()]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.services.show', $service))->assertOk()
            ->assertSee('Product details')->assertSee('CentreServer')->assertSee('ah_business')->assertSee('Change package');

        // Record only: server + username assigned, plan changed, nothing sent to the server.
        Http::fake(['*' => Http::response(['metadata' => ['result' => 1]])]);
        $this->put(route('admin.services.details', $service), [
            'plan_slug' => 'shared-plus', 'server_id' => $server->id, 'domain' => 'Richesx.site', 'username' => 'richesxs',
            'ip_address' => '', 'status' => 'active', 'password' => 'Panel12345',
        ])->assertRedirect(route('admin.services.show', $service))->assertSessionHas('status');
        Http::assertNothingSent();
        $service->refresh();
        $this->assertSame([$server->id, 'richesxs', 'shared-plus', 'richesx.site'], [$service->server_id, $service->username, $service->plan_slug, $service->domain]);
        $this->assertSame('Panel12345', $service->password);
        $log = AuditLog::where('action', 'service.details_updated')->latest('id')->first();
        $this->assertStringNotContainsString('Panel12345', json_encode($log->meta));

        // Change package on the server (WHM changepackage) and the page never shows the saved password.
        $this->put(route('admin.services.details', $service), [
            'plan_slug' => 'shared-plus', 'server_id' => $server->id, 'domain' => 'richesx.site', 'username' => 'richesxs',
            'status' => 'active', 'push_package' => '1', 'server_package' => 'ah_business',
        ])->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'changepackage') && $r['user'] === 'richesxs' && $r['pkg'] === 'ah_business');
        $this->assertSame('Panel12345', $service->fresh()->password); // blank password keeps the saved one
        $this->get(route('admin.services.show', $service))->assertDontSee('Panel12345');

        // A push without a server is refused; a status change is stamped.
        $this->put(route('admin.services.details', $service), ['plan_slug' => 'shared-plus', 'server_id' => '', 'username' => '', 'status' => 'active', 'push_package' => '1', 'server_package' => 'ah_business'])
            ->assertSessionHasErrors('server_id', null, 'details');
        $this->put(route('admin.services.details', $service), ['plan_slug' => 'shared-plus', 'server_id' => $server->id, 'username' => 'richesxs', 'status' => 'suspended']);
        $this->assertNotNull($service->fresh()->suspended_at);

        // Support staff (no services.manage) cannot edit.
        $support = User::factory()->create(['role' => 'support', 'staff_role_id' => StaffRole::where('slug', 'support')->value('id')]);
        $this->actingAs($support)->put(route('admin.services.details', $service), ['plan_slug' => 'shared-plus', 'status' => 'active'])->assertForbidden();
    }
}
