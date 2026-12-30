<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Owner 2026-12-14: attack tests for sign-in and search. SQL injection payloads must never log anyone in, error out or
 * change data; brute force is limited per IP (route throttle) and per email (any IP); two-step codes have a retry limit;
 * every page carries the browser hardening headers.
 */
class LoginAttackTest extends TestCase
{
    use RefreshDatabase;

    /** Classic payloads (auth bypass, UNION, stacked queries, time-based, comment tricks, encodings). */
    public const PAYLOADS = [
        "' OR '1'='1", "' OR 1=1 --", "' OR 1=1#", "\" OR \"\"=\"", "admin'--", "') OR ('1'='1",
        "' UNION SELECT email, password FROM users --", "1; DROP TABLE users; --", "'; UPDATE users SET role='admin' --",
        "' AND SLEEP(5) --", "'||(SELECT randomblob(500000000))||'", "%27%20OR%201%3D1", "\\' OR 1=1 /*", "' OR ''='",
    ];

    public function test_sql_injection_in_the_login_form_never_logs_in_or_errors(): void
    {
        $victim = User::factory()->create(['email' => 'victim@client.in', 'password' => 'Correct-Horse-9']);
        $users = User::count();

        foreach (self::PAYLOADS as $i => $payload) {
            // Payload as the password of a real account, and as the email (with and without a valid shape).
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($i + 1)]);
            foreach ([
                ['email' => 'victim@client.in', 'password' => $payload],
                ['email' => $payload, 'password' => $payload],
                ['email' => "victim@client.in{$payload}", 'password' => 'x'],
                ['email' => ['victim@client.in'], 'password' => ['x']],
            ] as $form) {
                $response = $this->post(route('login.store'), $form);
                $this->assertLessThan(500, $response->status(), 'Server error for '.json_encode($form));
                $this->assertGuest();
            }
            $this->assertLessThan(500, $this->post(route('admin.login.store'), ['email' => $payload, 'password' => $payload])->status());
            $this->assertGuest();
        }

        $this->assertSame($users, User::count());
        $this->assertSame('client', $victim->fresh()->role);
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('users'));
    }

    public function test_sql_injection_in_search_and_lookups_is_treated_as_text(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create(['email' => 'secret@client.in']);
        $other = User::factory()->create(['email' => 'other@client.in']);

        foreach (self::PAYLOADS as $payload) {
            $this->actingAs($admin)->get(route('admin.clients', ['q' => $payload]))->assertOk()->assertDontSee('secret@client.in');
            $this->assertLessThan(500, $this->actingAs($client)->get(route('dashboard.search', ['q' => $payload]))->status());
            $this->assertLessThan(500, $this->getJson(route('domains.check', ['domain' => $payload]))->status());
        }
        // A client's search never reaches another account's data, whatever the input.
        $this->actingAs($client)->get(route('dashboard.search', ['q' => "' OR 1=1 --"]))->assertDontSee('other@client.in');
        $this->assertSame(3, User::count());
    }

    public function test_one_email_is_locked_after_five_wrong_passwords_from_any_ip(): void
    {
        User::factory()->create(['email' => 'target@client.in', 'password' => 'Correct-Horse-9']);

        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"]) // a different IP each time
                ->post(route('login.store'), ['email' => 'target@client.in', 'password' => "guess-{$i}"])
                ->assertSessionHasErrors(['email' => 'That email and password don\'t match an account. Check both and try again.']);
        }
        // Even the right password is refused until the lock ends; the message is the same for unknown emails.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post(route('login.store'), ['email' => 'TARGET@client.in ', 'password' => 'Correct-Horse-9'])
            ->assertSessionHasErrors(['email' => 'Too many wrong passwords for this email. For your safety, try again in 15 minutes or reset your password.']);
        $this->assertGuest();
        $this->assertTrue(AuditLog::where('action', 'login.locked')->exists());

        $this->travel(16)->minutes();
        $this->post(route('login.store'), ['email' => 'target@client.in', 'password' => 'Correct-Horse-9'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_the_route_throttle_stops_one_ip_spraying_many_emails(): void
    {
        foreach (range(1, 10) as $i) {
            $this->post(route('login.store'), ['email' => "user{$i}@client.in", 'password' => 'x'])->assertStatus(302);
        }
        $this->post(route('login.store'), ['email' => 'user11@client.in', 'password' => 'x'])->assertStatus(429);
    }

    public function test_two_step_code_guessing_ends_the_sign_in_after_five_tries(): void
    {
        config(['admin.require_two_factor' => false]);
        $secret = app(Totp::class)->generateSecret();
        $user = User::factory()->create(['email' => 'staff@client.in', 'password' => 'Correct-Horse-9', 'role' => 'billing']);
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

        $this->post(route('login.store'), ['email' => 'staff@client.in', 'password' => 'Correct-Horse-9'])->assertRedirect(route('two-factor.challenge'));
        foreach (range(1, 4) as $i) {
            $this->post(route('two-factor.verify'), ['code' => '00000'.$i])->assertSessionHasErrors('code');
        }
        $this->post(route('two-factor.verify'), ['code' => '000005'])->assertRedirect(route('login'))->assertSessionHas('error');
        $this->post(route('two-factor.verify'), ['code' => app(Totp::class)->code($secret)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_session_is_renewed_at_login_and_pages_carry_security_headers(): void
    {
        User::factory()->create(['email' => 'ok@client.in', 'password' => 'Correct-Horse-9']);
        $this->get(route('login'))->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $before = session()->getId();
        $this->post(route('login.store'), ['email' => 'ok@client.in', 'password' => 'Correct-Horse-9'])->assertRedirect(route('dashboard'));
        $this->assertNotSame($before, session()->getId());

        // Clients never reach the admin area; guests never reach the dashboard.
        $this->get(route('admin.dashboard'))->assertNotFound();
        $this->post(route('logout'));
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    /** Asking for a new code every minute must not give endless tries at somebody else's password (audit 2026-12-31). */
    public function test_wrong_reset_codes_are_limited_per_account_over_all_codes(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $codes = app(\App\Services\Auth\OneTimeCode::class);
        $user = User::factory()->create();
        $right = function () use (&$code) {
            \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\OneTimeCodeMail::class, function ($m) use (&$code) {
                $code = $m->code;

                return true;
            });

            return $code;
        };

        foreach (range(1, 2) as $sent) {
            $codes->send($user, 'password_reset');
            foreach (range(1, 5) as $try) {
                $codes->verify($user, 'password_reset', 'x');
            }
        }
        $codes->send($user, 'password_reset');
        $this->assertStringContainsString('Try again in an hour', (string) $codes->verify($user, 'password_reset', $right()));

        $this->travel(61)->minutes();
        $codes->send($user, 'password_reset');
        $this->assertNull($codes->verify($user, 'password_reset', $right()));
    }
}
