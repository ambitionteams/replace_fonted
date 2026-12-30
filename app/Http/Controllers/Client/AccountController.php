<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountRequest;
use App\Support\Audit;
use App\Support\PasswordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Profile, billing address (used on future invoices only) and password. */
class AccountController extends Controller
{
    public function edit(Request $request): View
    {
        return view('dashboard.account', ['user' => $request->user()]);
    }

    public function update(AccountRequest $request): RedirectResponse
    {
        $request->user()->update($request->billingDetails()); // never the email: only staff change it

        return back()->with('status', 'Details saved. New invoices use this address; past invoices keep the address they were issued to.');
    }

    /** New support PIN (the old one stops working). The audit line never holds the PIN itself. */
    public function regeneratePin(Request $request): RedirectResponse
    {
        $request->user()->regenerateSupportPin();
        Audit::log('client.support_pin_regenerated', $request->user());

        return redirect()->to(route('dashboard.account').'#support-pin')->with('status', 'New support PIN created. The old PIN no longer works.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', PasswordRules::account()],
        ]);
        $request->user()->update(['password' => $data['password']]);
        Auth::logoutOtherDevices($data['password']); // renews this browser's "remember me"; all other sessions end (AuthenticateSession)

        return back()->with('status', 'Password changed.');
    }
}
