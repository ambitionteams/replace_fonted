<?php

namespace Tests\Feature\Admin;

use App\Mail\OneTimeCodeMail;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Staff change their own login email in the admin: password + a code sent to the NEW address. */
class AdminProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    public function test_staff_change_their_login_email_with_a_code_sent_to_the_new_address(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.test', 'password' => 'Secret12345']);

        $this->actingAs($admin)->get(route('admin.profile'))->assertOk()->assertSee('Login email')->assertSee('admin@example.test');

        // Wrong password: nothing is sent.
        $this->post(route('admin.profile.email'), ['email' => 'owner@new.test', 'current_password' => 'nope'])->assertSessionHasErrors('current_password', null, 'email');
        Mail::assertNothingSent();

        $this->post(route('admin.profile.email'), ['email' => 'Owner@New.test', 'current_password' => 'Secret12345'])->assertRedirect();
        $code = null;
        Mail::assertSent(OneTimeCodeMail::class, function (OneTimeCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return $mail->hasTo('owner@new.test') && ! $mail->hasTo('admin@example.test') && $mail->purpose === 'email_change';
        });
        $this->assertSame('admin@example.test', $admin->fresh()->email);   // not changed before the code
        $this->get(route('admin.profile'))->assertSee('Check owner@new.test');

        $this->post(route('admin.profile.email.confirm'), ['code' => '000000' === $code ? '111111' : '000000'])->assertSessionHasErrors('code', null, 'emailCode');
        $this->post(route('admin.profile.email.confirm'), ['code' => $code])->assertRedirect();

        $this->assertSame('owner@new.test', $admin->fresh()->email);
        $log = AuditLog::where('action', 'staff.email_changed')->sole();
        $this->assertSame(['admin@example.test', 'owner@new.test'], [$log->meta['old_email'], $log->meta['new_email']]);

        // The new address signs in at the staff login.
        $this->post(route('logout'));
        $this->post(route('admin.login.store'), ['email' => 'owner@new.test', 'password' => 'Secret12345'])->assertRedirect(route('admin.dashboard'));
    }

    public function test_an_email_in_use_is_refused_and_clients_cannot_open_the_page(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'taken@example.test']);
        $staff = User::factory()->create(['role' => 'support', 'password' => 'Secret12345']);

        $this->actingAs($staff)->get(route('admin.profile'))->assertOk();
        $this->post(route('admin.profile.email'), ['email' => 'taken@example.test', 'current_password' => 'Secret12345'])->assertSessionHasErrors('email', null, 'email');
        Mail::assertNothingSent();

        $this->put(route('admin.profile.update'), ['name' => 'Asha Support'])->assertRedirect();
        $this->assertSame('Asha Support', $staff->fresh()->name);

        $this->actingAs(User::factory()->create())->get(route('admin.profile'))->assertNotFound();
    }

    public function test_the_admin_menu_links_to_the_admin_profile(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.dashboard'))
            ->assertOk()->assertSee(route('admin.profile'), false);
    }
}
