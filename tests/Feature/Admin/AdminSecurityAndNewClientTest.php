<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Billing\BillingTestCase;

/** Owner 2026-12-16: staff set their password / two-step inside the admin, and staff can add a client by hand. */
class AdminSecurityAndNewClientTest extends BillingTestCase
{
    public function test_dashboard_greets_in_india_time(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Deepak Pandey']);
        // 12:00 UTC = 17:30 IST: evening in India, although it is midday on the server clock.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-16 12:00:00', 'UTC'));
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Good evening, Deepak')->assertDontSee('Good afternoon');
        // 19:00 UTC = 00:30 IST the next day.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-16 19:00:00', 'UTC'));
        $this->get(route('admin.dashboard'))->assertSee('Good morning, Deepak')->assertSee('Thursday, 17 December 2026');
    }

    public function test_staff_security_stays_in_the_admin(): void
    {
        config(['admin.require_two_factor' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'Secret12345']);

        // No two-factor yet: the admin sends them to its own Security page, which stays open (no loop).
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertRedirect(route('admin.security'));
        $this->get(route('admin.security'))->assertOk()
            ->assertSee('Password &amp; two-step', false)->assertSee('Change password')->assertSee('Authenticator app')
            ->assertSee(route('admin.security.email'), false)->assertDontSee(route('dashboard.security.email'), false);

        // Email two-step and the authenticator set-up come back to the admin page.
        $this->put(route('admin.security.email'), ['enabled' => '1', 'current_password' => 'Secret12345'])->assertRedirect(route('admin.security'));
        $this->assertNotNull($admin->fresh()->email_two_factor_at);
        $this->post(route('admin.security.start'))->assertRedirect(route('admin.security'));
        $this->get(route('admin.security'))->assertSee('Turn on');

        // Password change, audited.
        $this->put(route('admin.security.password'), ['current_password' => 'nope', 'password' => 'NewSecret#123', 'password_confirmation' => 'NewSecret#123'])
            ->assertSessionHasErrors('current_password', null, 'password');
        $this->put(route('admin.security.password'), ['current_password' => 'Secret12345', 'password' => 'NewSecret#123', 'password_confirmation' => 'NewSecret#123'])
            ->assertRedirect(route('admin.security'));
        $this->assertTrue(Hash::check('NewSecret#123', $admin->fresh()->password));
        $this->assertTrue(AuditLog::where('action', 'account.password_changed')->exists());

        // The client area keeps its own page.
        $this->put(route('dashboard.security.email'), ['enabled' => '0', 'current_password' => 'NewSecret#123'])->assertRedirect(route('dashboard.security'));
    }

    public function test_billing_staff_add_a_new_client_and_go_on_to_an_order(): void
    {
        config(['admin.require_two_factor' => false]);
        $role = StaffRole::where('slug', 'billing')->firstOrFail();
        $sales = User::factory()->create(['role' => $role->legacyRole(), 'staff_role_id' => $role->id]);
        User::factory()->create(['role' => 'client', 'email' => 'taken@example.in']);

        $this->actingAs($sales)->get(route('admin.clients'))->assertOk()->assertSee('Add new client');
        $this->get(route('admin.clients.create'))->assertOk()->assertSee('Create and add an order');
        $this->get(route('admin.orders.create'))->assertOk()->assertSee(route('admin.clients.create'), false);

        $address = ['name' => 'Asha Rao', 'phone' => '+91 98765 43210', 'country' => 'IN', 'state' => '29', 'address_line1' => '1 MG Road',
            'city' => 'Bengaluru', 'postcode' => '560001', 'account_type' => 'personal'];

        $this->post(route('admin.clients.store'), $address + ['email' => 'Taken@Example.in'])->assertSessionHasErrors('email');
        $this->post(route('admin.clients.store'), array_merge($address, ['email' => 'x@example.in', 'account_type' => 'business']))->assertSessionHasErrors('company');

        $response = $this->post(route('admin.clients.store'), $address + ['email' => 'Asha@Example.in', 'then' => 'order']);
        $client = User::where('email', 'asha@example.in')->firstOrFail();
        $response->assertRedirect(route('admin.orders.create', ['client' => $client->id]));
        $this->assertSame('client', $client->role);
        $this->assertTrue($client->hasBillingAddress());
        $this->assertNotNull($client->client_number);
        $this->assertTrue(AuditLog::where('action', 'client.created')->exists());

        // Without "then": the new client's page; a typed password works for login.
        $this->post(route('admin.clients.store'), array_merge($address, ['email' => 'ravi@example.in', 'name' => 'Ravi', 'password' => 'Welcome#12345']))
            ->assertRedirect(route('admin.clients.show', User::where('email', 'ravi@example.in')->value('id')));
        $this->assertTrue(Hash::check('Welcome#12345', User::where('email', 'ravi@example.in')->value('password')));

        // A role without orders (managed services) cannot add clients.
        $team = User::factory()->create(['role' => 'staff', 'staff_role_id' => StaffRole::where('slug', 'managed')->value('id')]);
        $this->actingAs($team)->get(route('admin.clients.create'))->assertForbidden();
    }
}
