<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Mail\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Settings > Outgoing email: SMTP saved in the admin replaces .env, password encrypted and never shown (owner, 2026-12-12). */
class SmtpSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        config(['admin.require_two_factor' => false]);

        return User::factory()->create(['role' => 'admin', 'email' => 'boss@ambitionhost.test']);
    }

    public function test_admin_saves_smtp_and_every_mail_uses_it(): void
    {
        $this->actingAs($this->admin())->get(route('admin.settings'))->assertOk()
            ->assertSee('Outgoing email (SMTP)')->assertSee('using the server settings (.env');

        // Switching on needs the server and the from address.
        $this->put(route('admin.settings.smtp'), ['smtp_enabled' => '1', 'smtp_encryption' => 'tls'])
            ->assertSessionHasErrorsIn('smtp', ['smtp_host', 'smtp_from_address']);

        $this->put(route('admin.settings.smtp'), [
            'smtp_enabled' => '1', 'smtp_host' => 'mail.example.org', 'smtp_port' => '465', 'smtp_encryption' => 'ssl',
            'smtp_username' => 'noreply@example.org', 'smtp_password' => 'S3cret-pass!', 'smtp_from_address' => 'noreply@example.org',
            'smtp_from_name' => 'Example Billing',
        ])->assertRedirect(route('admin.settings').'#smtp')->assertSessionHas('status');

        // Stored encrypted, applied to the mail config, never echoed or audited.
        $stored = SiteSetting::where('key', MailSettings::PASSWORD)->value('value');
        $this->assertNotSame('S3cret-pass!', $stored);
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame(['mail.example.org', 465, 'smtps', 'noreply@example.org', 'S3cret-pass!'], [
            config('mail.mailers.smtp.host'), config('mail.mailers.smtp.port'), config('mail.mailers.smtp.scheme'),
            config('mail.mailers.smtp.username'), config('mail.mailers.smtp.password'),
        ]);
        $this->assertSame(['noreply@example.org', 'Example Billing'], [config('mail.from.address'), config('mail.from.name')]);
        $this->assertStringNotContainsString('S3cret', json_encode(AuditLog::where('action', 'settings.smtp_updated')->sole()->meta));

        $page = $this->get(route('admin.settings'))->assertOk()->assertSee('On: mail.example.org')->assertSee('A password is saved (encrypted)');
        $page->assertDontSee('S3cret-pass!');

        // Applied again on the next boot (a fresh app reads site_settings).
        config(['mail.default' => 'array', 'mail.mailers.smtp.host' => '127.0.0.1']);
        app(\App\Services\Brand\BrandService::class)->flush();
        app(MailSettings::class)->apply();
        $this->assertSame(['smtp', 'mail.example.org'], [config('mail.default'), config('mail.mailers.smtp.host')]);

        // Blank password keeps the saved one; switching off goes back to .env.
        $this->put(route('admin.settings.smtp'), [
            'smtp_enabled' => '0', 'smtp_host' => 'mail.example.org', 'smtp_port' => '587', 'smtp_encryption' => 'tls',
            'smtp_username' => 'noreply@example.org', 'smtp_password' => '', 'smtp_from_address' => 'noreply@example.org',
        ])->assertSessionHas('status');
        $this->assertSame('S3cret-pass!', app(MailSettings::class)->password());
        $this->assertFalse(app(MailSettings::class)->enabled());
    }

    public function test_test_email_and_permissions(): void
    {
        Mail::fake();
        $this->actingAs($this->admin())->post(route('admin.settings.smtp.test'), ['test_to' => 'nope'])->assertSessionHasErrorsIn('smtp', 'test_to');
        $this->post(route('admin.settings.smtp.test'), ['test_to' => 'me@example.org'])->assertSessionHas('status');
        Mail::assertSent(fn (\Illuminate\Mail\Mailable $m) => $m->hasTo('me@example.org'));
        $this->assertTrue(AuditLog::where('action', 'settings.smtp_tested')->exists());

        $support = User::factory()->create(['role' => 'support']);
        $this->actingAs($support)->put(route('admin.settings.smtp'), ['smtp_enabled' => '0', 'smtp_encryption' => 'tls'])->assertForbidden();
        $client = User::factory()->create();
        $this->actingAs($client)->post(route('admin.settings.smtp.test'), ['test_to' => 'me@example.org'])->assertNotFound();
    }
}
