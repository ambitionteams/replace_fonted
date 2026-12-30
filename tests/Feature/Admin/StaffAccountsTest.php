<?php

namespace Tests\Feature\Admin;

use App\Models\StaffRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** QA 2026-12-30: on the client pages too, only an Administrator changes a staff account or gives the Administrator role. */
class StaffAccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $boss;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        User::factory()->create(['role' => 'admin']); // so "last administrator" is never the reason for a refusal
        $this->boss = User::factory()->create(['role' => 'admin', 'email' => 'boss@example.test', 'status' => 'active']);
        $role = StaffRole::create(['name' => 'Team lead', 'slug' => 'team-lead', 'permissions' => ['staff.manage', 'clients.view', 'clients.edit']]);
        $this->manager = User::factory()->create(['role' => 'staff']);
        $this->manager->forceFill(['staff_role_id' => $role->id])->save();
    }

    public function test_the_client_page_refuses_changes_to_staff_accounts(): void
    {
        $support = User::factory()->create(['role' => 'support', 'status' => 'active']);
        $off = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $off->forceFill(['staff_disabled_at' => now()])->save(); // disabled staff count too
        $this->actingAs($this->manager);

        foreach ([$this->boss, $support, $off] as $staff) {
            $before = $staff->fresh()->only(['role', 'status', 'email', 'email_two_factor_at']);
            $this->put(route('admin.clients.update', $staff), ['role' => 'client', 'status' => 'active'])->assertForbidden();
            $this->put(route('admin.clients.update', $staff), ['role' => $staff->role, 'status' => 'closed'])->assertForbidden();
            $this->put(route('admin.clients.email', $staff), ['email' => 'thief@example.test', 'reason' => 'x'])->assertForbidden();
            $this->put(route('admin.clients.two-factor', $staff), ['enabled' => '1'])->assertForbidden();
            $this->post(route('admin.clients.bulk'), ['bulk_action' => 'close', 'ids' => [$staff->id]])->assertSessionHas('error');
            $this->assertEquals($before, $staff->fresh()->only(['role', 'status', 'email', 'email_two_factor_at']));
            $this->get(route('admin.clients.show', $staff))->assertOk()->assertDontSee('Save access')->assertDontSee('Change email');
        }
    }

    public function test_only_an_administrator_gives_the_administrator_role(): void
    {
        $client = User::factory()->create(['status' => 'active']);
        $this->actingAs($this->manager)->put(route('admin.clients.update', $client), ['role' => 'admin', 'status' => 'active'])->assertSessionHas('error');
        $this->assertSame('client', $client->fresh()->role ?? 'client');
        $this->put(route('admin.clients.update', $this->manager), ['role' => 'admin', 'status' => 'active'])->assertSessionHas('error');
        $this->assertSame('staff', $this->manager->fresh()->role);

        // Ordinary work goes on: a client account can still be changed, also in bulk.
        $this->put(route('admin.clients.update', $client), ['role' => $client->fresh()->role, 'status' => 'inactive'])->assertSessionHas('status');
        $this->post(route('admin.clients.bulk'), ['bulk_action' => 'close', 'ids' => [$client->id, $this->boss->id]])->assertSessionHas('status');
        $this->assertSame(['closed', 'active'], [$client->fresh()->status, $this->boss->fresh()->status]);

        $this->actingAs($this->boss)->put(route('admin.clients.update', $client), ['role' => 'admin', 'status' => 'active'])->assertSessionHas('status');
        $this->assertTrue($client->fresh()->isAdministrator());
    }

    public function test_the_staff_page_protects_a_disabled_administrator_too(): void
    {
        $this->boss->forceFill(['staff_disabled_at' => now()])->save();
        $support = StaffRole::where('slug', 'support')->firstOrFail();
        $this->actingAs($this->manager);
        $this->post(route('admin.staff.toggle', $this->boss))->assertSessionHas('error');
        $this->put(route('admin.staff.update', $this->boss), ['staff_role_id' => $support->id])->assertSessionHas('error');
        $this->delete(route('admin.staff.destroy', $this->boss))->assertSessionHas('error');
        $this->post(route('admin.staff.store'), ['name' => 'Boss', 'email' => 'boss@example.test', 'staff_role_id' => $support->id])->assertSessionHas('error');
        $boss = $this->boss->fresh();
        $this->assertSame('admin', $boss->role);
        $this->assertNotNull($boss->staff_disabled_at);
    }
}
