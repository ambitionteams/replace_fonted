<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

/** Two-factor sign-in: set up with an authenticator app, recovery codes, turn off (password required). */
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

        return view('dashboard.security', [
            'user' => $user,
            'setup' => $setup,
            'recoveryCodes' => session('recovery_codes'),
            'recoveryLeft' => count((array) $user->two_factor_recovery_codes),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $request->session()->put(self::PENDING, Crypt::encryptString($this->totp->generateSecret()));

        return redirect()->route('dashboard.security');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $secret = $this->pendingSecret($request);
        if (! $secret) {
            return redirect()->route('dashboard.security')->with('error', 'Set-up expired. Start again.');
        }

        $codes = $this->twoFactor->enable($request->user(), $secret, $data['code']);
        if (! $codes) {
            return back()->withErrors(['code' => 'That code didn\'t match. Check the time on your phone and enter the newest code.']);
        }
        $request->session()->forget(self::PENDING);
        Audit::log('two_factor.enabled', $request->user());

        return redirect()->route('dashboard.security')->with('status', 'Two-factor sign-in is on.')->with('recovery_codes', $codes);
    }

    public function recovery(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['current_password' => ['required', 'current_password']]);
        $codes = $this->twoFactor->regenerateRecoveryCodes($request->user());
        Audit::log('two_factor.recovery_regenerated', $request->user());

        return redirect()->route('dashboard.security')->with('status', 'New recovery codes created. The old ones no longer work.')->with('recovery_codes', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['current_password' => ['required', 'current_password']]);
        $this->twoFactor->disable($request->user());
        Audit::log('two_factor.disabled', $request->user());

        return redirect()->route('dashboard.security')->with('status', 'Two-factor sign-in is off.');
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
