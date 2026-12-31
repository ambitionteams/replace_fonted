<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\EmailCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Enter the 6-digit email code (or get a new one). Verified accounts go on to where they were heading. */
class EmailVerificationController extends Controller
{
    public function __construct(private readonly EmailCode $codes) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! \App\Support\EmailVerification::pendingFor($user)) {
            return redirect()->intended(route('dashboard'));
        }

        return view('auth.verify-email', ['user' => $user, 'wait' => $this->codes->waitSeconds($user)]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string']]);
        $code = preg_replace('/\D/', '', $data['code']);
        $user = $request->user();

        if (! \App\Support\EmailVerification::pendingFor($user)) {
            return redirect()->intended(route('dashboard'));
        }
        if (strlen($code) !== 6) {
            return back()->withErrors(['code' => 'Enter the 6-digit code from the email.']);
        }
        if ($error = $this->codes->verify($user, $code)) {
            return back()->withErrors(['code' => $error]);
        }
        app(\App\Services\Mail\WelcomeEmail::class)->send($user); // email confirmed: welcome now

        return redirect()->intended(route('dashboard'))->with('status', 'Email verified. Welcome to '.config('ambition.brand').'.');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! \App\Support\EmailVerification::pendingFor($user)) {
            return redirect()->intended(route('dashboard'));
        }
        if ($wait = $this->codes->waitSeconds($user)) {
            return back()->withErrors(['code' => "Please wait {$wait} seconds before asking for a new code."]);
        }
        try {
            $this->codes->send($user);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Could not send the email verification code.', ['user' => $user->id, 'error' => $e->getMessage()]);

            return back()->withErrors(['code' => 'We could not send the code just now. Please wait a minute and try again, or contact our support team.']);
        }

        return back()->with('status', 'We sent a new code to '.$user->email.'.');
    }
}
