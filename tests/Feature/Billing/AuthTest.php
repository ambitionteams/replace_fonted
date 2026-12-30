<?php

namespace Tests\Feature\Billing;

use App\Mail\EmailVerificationCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class AuthTest extends BillingTestCase
{
    private function details(array $overrides = []): array
    {
        return $overrides + [
            'account_type' => 'personal', 'name' => 'Priya Shah', 'email' => 'Priya@Example.in',
            'phone_country' => 'IN', 'phone' => '98200 11111',
            'password' => 'monsoon#26rain', 'password_confirmation' => 'monsoon#26rain',
        ];
    }

    public function test_auth_pages_render_light_and_noindex(): void
    {
        foreach (['register', 'password.request', 'login'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('hero-light', false)->assertSee('<meta name="robots" content="noindex">', false);
        }
        $this->get(route('register'))->assertSee('Account type')->assertSee('For a company, with GST / VAT / Tax ID')
            ->assertSee('+91 India')->assertSee('We do not send SMS codes.')->assertSee('6-digit code');
    }

    public function test_registration_validates_account_type_company_phone_and_password(): void
    {
        $this->post(route('register.store'), $this->details(['account_type' => 'business', 'company' => '', 'tax_id' => '24ABCDE1234F1Z9', 'phone' => 'abc', 'password' => 'short1', 'password_confirmation' => 'short1']))
            ->assertSessionHasErrors(['company', 'tax_id', 'phone', 'password']);
        $this->post(route('register.store'), $this->details(['account_type' => 'reseller']))->assertSessionHasErrors('account_type');
        $this->post(route('register.store'), $this->details(['phone_country' => 'OTHER', 'phone' => '20 7946 0000']))->assertSessionHasErrors('phone');
        $this->assertGuest();
    }

    /** "Other (type +code)" sent no country and the page failed for every such client (found on MariaDB, 2026-12-31). */
    public function test_a_client_from_a_country_that_is_not_in_the_list_can_sign_up(): void
    {
        Mail::fake();
        $this->withHeader('CF-IPCountry', 'PL')->post(route('register.store'), $this->details(['phone_country' => 'OTHER', 'phone' => '+48 22 123 45 67']))
            ->assertSessionHasNoErrors()->assertRedirect(route('verify-email'));
        $user = User::where('email', 'priya@example.in')->sole();
        $this->assertSame(['PL', '+48 22 123 45 67'], [$user->country, $user->phone]);
    }

    public function test_registration_emails_a_code_that_must_be_entered_before_checkout(): void
    {
        Mail::fake();
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'shared-starter', 'cycle' => 'annually']);
        $this->get(route('checkout'))->assertRedirect(route('login'));

        $this->post(route('register.store'), $this->details(['account_type' => 'business', 'company' => 'Shah Textiles', 'tax_id' => '24aapfu0939f1z1']))
            ->assertRedirect(route('verify-email'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['priya@example.in', '+91 98200 11111', 'IN', 'business', 'Shah Textiles', '24AAPFU0939F1Z1'], [$user->email, $user->phone, $user->country, $user->account_type, $user->company, $user->gstin]);
        $this->assertNull($user->email_verified_at);

        $code = null;
        Mail::assertSent(EmailVerificationCode::class, function (EmailVerificationCode $mail) use (&$code) {
            $code = $mail->code;

            return $mail->hasTo('priya@example.in');
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        Mail::assertNotSent(\App\Mail\WelcomeMail::class); // welcome only after the code
        // Checkout waits for the code; a wrong code counts as a try.
        $this->get(route('checkout'))->assertRedirect(route('verify-email'));
        $this->get(route('verify-email'))->assertOk()->assertSee('priya@example.in');
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post(route('verify-email.check'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertSame(1, $user->fresh()->email_code_attempts);
        $this->post(route('verify-email.resend'))->assertSessionHasErrors('code'); // once a minute

        $this->post(route('verify-email.check'), ['code' => substr($code, 0, 3).' '.substr($code, 3)])->assertRedirect(route('checkout'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get(route('checkout'))->assertOk()->assertSee('Billing address'); // address is asked at checkout

        // Welcome email once the email is confirmed, only once.
        Mail::assertSent(\App\Mail\WelcomeMail::class, fn ($m) => $m->hasTo('priya@example.in') && str_contains($m->mailSubject, 'Welcome to AmbitionHost')
            && str_contains($m->mailBody, 'Client number: #'.$user->fresh()->client_number) && ! str_contains($m->mailBody, 'http'));
        $this->assertNotNull($user->fresh()->welcome_sent_at);
        $this->assertFalse(app(\App\Services\Mail\WelcomeEmail::class)->send($user->fresh()));
        Mail::assertSent(\App\Mail\WelcomeMail::class, 1);
    }

    public function test_the_client_area_opens_only_after_the_email_code(): void
    {
        Mail::fake();
        $this->post(route('register.store'), $this->details())->assertRedirect(route('verify-email'));
        $user = User::sole();

        $code = null;
        Mail::assertSent(EmailVerificationCode::class, function (EmailVerificationCode $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        // Dashboard and every client page wait for the code.
        $this->get(route('dashboard'))->assertRedirect(route('verify-email'));
        $this->get(route('dashboard.services'))->assertRedirect(route('verify-email'));
        $this->get(route('dashboard.invoices'))->assertRedirect(route('verify-email'));

        $this->post(route('verify-email.check'), ['code' => $code])->assertRedirect(route('dashboard.invoices'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_staff_skip_the_email_code_and_admin_can_switch_it_off(): void
    {
        $staff = User::factory()->unverified()->create(['role' => 'admin']);
        $this->actingAs($staff)->get(route('dashboard'))->assertOk();

        $client = User::factory()->unverified()->create();
        $this->actingAs($client)->get(route('dashboard'))->assertRedirect(route('verify-email'));

        config(['admin.require_two_factor' => false]);
        $this->actingAs($staff)->put(route('admin.settings.email-code'), ['email_verification' => '0'])->assertSessionHas('status');
        $this->assertFalse(\App\Support\EmailVerification::required());
        $this->actingAs($client)->get(route('dashboard'))->assertOk();
        $this->get(route('verify-email'))->assertRedirect(route('dashboard'));
    }
    public function test_a_code_expires_and_a_new_one_can_be_sent(): void
    {
        Mail::fake();
        $this->post(route('register.store'), $this->details(['phone_country' => 'AE', 'phone' => '50 123 4567', 'account_type' => 'business', 'company' => 'Gulf Web LLC', 'tax_id' => '100123456700003']));
        $user = User::sole();
        $this->assertSame(['+971 50 123 4567', 'AE', null, '100123456700003'], [$user->phone, $user->country, $user->gstin, $user->tax_id]);

        $this->travel(16)->minutes();
        $this->post(route('verify-email.check'), ['code' => '123456'])->assertSessionHasErrors(['code' => 'This code has expired. Send a new one.']);
        $this->post(route('verify-email.resend'))->assertSessionHas('status');
        Mail::assertSent(EmailVerificationCode::class, 2);
    }
    public function test_password_reset_by_emailed_code(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'reset@example.in']);
        $this->get(route('password.reset'))->assertRedirect(route('password.request'));

        // Same answer for an unknown email, and no mail.
        $this->post(route('password.email'), ['email' => 'nobody@example.in'])->assertRedirect(route('password.reset'))->assertSessionHas('status');
        Mail::assertNothingSent();

        $this->post(route('password.email'), ['email' => 'Reset@Example.in'])->assertRedirect(route('password.reset'));
        $code = null;
        Mail::assertSent(\App\Mail\OneTimeCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return $m->purpose === 'password_reset' && $m->hasTo('reset@example.in');
        });
        $this->get(route('password.reset'))->assertOk()->assertSee('Choose a new password')->assertSee('reset@example.in');

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post(route('password.update'), ['email' => 'reset@example.in', 'code' => $wrong, 'password' => 'newpass#2026ab', 'password_confirmation' => 'newpass#2026ab'])
            ->assertSessionHasErrors('code');
        $this->assertFalse(Hash::check('newpass#2026ab', $user->fresh()->password));
        $this->post(route('password.update'), ['email' => 'reset@example.in', 'code' => $code, 'password' => 'newpass#2026ab', 'password_confirmation' => 'newpass#2026ab'])
            ->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('newpass#2026ab', $user->fresh()->password));
        // The code is used up.
        $this->post(route('password.update'), ['email' => 'reset@example.in', 'code' => $code, 'password' => 'other#2026xxyy', 'password_confirmation' => 'other#2026xxyy'])
            ->assertSessionHasErrors('code');

        // An expired code and an email with no account get the same answer (it never tells whether an account exists).
        $real = session('errors')->first('code');
        $this->post(route('password.update'), ['email' => 'nobody@example.in', 'code' => '123456', 'password' => 'other#2026xxyy', 'password_confirmation' => 'other#2026xxyy'])
            ->assertSessionHasErrors('code');
        $this->assertSame($real, session('errors')->first('code'));
        $this->assertSame(6, strlen((string) $code));
        $this->assertSame(10, \App\Services\Auth\OneTimeCode::TTL_MINUTES);
    }
}
