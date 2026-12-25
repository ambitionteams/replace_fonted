<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\StaffInviteMail;
use App\Models\StaffRole;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Staff members: add (new account or an existing one), change role, disable / enable, remove staff access.
 * At least one active Administrator always remains, and nobody can lock themselves out from here.
 */
class StaffController extends Controller
{
    public function index(): View
    {
        return view('admin.staff.index', [
            'staff' => User::whereIn('role', User::STAFF_ROLES)->with('staffRole')->orderBy('name')->get(),
            'roles' => StaffRole::orderByDesc('is_system')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'staff_role_id' => ['required', 'integer', 'exists:staff_roles,id'],
            'password' => ['nullable', 'string', 'max:120', \App\Support\PasswordRules::account()],
        ]);
        $email = strtolower(trim($data['email']));
        $password = $data['password'] ?? null;
        $role = StaffRole::findOrFail($data['staff_role_id']);
        if ($role->isAdministrator() && ! $request->user()->isAdministrator()) {
            return back()->withInput()->with('error', 'Only an Administrator can make someone an Administrator or change an Administrator.');
        }

        $user = User::where('email', $email)->first();
        if ($user?->isStaff()) {
            return back()->withInput()->with('error', "{$email} is already on the team. Change their role in the list.");
        }

        $invite = false;
        if (! $user) {
            $user = User::create(['name' => $data['name'], 'email' => $email, 'password' => $password ?: Str::password(24)]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $invite = ! $password;
        }
        $this->assign($user, $role);
        $user->forceFill(['status' => 'active', 'staff_disabled_at' => null])->save();
        Audit::log('staff.added', $user, ['email' => $email, 'role' => $role->slug, 'new_account' => $user->wasRecentlyCreated]);

        if ($invite) {
            try {
                Mail::to($email)->send(new StaffInviteMail($user->name, $email, $role->name));
            } catch (\Throwable $e) {
                report($e);
                $invite = false;
            }
        }

        return back()->with('status', "{$email} added as {$role->name}.".($invite ? ' We emailed them how to choose a password (Forgot password? on the staff login page, no link).' : '').' They sign in at the staff login and must turn on two-factor sign-in.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, User::STAFF_ROLES, true), 404);
        $data = $request->validate(['staff_role_id' => ['required', 'integer', 'exists:staff_roles,id']]);
        $role = StaffRole::findOrFail($data['staff_role_id']);

        // Owner 2026-12-22: staff stay staff. Only an Administrator gives or takes the Administrator role, and nobody changes their own role.
        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot change your own role.');
        }
        if (($role->isAdministrator() || $user->isAdministrator()) && ! $request->user()->isAdministrator()) {
            return back()->with('error', 'Only an Administrator can make someone an Administrator or change an Administrator.');
        }
        if ($error = $this->wouldLoseLastAdmin($user, $role->isAdministrator())) {
            return back()->with('error', $error);
        }
        $from = $user->staffRoleName();
        $this->assign($user, $role);
        Audit::log('staff.role_changed', $user, ['from' => $from, 'to' => $role->name]);

        return back()->with('status', "{$user->email} is now {$role->name}.");
    }

    /** Disable / enable staff access (the account itself keeps working as a client account). */
    public function toggle(Request $request, User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, User::STAFF_ROLES, true), 404);
        $disable = $user->staff_disabled_at === null;
        if ($user->isAdministrator() && ! $request->user()->isAdministrator()) {
            return back()->with('error', 'Only an Administrator can make someone an Administrator or change an Administrator.');
        }
        if ($disable && $user->is($request->user())) {
            return back()->with('error', 'You cannot disable your own access.');
        }
        if ($disable && ($error = $this->wouldLoseLastAdmin($user, false))) {
            return back()->with('error', $error);
        }
        $user->forceFill(['staff_disabled_at' => $disable ? now() : null])->save();
        Audit::log($disable ? 'staff.disabled' : 'staff.enabled', $user, ['email' => $user->email]);

        return back()->with('status', $user->email.($disable ? ' can no longer open the admin area.' : ' can use the admin area again.'));
    }

    /** Remove staff access: the account becomes a client account. */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, User::STAFF_ROLES, true), 404);
        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot remove your own staff access.');
        }
        if ($user->isAdministrator() && ! $request->user()->isAdministrator()) {
            return back()->with('error', 'Only an Administrator can make someone an Administrator or change an Administrator.');
        }
        if ($error = $this->wouldLoseLastAdmin($user, false)) {
            return back()->with('error', $error);
        }
        $from = $user->staffRoleName();
        $user->forceFill(['role' => 'client', 'staff_role_id' => null, 'staff_disabled_at' => null])->save();
        Audit::log('staff.removed', $user, ['email' => $user->email, 'role' => $from]);

        return back()->with('status', "{$user->email} no longer has staff access.");
    }

    private function assign(User $user, StaffRole $role): void
    {
        $user->forceFill(['role' => $role->legacyRole(), 'staff_role_id' => $role->id])->save();
        $user->setRelation('staffRole', $role);
    }

    private function wouldLoseLastAdmin(User $user, bool $staysAdmin): ?string
    {
        if ($staysAdmin || ! $user->isAdministrator() || $user->status !== 'active') {
            return null;
        }

        return User::activeAdministrators()->whereKeyNot($user->id)->exists() ? null : 'At least one active administrator must remain.';
    }
}
