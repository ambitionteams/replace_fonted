<?php

namespace Tests\Feature\Security;

use App\Mail\OneTimeCodeMail;
use App\Models\User;
use App\Services\Auth\Totp;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/** QA 2026-12-30: a password change or reset ends the other sessions, a closed account is out at its next request. */
class SessionEndTest extends BillingTestCase
{
    private const NEW = 'Newpass#12345';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    /** Leaves the browser and hands back its session, so it can be opened again later with resume(). */
    private function leave(): array
    {
        $session = session()->all();
        $this->resume([]);

        return $session;
    }

    private function resume(array $session): void
    {
        auth()->forgetGuards();
        $this->flushSession();
        $this->withSession($session);
    }

    private function login(User $user, string $password = 'password', string $route = 'login.store', array $more = [])
    {
        return $this->post(route($route), ['email' => $user->email, 'password' => $password] + $more);
    }

    public function test_a_password_change_ends_other_sessions_and_keeps_this_one(): void
    {
        $user = User::factory()->create();
        $this->login($user)->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
        $other = $this->leave();

        $this->login($user);
        $this->put(route('dashboard.account.password'), ['current_password' => 'password', 'password' => self::NEW, 'password_confirmation' => self::NEW])->assertSessionHasNoErrors();
        auth()->forgetGuards();
        $this->get(route('dashboard'))->assertOk(); // this session goes on
        $mine = $this->leave();

        $this->resume($other);
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('home'))->assertOk();
        $this->assertGuest();
        $this->resume($mine);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_a_password_reset_ends_every_session(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $this->login($user);
        $thief = $this->leave();

        $this->post(route('password.email'), ['email' => $user->email]);
        $code = Mail::sent(OneTimeCodeMail::class)->merge(Mail::queued(OneTimeCodeMail::class))->last()->code;
        $this->post(route('password.update'), ['email' => $user->email, 'code' => $code, 'password' => self::NEW, 'password_confirmation' => self::NEW])->assertRedirect(route('login'));

        $this->resume($thief);
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->login($user, self::NEW)->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_remember_me_goes_on_here_and_stops_elsewhere(): void
    {
        $user = User::factory()->create();
        $name = Auth::guard()->getRecallerName();
        $elsewhere = $this->login($user, more: ['remember' => '1'])->getCookie($name)->getValue();
        $this->resume([]);
        $here = $this->login($user, more: ['remember' => '1'])->getCookie($name)->getValue();
        $renewed = $this->withCookie($name, $here)
            ->put(route('dashboard.account.password'), ['current_password' => 'password', 'password' => self::NEW, 'password_confirmation' => self::NEW])->getCookie($name)->getValue();

        $this->resume([]);
        $this->withCookie($name, $elsewhere)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->resume([]);
        $this->withCookie($name, $renewed)->get(route('dashboard'))->assertOk();
    }

    /** The WHMCS password is replaced by our hash at the first login: that must not count as a password change. */
    public function test_an_imported_client_stays_signed_in_after_the_first_login(): void
    {
        foreach ([false, true] as $twoStep) {
            $user = User::factory()->create();
            $user->forceFill(['legacy_password' => Hash::make('Old-whmcs-1'), 'password' => $twoStep ? '' : Hash::make('nobody-knows'), 'email_two_factor_at' => $twoStep ? now() : null])->save();
            if ($twoStep) {
                Mail::fake();
                $this->login($user, 'Old-whmcs-1')->assertRedirect(route('two-factor.challenge'));
                $code = Mail::sent(OneTimeCodeMail::class)->merge(Mail::queued(OneTimeCodeMail::class))->last()->code;
                $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect(route('dashboard'));
            } else {
                $this->login($user, 'Old-whmcs-1')->assertRedirect(route('dashboard'));
            }
            $this->assertNull($user->fresh()->legacy_password);
            for ($i = 0; $i < 3; $i++) {
                auth()->forgetGuards();
                $this->get(route('dashboard'))->assertOk();
            }
            $this->resume([]);
        }
    }

    public function test_staff_with_two_step_change_their_password(): void
    {
        $totp = app(Totp::class);
        $staff = User::factory()->create(['role' => 'support']);
        $staff->forceFill(['two_factor_secret' => $secret = $totp->generateSecret(), 'two_factor_confirmed_at' => now()])->save();
        $enter = function () use ($staff, $totp, $secret) {
            $this->login($staff, route: 'admin.login.store')->assertRedirect(route('two-factor.challenge'));
            $this->post(route('two-factor.verify'), ['code' => $totp->code($secret)])->assertRedirect(route('admin.dashboard'));
        };
        $enter();
        $other = $this->leave();
        $this->travel(2)->minutes(); // an app code works once
        $enter();
        $this->put(route('admin.security.password'), ['current_password' => 'password', 'password' => self::NEW, 'password_confirmation' => self::NEW])->assertSessionHasNoErrors();
        auth()->forgetGuards();
        $this->get(route('admin.dashboard'))->assertOk();

        $this->resume($other);
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_log_in_as_client_follows_the_staff_password_not_the_client_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create();
        $this->login($admin, route: 'admin.login.store');
        $this->post(route('admin.clients.login-as', $client))->assertRedirect(route('dashboard'));
        $token = $client->fresh()->remember_token;

        // The client changes the password meanwhile: staff go on, and come back to the admin.
        $client->forceFill(['password' => self::NEW])->save();
        auth()->forgetGuards();
        $this->get(route('dashboard'))->assertOk();
        $this->post(route('impersonation.stop'))->assertRedirect(route('admin.clients.show', $client));
        auth()->forgetGuards();
        $this->get(route('admin.dashboard'))->assertOk();
        $this->assertSame($token, $client->fresh()->remember_token, 'the client\'s own remembered devices stay signed in');

        // The staff password changes meanwhile: this session is over and does not lead back into the admin.
        $this->post(route('admin.clients.login-as', $client));
        $admin->forceFill(['password' => 'Another#12345'])->save();
        auth()->forgetGuards();
        $this->post(route('impersonation.stop'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_disabled_staff_lose_a_client_session_too(): void
    {
        $staff = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create();
        $this->login($staff, route: 'admin.login.store');
        $this->post(route('admin.clients.login-as', $client))->assertRedirect(route('dashboard'));
        $staff->forceFill(['staff_disabled_at' => now()])->save();
        auth()->forgetGuards();
        $this->get(route('dashboard'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_a_closed_client_is_signed_out_at_the_next_request(): void
    {
        $user = User::factory()->create();
        $cookie = $this->login($user, more: ['remember' => '1'])->getCookie($name = Auth::guard()->getRecallerName())->getValue();
        $this->get(route('dashboard'))->assertOk();
        $user->forceFill(['status' => 'closed'])->save();
        auth()->forgetGuards();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertSee('This account is closed');

        $this->resume([]);
        $this->withCookie($name, $cookie)->post(route('dashboard.account.pin'))->assertRedirect();
        $this->assertGuest();
    }
}
