<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner 2026-12-19: "Log in as client" from the admin client page (like WHMCS), with locked client-only changes. */
class LoginAsClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    public function test_admin_logs_in_as_a_client_edits_the_address_and_goes_back(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Deepak']);
        $client = User::factory()->create(['name' => 'Priya', 'email_verified_at' => null]);

        $this->actingAs($admin)->get(route('admin.clients.show', $client))->assertOk()->assertSee('Log in as client');
        $this->post(route('admin.clients.login-as', $client))->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($client);
        $this->assertTrue(AuditLog::where('action', 'client.login_as')->where('user_id', $admin->id)->exists());

        // The banner shows, the email-code gate is skipped, and the address can be changed.
        $this->get(route('dashboard.account'))->assertOk()->assertSee('Back to admin')->assertSee('you are signed in as Priya');
        $this->put(route('dashboard.account.update'), [
            'name' => 'Priya', 'phone' => '+91 98765 43210',
            'address_line1' => '12 MG Road', 'city' => 'Pune', 'state' => '27', 'postcode' => '411001', 'country' => 'IN',
        ]);
        $this->assertSame('12 MG Road', $client->fresh()->address_line1);

        // Client-only changes stay locked.
        $this->from(route('dashboard.account'))->put(route('dashboard.account.password'), ['current_password' => 'password', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])
            ->assertRedirect(route('dashboard.account'))->assertSessionHas('warning');
        $this->post(route('dashboard.account.pin'))->assertSessionHas('warning');
        $this->post(route('dashboard.mcp.store'), ['name' => 'x'])->assertSessionHas('warning');

        // Logout (or Back to admin) returns to the client's admin page as the staff member.
        $this->post(route('logout'))->assertRedirect(route('admin.clients.show', $client));
        $this->assertAuthenticatedAs($admin);
        $this->assertTrue(AuditLog::where('action', 'client.login_as_ended')->exists());
        $this->get(route('dashboard.account'))->assertDontSee('Back to admin');
    }

    public function test_only_permitted_staff_and_only_client_accounts(): void
    {
        $billing = User::factory()->create(['role' => 'billing']);
        $client = User::factory()->create();
        $this->actingAs($billing)->post(route('admin.clients.login-as', $client))->assertForbidden();
        $this->assertAuthenticatedAs($billing);

        $admin = User::factory()->create(['role' => 'admin']);
        $otherStaff = User::factory()->create(['role' => 'support']);
        $closed = User::factory()->create(['status' => 'closed']);
        $this->actingAs($admin)->post(route('admin.clients.login-as', $otherStaff))->assertSessionHas('error');
        $this->post(route('admin.clients.login-as', $closed))->assertSessionHas('error');
        $this->assertAuthenticatedAs($admin);
    }
}
