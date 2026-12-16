<?php

namespace Tests\Feature\Admin;

use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\User;
use Tests\Feature\Billing\BillingTestCase;

/** Owner 2026-12-16: old inactive servers (from WHMCS) are deleted in one go; ones still in use are kept. */
class InactiveServersTest extends BillingTestCase
{
    private function server(string $name, bool $active = false): Server
    {
        return Server::create(['name' => $name, 'module' => 'cpanel', 'hostname' => strtolower($name).'.example.com',
            'username' => 'root', 'credentials' => '', 'is_active' => $active]);
    }

    public function test_unused_inactive_servers_are_deleted_and_used_ones_kept(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $live = $this->server('Live', true);
        $old = $this->server('Orion');
        $busy = $this->server('Busy');
        $pinned = $this->server('Pinned');
        $client = User::factory()->billedIn()->create();
        $busy->services()->create(['user_id' => $client->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually', 'domain' => 'busy.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 100]);
        $gone = $old->services()->create(['user_id' => $client->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually', 'domain' => 'old.in', 'status' => 'terminated', 'currency' => 'INR', 'recurring_amount' => 100]);
        HostingPlan::query()->first()?->forceFill(['server_id' => $pinned->id])->save();

        $this->actingAs($admin)->get(route('admin.servers'))->assertOk()->assertSee('Delete unused inactive servers');
        $this->delete(route('admin.servers.destroy-inactive'))->assertRedirect(route('admin.servers'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Orion'));

        $this->assertModelMissing($old);
        $this->assertModelExists($live);
        $this->assertModelExists($busy);
        if (HostingPlan::where('server_id', $pinned->id)->exists()) {
            $this->assertModelExists($pinned);
        }
        $this->assertNull($gone->fresh()->server_id); // the old service record stays

        $this->actingAs(User::factory()->create(['role' => 'support']))->delete(route('admin.servers.destroy-inactive'))->assertForbidden();
    }
}
