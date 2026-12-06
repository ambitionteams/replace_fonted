<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\SiteSetting;
use App\Models\User;
use Tests\Feature\Billing\BillingTestCase;

/** Separate staff sign-in on the admin path, and the admin path setting (like renaming the WHMCS admin folder). */
class AdminLoginTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    public function test_staff_login_page_renders_on_the_admin_path_and_is_noindex(): void
    {
        $this->assertSame(url('admin/login'), route('admin.login'));
        $this->get(route('admin.login'))->assertOk()->assertSee('Staff sign in')->assertSee('noindex', false);
    }

    public function test_guests_opening_the_admin_area_go_to_the_staff_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_staff_sign_in_lands_on_admin(): void
    {
        User::factory()->create(['email' => 'ops@example.in', 'password' => 'Password123', 'role' => 'support']);

        $this->post(route('admin.login.store'), ['email' => 'ops@example.in', 'password' => 'Password123'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated();
        $this->assertTrue(AuditLog::where('action', 'admin.login')->exists());
        $this->get(route('admin.login'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_clients_cannot_sign_in_on_the_staff_login(): void
    {
        User::factory()->create(['email' => 'client@example.in', 'password' => 'Password123', 'role' => 'client']);

        $this->from(route('admin.login'))
            ->post(route('admin.login.store'), ['email' => 'client@example.in', 'password' => 'Password123'])
            ->assertRedirect(route('admin.login'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertTrue(AuditLog::where('action', 'admin.login.failed')->exists());
    }

    public function test_admin_can_change_the_admin_path_and_it_is_validated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $billing = User::factory()->create(['role' => 'billing']);
        $url = route('admin.settings.admin-path');

        $this->actingAs($billing)->put($url, ['admin_path' => 'team-desk'])->assertForbidden();

        foreach (['Bad Path', 'ab', 'hosting', 'cart', 'login', '-desk'] as $bad) {
            $this->actingAs($admin)->put($url, ['admin_path' => $bad])->assertSessionHasErrors('admin_path');
        }
        $this->assertNull(SiteSetting::where('key', 'admin_path')->value('value'));

        $this->actingAs($admin)->put($url, ['admin_path' => 'team-desk-7'])->assertRedirect(url('team-desk-7/settings'));
        $this->assertSame('team-desk-7', SiteSetting::where('key', 'admin_path')->value('value'));
        $this->assertSame('team-desk-7', config('admin.path'));
        $this->assertTrue(AuditLog::where('action', 'settings.admin_path_changed')->exists());

        // A custom path is never revealed in robots.txt.
        $this->get('/robots.txt')->assertDontSee('team-desk-7');
    }
}
