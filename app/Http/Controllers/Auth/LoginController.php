<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\TwoFactor;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Client and staff sign-in. Passwords are checked by App\Auth\LegacyAwareUserProvider (bcrypt, or an imported
 * WHMCS hash that is upgraded on success). Accounts with two-factor go through a code step before the session starts.
 */
class LoginController extends Controller
{
    private const CHALLENGE = 'login.two_factor';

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
        $credentials['email'] = strtolower(trim($credentials['email']));

        $provider = Auth::getProvider();
        $user = $provider->retrieveByCredentials(['email' => $credentials['email']]);

        if (! $user || ! $provider->validateCredentials($user, $credentials) || ($staffOnly && ! $user->isStaff())) {
            Audit::log($staffOnly ? 'admin.login.failed' : 'login.failed', $user, ['email' => $credentials['email']], $user?->id);
            throw ValidationException::withMessages([
                'email' => 'That email and password don\'t match an account. Check both and try again.',
            ]);
        }

        if ($user->isClosed()) {
            throw ValidationException::withMessages(['email' => 'This account is closed. Contact support if you need it reopened.']);
        }

        if ($user->hasTwoFactor()) {
            $request->session()->put(self::CHALLENGE, [
                'id' => $user->id,
                'remember' => $request->boolean('remember'),
                'admin' => $staffOnly,
                'expires' => now()->addMinutes(10)->timestamp,
            ]);

            return redirect()->route('two-factor.challenge');
        }

        return $this->complete($request, $user, $request->boolean('remember'), $staffOnly);
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.two-factor') : redirect()->route('login');
    }

    public function verify(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $pending = $this->pending($request);
        if (! $pending) {
            return redirect()->route('login')->with('error', 'Your sign-in timed out. Please log in again.');
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = User::find($pending['id']);

        if (! $user || ! $twoFactor->verify($user, $data['code'])) {
            Audit::log('login.two_factor_failed', $user, [], $user?->id);
            throw ValidationException::withMessages(['code' => 'That code didn\'t work. Use the current code from your app, or a recovery code.']);
        }

        $request->session()->forget(self::CHALLENGE);

        return $this->complete($request, $user, $pending['remember'], (bool) ($pending['admin'] ?? false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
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
