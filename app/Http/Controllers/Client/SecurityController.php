<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

/**
 * Two-step sign-in. Clients: a 6-digit code emailed at every login, switched on/off with the password (owner, 2026-12-12).
 * Staff (and clients who set it up before): an authenticator app with recovery codes.
 * The same actions serve the admin (admin.security*, owner 2026-12-16): staff never leave the admin to set them up.
 */
class SecurityController extends Controller
{
    private const PENDING = 'two_factor.pending_secret';

    public function __construct(private readonly Totp $totp, private readonly TwoFactor $twoFactor) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $secret = $this->pendingSecret($request);
        $setup = null;
        if ($secret && ! $user->hasTwoFactor()) {
            $uri = $this->totp->uri($secret, $user->email, config('ambition.brand'));
            $setup = ['secret' => trim(chunk_split($secret, 4, ' ')), 'qr' => $this->totp->qrSvg($uri)];
        }

        return view($request->routeIs('admin.*') ? 'admin.security' : 'dashboard.security', [
            'user' => $user,
            'setup' => $setup,
            'recoveryCodes' => session('recovery_codes'),
            'recoveryLeft' => count((array) $user->two_factor_recovery_codes),
        ]);
    }

    /** Email two-step on/off (password required). Staff can also switch it for a client at admin.clients.two-factor. */
    public function emailCode(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('emailCode', [
            'enabled' => ['required', 'boolean'],
            'current_password' => ['required', 'current_password'],
        ]);
        $on = (bool) $data['enabled'];
        $request->user()->forceFill(['email_two_factor_at' => $on ? now() : null])->save();
        Audit::log($on ? 'two_factor.email_enabled' : 'two_factor.email_disabled', $request->user());

        return redirect()->route($this->home($request))->with('status', $on
            ? 'Two-step sign-in is on. From your next login we will email you a 6-digit code.'
            : 'Two-step sign-in is off. Your account now needs only your password.');
    }

    /** Authenticator apps are for staff accounts; clients use the emailed code. */
    public function start(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isStaff(), 404);
        $request->session()->put(self::PENDING, Crypt::encryptString($this->totp->generateSecret()));

        return redirect()->route($this->home($request));
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $secret = $this->pendingSecret($request);
        if (! $secret) {
            return redirect()->route($this->home($request))->with('error', 'Set-up expired. Start again.');
        }

        $codes = $this->twoFactor->enable($request->user(), $secret, $data['code']);
        if (! $codes) {
            return back()->withErrors(['code' => 'That code didn\'t match. Check the time on your phone and enter the newest code.']);
        }
        $request->session()->forget(self::PENDING);
        Audit::log('two_factor.enabled', $request->user());

        return redirect()->route($this->home($request))->with('status', 'Two-factor sign-in is on.')->with('recovery_codes', $codes);
    }

    public function recovery(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['current_password' => ['required', 'current_password']]);
        $codes = $this->twoFactor->regenerateRecoveryCodes($request->user());
        Audit::log('two_factor.recovery_regenerated', $request->user());

        return redirect()->route($this->home($request))->with('status', 'New recovery codes created. The old ones no longer work.')->with('recovery_codes', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['current_password' => ['required', 'current_password']]);
        $this->twoFactor->disable($request->user());
        Audit::log('two_factor.disabled', $request->user());

        return redirect()->route($this->home($request))->with('status', 'Two-factor sign-in is off.');
    }

    /** Staff password change inside the admin (clients change theirs at dashboard.account.password). */
    public function password(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', \App\Support\PasswordRules::account()],
        ]);
        $request->user()->update(['password' => $data['password']]);
        Auth::logoutOtherDevices($data['password']); // renews this browser's "remember me"; all other sessions end (AuthenticateSession)
        Audit::log('account.password_changed', $request->user());

        return redirect()->route($this->home($request))->with('status', 'Password changed.');
    }

    /** Where to come back to: the admin page when the request came from the admin. */
    private function home(Request $request): string
    {
        return $request->routeIs('admin.*') ? 'admin.security' : 'dashboard.security';
    }

    private function pendingSecret(Request $request): ?string
    {
        $value = $request->session()->get(self::PENDING);
        try {
            return $value ? Crypt::decryptString($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
