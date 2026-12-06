<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Client sign-up with the billing details a GST invoice needs (GSTIN optional). */
class RegisterController extends Controller
{
    public function show(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $user = User::create($request->billingDetails() + [
            'email' => strtolower($request->validated('email')),
            'password' => $request->validated('password'),
        ]);

        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();

        // Back to checkout when the cart sent them here.
        return redirect()->intended(route('dashboard'))->with('status', 'Welcome to '.config('ambition.brand').'. Your account is ready.');
    }
}
