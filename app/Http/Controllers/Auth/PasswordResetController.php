<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\OneTimeCode;
use App\Support\Audit;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Forgot password with a 6-digit code (owner, 2026-12-12: no links in any email). Step 1: the email; we send a code
 * (OneTimeCode "password_reset", 10 minutes, 5 tries). Step 2: code + new password. The answer is the same whether or
 * not the account exists, so the form cannot be used to discover customers.
 */
class PasswordResetController extends Controller
{
    private const SESSION = 'password_reset_email';

    public function __construct(private readonly OneTimeCode $codes) {}

    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:190']]);
        app(\App\Services\Security\Captcha::class)->check($request);
        $email = strtolower(trim((string) $request->string('email')));
        $user = User::where('email', $email)->first();

        if ($user && ! $user->isClosed() && ! $this->codes->waitSeconds($user, 'password_reset')) {
            try {
                $this->codes->send($user, 'password_reset');
            } catch (Throwable $e) {
                report($e);
            }
        }
        $request->session()->put(self::SESSION, $email);

        return redirect()->route('password.reset')
            ->with('status', 'If an account uses '.$email.', we have emailed it a 6-digit code. It works for '.OneTimeCode::TTL_MINUTES.' minutes.');
    }

    public function edit(Request $request): View|RedirectResponse
    {
        $email = $request->session()->get(self::SESSION);
        if (! $email) {
            return redirect()->route('password.request');
        }

        return view('auth.reset-password', ['email' => $email]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'string', 'max:10'],
            'password' => ['required', 'confirmed', \App\Support\PasswordRules::account()],
        ]);
        app(\App\Services\Security\Captcha::class)->check($request);
        $user = User::where('email', strtolower(trim($data['email'])))->first();
        $error = $user && ! $user->isClosed()
            ? $this->codes->verify($user, 'password_reset', $data['code'])
            : 'no account';
        if ($error) {
            // One answer for every failure (wrong, expired, too many tries, no account), so it never tells whether an email has an account.
            return back()->withErrors(['code' => 'That code is not right or has expired. Check the latest email from us, or send a new code.']);
        }

        $user->forceFill(['password' => $data['password'], 'legacy_password' => null, 'remember_token' => Str::random(60)])->save();
        \Illuminate\Support\Facades\RateLimiter::clear('login-email:'.sha1(strtolower(trim((string) $user->email))));
        event(new PasswordReset($user));
        Audit::log('auth.password_reset', $user, ['by' => 'email code'], $user->id);
        $request->session()->forget(self::SESSION);

        return redirect()->route('login')->with('status', 'Your password is changed. Log in with the new one.');
    }
}
