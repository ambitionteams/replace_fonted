<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\Auth\LoginController;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Auth\TwoFactor;
use App\Services\Security\Captcha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use Tests\TestCase;

/** Google reCAPTCHA on both logins, the account-wide limit on wrong two-step codes, and http to https (owner 2026-12-28). */
class LoginCaptchaTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'site-key-for-tests-000000001';

    private const SECRET = 'secret-key-for-tests-00000002';

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
    }

    private function captchaOn(): void
    {
        app(Captcha::class)->saveKeys(self::SITE, self::SECRET);
        app(Captcha::class)->switch(true);
    }

    public function test_both_logins_need_a_solved_captcha_once_it_is_on(): void
    {
        $user = User::factory()->create(['password' => 'Right-Pass-1234']);
        $login = ['email' => $user->email, 'password' => 'Right-Pass-1234'];
        $this->get(route('login'))->assertOk()->assertDontSee('g-recaptcha', false);

        $this->captchaOn();
        Http::fake(['www.google.com/recaptcha/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
        foreach (['login', 'admin.login'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('data-sitekey="'.self::SITE.'"', false)->assertDontSee(self::SECRET);
        }
        $this->post(route('login.store'), $login)->assertSessionHasErrors('captcha');
        $this->post(route('admin.login.store'), $login)->assertSessionHasErrors('captcha');
        $this->post(route('login.store'), $login + [Captcha::FIELD => ['x']])->assertSessionHasErrors('captcha');
        Http::assertNothingSent();
        $this->post(route('login.store'), $login + [Captcha::FIELD => 'bad'])->assertSessionHasErrors('captcha');
        $this->assertGuest();
        $this->post(route('login.store'), $login + [Captcha::FIELD => 'good'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
        Http::assertSent(fn ($r) => $r['secret'] === self::SECRET && $r['response'] === 'good');
    }

    public function test_sign_up_password_and_contact_forms_need_it_too(): void
    {
        $this->captchaOn();
        Http::fake();
        foreach (['register', 'password.request', 'contact', 'hosting.rdp'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('data-sitekey="'.self::SITE.'"', false);
        }
        $this->withSession(['password_reset.email' => 'a@b.test'])->post(route('password.email'), ['email' => 'a@b.test'])->assertSessionHasErrors('captcha');
        $this->post(route('password.update'), ['email' => 'a@b.test', 'code' => '123456', 'password' => 'Right-Pass-1234', 'password_confirmation' => 'Right-Pass-1234'])->assertSessionHasErrors('captcha');
        $this->post(route('contact.store'), ['department' => array_key_first(config('ambition.contact.departments')), 'name' => 'Asha', 'email' => 'a@b.test', 'subject' => 'Hello', 'message' => 'A message that is long enough.'])->assertSessionHasErrors('captcha');
        $this->post(route('rdp.linux'), ['name' => 'Asha', 'email' => 'a@b.test', 'phone' => '9876543210', 'message' => 'A message that is long enough.'])->assertSessionHasErrors('captcha');
        $this->post(route('register.store'), ['account_type' => 'personal', 'name' => 'Asha Rao', 'email' => 'a@example.com', 'phone_country' => 'IN', 'phone' => '9876543210',
            'password' => 'Right-Pass-1234', 'password_confirmation' => 'Right-Pass-1234', 'terms' => '1'])->assertSessionHasErrors('captcha');
        $this->assertSame(0, User::count() + \App\Models\Inquiry::count());
    }

    public function test_a_google_outage_does_not_lock_everybody_out(): void
    {
        $user = User::factory()->create(['password' => 'Right-Pass-1234']);
        $this->captchaOn();
        Http::fake(fn () => throw new ConnectionException('down'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Right-Pass-1234', Captcha::FIELD => 'token'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_administrator_saves_the_keys_and_must_solve_it_once_to_switch_it_on(): void
    {
        Http::fake(['www.google.com/recaptcha/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
        $this->actingAs($this->admin());
        $this->put(route('admin.settings.captcha'), ['captcha_site_key' => 'x y', 'captcha_secret' => ''])->assertSessionHasErrors(['captcha_site_key', 'captcha_secret'], null, 'captcha');
        $this->put(route('admin.settings.captcha'), ['captcha_site_key' => self::SITE, 'captcha_secret' => self::SECRET])->assertRedirect();
        $this->assertFalse(app(Captcha::class)->enabled());
        $this->assertStringNotContainsString(self::SECRET, (string) SiteSetting::find('captcha_secret')->value);
        $this->get(route('admin.settings'))->assertOk()->assertSee('Switch captcha on')->assertDontSee(self::SECRET);

        $this->post(route('admin.settings.captcha.toggle'), ['on' => 1, Captcha::FIELD => 'bad'])->assertSessionHas('error');
        $this->assertFalse(app(Captcha::class)->enabled());
        $this->post(route('admin.settings.captcha.toggle'), ['on' => 1, Captcha::FIELD => 'good'])->assertSessionHas('status');
        $this->assertTrue(app(Captcha::class)->enabled());

        // Other keys start switched off again; the shell can always switch it off.
        $this->put(route('admin.settings.captcha'), ['captcha_site_key' => self::SITE.'9', 'captcha_secret' => '']);
        $this->assertFalse(app(Captcha::class)->enabled());
        app(Captcha::class)->switch(true);
        $this->artisan('captcha:off')->assertSuccessful();
        $this->assertFalse(app(Captcha::class)->enabled());
    }

    public function test_staff_without_the_permission_and_clients_cannot_change_it(): void
    {
        $support = User::factory()->create(['role' => 'support', 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
        $this->actingAs($support)->post(route('admin.settings.captcha.toggle'), ['on' => 0])->assertForbidden();
        $this->actingAs($support)->put(route('admin.settings.captcha'), [])->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('admin.settings.captcha.toggle'), ['on' => 0])->assertNotFound();
    }

    public function test_wrong_two_step_codes_are_counted_over_all_sign_ins_of_an_account(): void
    {
        $admin = $this->admin();
        $this->mock(TwoFactor::class, fn (MockInterface $m) => $m->shouldReceive('verify')->times(LoginController::MAX_ACCOUNT_CODE_FAILURES)->andReturnFalse());
        $challenge = fn () => ['login.two_factor' => ['id' => $admin->id, 'remember' => false, 'admin' => true, 'method' => 'app', 'expires' => now()->addMinutes(5)->timestamp]];
        for ($i = 0; $i < LoginController::MAX_ACCOUNT_CODE_FAILURES; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->withSession($challenge())->post(route('two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->withSession($challenge())->post(route('two-factor.verify'), ['code' => '000000'])
            ->assertRedirect(route('admin.login'))->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_http_goes_to_https_in_production_only(): void
    {
        config(['app.url' => 'https://shop.example']);
        $this->get('http://shop.example/login')->assertOk();
        $this->app['env'] = 'production';
        $this->get('http://shop.example/login?a=1')->assertStatus(301)->assertRedirect('https://shop.example/login?a=1');
        $this->get('https://shop.example/login')->assertOk();
        $this->withHeader('X-Forwarded-Proto', 'https')->get('http://shop.example/login')->assertOk();
    }
}
