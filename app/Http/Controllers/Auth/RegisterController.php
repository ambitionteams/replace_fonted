<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Services\Auth\EmailCode;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/** Client sign-up (personal or business). A 6-digit code verifies the email before checkout; the address comes at checkout. */
class RegisterController extends Controller
{
    public function show(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request, EmailCode $codes): RedirectResponse
    {
        app(\App\Services\Security\Captcha::class)->check($request);
        $user = User::create($request->account());

        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();

        if (! \App\Support\EmailVerification::required()) {
            app(\App\Services\Mail\WelcomeEmail::class)->send($user); // no email code: welcome now

            return redirect()->intended(route('dashboard'))->with('status', 'Account created. Welcome!');
        }

        try {
            $codes->send($user);
        } catch (Throwable $e) {
            Log::error('Could not send the email verification code.', ['user' => $user->id, 'error' => $e->getMessage()]);
        }

        // The verify page sends them on to checkout (or wherever they were going) once the code is entered.
        return redirect()->route('verify-email')->with('status', 'Account created. We sent a 6-digit code to '.$user->email.'.');
    }
}
