<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\OneTimeCode;
use App\Services\Auth\TwoFactor;
use App\Services\Security\Captcha;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Client and staff sign-in. Passwords are checked by App\Auth\LegacyAwareUserProvider (bcrypt, or an imported
 * WHMCS hash that is upgraded on success). Accounts with two-factor go through a code step before the session starts:
 * an authenticator app (staff) or a 6-digit code emailed at every login (clients who switched on email two-step).
 */
class LoginController extends Controller
{
    private const CHALLENGE = 'login.two_factor';

    /** Wrong passwords allowed per typed email (from any IP) before that email is locked for LOCK_SECONDS. */
    public const MAX_FAILURES = 5;

    public const LOCK_SECONDS = 900;

    /** Wrong two-step codes allowed per sign-in before it must start again. */
    public const MAX_CODE_FAILURES = 5;

    /** Wrong app codes per account (over all sign-ins and IPs) before codes are refused for LOCK_SECONDS. */
    public const MAX_ACCOUNT_CODE_FAILURES = 10;

    public function show(): View
    {
        return view('auth.login');
    }

    /** Staff sign-in page on the admin path. Signed-in staff go straight to the admin area. */
    public function adminShow(Request $request): View|RedirectResponse
    {
        if ($request->user()?->isStaff()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    /** Same checks as the client login, but only staff accounts get in (clients see the same generic error). */
    public function adminStore(Request $request): RedirectResponse
    {
        return $this->attempt($request, staffOnly: true);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->attempt($request);
    }

    private function attempt(Request $request, bool $staffOnly = false): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        app(Captcha::class)->check($request); // before the password, so a robot cannot even lock an email
        $credentials['email'] = strtolower(trim($credentials['email']));

        // Brute force from many IPs: the route throttle counts per IP, this counts per typed email. Keyed on the
        // email as typed, so it says nothing about whether an account exists.
        $lockKey = 'login-email:'.sha1($credentials['email']);
        if (RateLimiter::tooManyAttempts($lockKey, self::MAX_FAILURES)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($lockKey) / 60));
            Audit::log('login.locked', null, ['email' => $credentials['email']]);
            throw ValidationException::withMessages([
                'email' => "Too many wrong passwords for this email. For your safety, try again in {$minutes} minutes or reset your password.",
            ]);
        }

        $provider = Auth::getProvider();
        $user = $provider->retrieveByCredentials(['email' => $credentials['email']]);
        if (! $user) {
            Hash::check($credentials['password'], self::dummyHash()); // same time as a real check: no account probing by timing
        }

        if (! $user || ! $provider->validateCredentials($user, $credentials) || ($staffOnly && ! $user->isStaff())) {
            RateLimiter::hit($lockKey, self::LOCK_SECONDS);
            Audit::log($staffOnly ? 'admin.login.failed' : 'login.failed', $user, ['email' => $credentials['email']], $user?->id);
            throw ValidationException::withMessages([
                'email' => 'That email and password don\'t match an account. Check both and try again.',
            ]);
        }
        RateLimiter::clear($lockKey);

        if ($user->isClosed()) {
            throw ValidationException::withMessages(['email' => 'This account is closed. Contact support if you need it reopened.']);
        }

        if ($user->hasTwoFactor() || $user->hasEmailTwoFactor()) {
            $method = $user->hasTwoFactor() ? 'app' : 'email';
            $sent = $method !== 'email' || self::mailCode($user);
            $request->session()->put(self::CHALLENGE, [
                'id' => $user->id,
                'remember' => $request->boolean('remember'),
                'admin' => $staffOnly,
                'method' => $method,
                'expires' => now()->addMinutes(10)->timestamp,
            ]);

            return redirect()->route('two-factor.challenge')->with($sent ? [] : ['error' => self::CODE_NOT_SENT]);
        }

        return $this->complete($request, $user, $request->boolean('remember'), $staffOnly);
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        $pending = $this->pending($request);
        if (! $pending) {
            return redirect()->route('login');
        }
        $method = $pending['method'] ?? 'app';
        $user = User::find($pending['id']);

