<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\OneTimeCode;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * A staff member's own profile in the admin: name and login email. A new email is changed only after the current
 * password and a 6-digit code sent to the NEW address (so two-step codes are sure to arrive there). Audited.
 */
class ProfileController extends Controller
{
    private const SESSION = 'admin.profile.new_email';

    public function __construct(private readonly OneTimeCode $codes) {}

    public function show(Request $request): View
    {
        return view('admin.profile', [
            'user' => $request->user(),
            'pending' => $request->session()->get(self::SESSION),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('profile', ['name' => ['required', 'string', 'max:120']]);
        $request->user()->forceFill(['name' => trim($data['name'])])->save();
        Audit::log('staff.profile_updated', $request->user());

        return back()->with('status', 'Name saved.');
    }

    /** Step 1: current password + new email, then a code goes to the new address. */
    public function requestEmail(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validateWithBag('email', [
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required', 'current_password'],
        ]);
        $new = strtolower(trim($data['email']));
        if ($new === $user->email) {
            return back()->with('status', 'That is already your login email.');
        }
        if ($wait = $this->codes->waitSeconds($user, 'email_change')) {
            return back()->withErrors(['email' => "Please wait {$wait} seconds before asking for another code."], 'email');
        }

        try {
            $this->codes->send($user, 'email_change', ['to' => $new]);
        } catch (Throwable $e) {
            report($e);
            $this->codes->forget($user, 'email_change');

            return back()->withInput()->withErrors(['email' => 'We could not send the code: outgoing email is not working. Check Settings > Outgoing email, then try again.'], 'email');
        }
        $request->session()->put(self::SESSION, $new);
        Audit::log('staff.email_change_requested', $user, ['new_email' => $new]);

        return redirect()->to(route('admin.profile').'#login-email')->with('status', "We sent a 6-digit code to {$new}. Enter it below to finish.");
    }

    /** Step 2: the code from the new mailbox changes the login email. */
    public function confirmEmail(Request $request): RedirectResponse
    {
        $user = $request->user();
        $new = $request->session()->get(self::SESSION);
        if (! $new) {
            return redirect()->to(route('admin.profile').'#login-email')->with('error', 'Start again: enter the new email and your password.');
        }
        $data = $request->validateWithBag('emailCode', ['code' => ['required', 'string', 'max:12']]);
        if ($error = $this->codes->verify($user, 'email_change', $data['code'])) {
            return back()->withErrors(['code' => $error], 'emailCode');
        }
        if (User::where('email', $new)->whereKeyNot($user->id)->exists()) {
            $request->session()->forget(self::SESSION);

            return back()->with('error', "{$new} is now used by another account. Pick another email.");
        }

        $old = $user->email;
        $user->forceFill(['email' => $new, 'email_verified_at' => now()])->save();
        $request->session()->forget(self::SESSION);
        RateLimiter::clear('login-email:'.sha1($old));
        Audit::log('staff.email_changed', $user, ['old_email' => $old, 'new_email' => $new]);

        return redirect()->to(route('admin.profile').'#login-email')->with('status', "Your login email is now {$new}. Use it the next time you sign in.");
    }

    public function cancelEmail(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);
        $this->codes->forget($request->user(), 'email_change');

        return redirect()->to(route('admin.profile').'#login-email')->with('status', 'Email change cancelled. Your login email is unchanged.');
    }
}
