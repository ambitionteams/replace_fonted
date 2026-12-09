<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountRequest;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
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
        $request->user()->update($request->billingDetails() + ['email' => strtolower($request->validated('email'))]);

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
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $request->user()->update(['password' => $data['password']]);

        return back()->with('status', 'Password changed.');
    }
}