        return view('auth.two-factor', [
            'method' => $method,
            'maskedEmail' => $user ? self::mask($user->email) : null,
            'wait' => $user && $method === 'email' ? app(OneTimeCode::class)->waitSeconds($user, 'login') : 0,
        ]);
    }

    /** Emails a new sign-in code (email two-step only), at most once a minute. */
    public function resend(Request $request, OneTimeCode $codes): RedirectResponse
    {
        $pending = $this->pending($request);
        $user = $pending ? User::find($pending['id']) : null;
        if (! $user || ($pending['method'] ?? 'app') !== 'email') {
            return redirect()->route('login');
        }
        if ($wait = $codes->waitSeconds($user, 'login')) {
            return back()->with('error', "Please wait {$wait} seconds before asking for another code.");
        }

        return self::mailCode($user)
            ? back()->with('status', 'We sent a new code. Check your inbox (and spam folder).')
            : back()->with('error', self::CODE_NOT_SENT);
    }

    private const CODE_NOT_SENT = 'We could not send the code just now. Please wait a minute and ask for a new one, or contact our support team.';

    /** A mail server that does not answer must not end in an error page. */
    private static function mailCode(User $user): bool
    {
        try {
            app(OneTimeCode::class)->send($user, 'login');

            return true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Could not send the login code.', ['user' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    private static function dummyHash(): string
    {
        static $hash;

        return $hash ??= Hash::make('not-a-real-password');
    }

    /** r***l@gmail.com */
    private static function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1).str_repeat('*', max(1, min(6, mb_strlen($name) - 2))).(mb_strlen($name) > 1 ? mb_substr($name, -1) : '').'@'.$domain;
    }

    public function verify(Request $request, TwoFactor $twoFactor, OneTimeCode $codes): RedirectResponse
    {
        $pending = $this->pending($request);
        if (! $pending) {
            return redirect()->route('login')->with('error', 'Your sign-in timed out. Please log in again.');
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = User::find($pending['id']);

        if (($pending['method'] ?? 'app') === 'email') {
            $error = $user ? $codes->verify($user, 'login', $data['code']) : 'Your sign-in timed out. Please log in again.';
            if ($error) {
                Audit::log('login.email_code_failed', $user, [], $user?->id);
                throw ValidationException::withMessages(['code' => $error]);
            }
        } elseif ($user && RateLimiter::tooManyAttempts('two-factor:'.$user->id, self::MAX_ACCOUNT_CODE_FAILURES)) {
            // Someone who knows the password must not get endless tries by signing in again and again.
            $request->session()->forget(self::CHALLENGE);
            Audit::log('login.two_factor_locked', $user, [], $user->id);

            return redirect()->route($pending['admin'] ?? false ? 'admin.login' : 'login')->with('error', 'Too many wrong codes for this account. Try again in 15 minutes.');
        } elseif (! $user || ! $twoFactor->verify($user, $data['code'])) {
            RateLimiter::hit('two-factor:'.$user?->id, self::LOCK_SECONDS);
            Audit::log('login.two_factor_failed', $user, [], $user?->id);
            $failures = (int) ($pending['failures'] ?? 0) + 1;
            if ($failures >= self::MAX_CODE_FAILURES) {
                $request->session()->forget(self::CHALLENGE);

                return redirect()->route($pending['admin'] ?? false ? 'admin.login' : 'login')->with('error', 'Too many wrong codes. Please sign in again.');
            }
            $request->session()->put(self::CHALLENGE.'.failures', $failures);
            throw ValidationException::withMessages(['code' => 'That code didn\'t work. Use the current code from your app, or a recovery code.']);
        }

        RateLimiter::clear('two-factor:'.$user->id);
        $request->session()->forget(self::CHALLENGE);

        return $this->complete($request, $user, $pending['remember'], (bool) ($pending['admin'] ?? false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        if (\App\Support\Impersonation::active()) {
            return $this->backToAdmin($request); // staff signed in as a client go back to the admin, not out
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    /** Ends "Log in as client": the staff member is signed in again and lands on that client's admin page. */
    public function backToAdmin(Request $request): RedirectResponse
    {
        $clientId = \App\Support\Impersonation::current()['client'] ?? null;
        $staff = \App\Support\Impersonation::stop($request);
        if (! $staff) {
            return redirect()->route('admin.login')->with('status', 'Please sign in again.');
        }

        return redirect()->route($clientId ? 'admin.clients.show' : 'admin.dashboard', $clientId ? [$clientId] : [])->with('status', 'Back in the admin.');
    }

    private function complete(Request $request, User $user, bool $remember, bool $admin = false): RedirectResponse
    {
        if ($admin) {
            Auth::login($user, $remember);
            $request->session()->regenerate();
            Audit::log('admin.login', $user);

            return redirect()->intended(route('admin.dashboard'));
        }

        Auth::login($user, $remember);
        $request->session()->regenerate();
        Audit::log('login', $user);

        return redirect()->intended($user->isStaff() && Route::has('admin.dashboard') ? route('admin.dashboard') : route('dashboard'));
    }

    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::CHALLENGE);
        if (! is_array($pending) || ($pending['expires'] ?? 0) < now()->timestamp) {
            $request->session()->forget(self::CHALLENGE);

            return null;
        }

        return $pending;
    }
}
