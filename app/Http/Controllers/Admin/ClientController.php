<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));

        return view('admin.clients.index', [
            'q' => $q,
            'clients' => User::query()
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('email', 'like', "%{$q}%")
                    ->orWhere('name', 'like', "%{$q}%")->orWhere('company', 'like', "%{$q}%")->orWhere('gstin', 'like', "%{$q}%")
                    ->orWhere('legacy_whmcs_client_id', ctype_digit($q) ? (int) $q : -1)))
                ->when($request->query('role'), fn ($query, $role) => $query->where('role', $role))
                ->withCount(['services' => fn ($s) => $s->where('status', 'active'), 'domains' => fn ($d) => $d->where('status', 'active')])
                ->latest('id')->paginate(50)->withQueryString(),
        ]);
    }

    public function show(User $user): View
    {
        return view('admin.clients.show', [
            'client' => $user->load(['services' => fn ($q) => $q->latest(), 'domains' => fn ($q) => $q->latest()]),
            'invoices' => $user->invoices()->latest('id')->limit(20)->get(),
            'tickets' => $user->tickets()->latest('id')->limit(10)->get(),
            'walletLines' => $user->walletTransactions()->limit(5)->get(),
            'walletCurrency' => $user->wallet_currency ?? app(\App\Services\Billing\BillingService::class)->currencyFor($user),
        ]);
    }

    /** Account status (clients.edit) and, with staff.manage, the role. */
    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'status' => ['required', Rule::in(['active', 'inactive', 'closed'])],
        ]);
        if ($data['role'] !== $user->role) {
            // Giving or taking staff access is a Team permission (roles are assigned at /{admin}/staff).
            abort_unless($request->user()->hasPermission('staff.manage'), 403, 'Your role cannot change staff access.');
        }
        if ($user->is($request->user()) && ($data['role'] !== $user->role || $data['status'] !== 'active')) {
            return back()->with('error', 'You cannot change your own access here.');
        }
        if ($user->isAdministrator() && ($data['role'] !== 'admin' || $data['status'] !== 'active') && User::activeAdministrators()->count() <= 1) {
            return back()->with('error', 'At least one active administrator must remain.');
        }
        $user->forceFill($data)->save();
        Audit::log('user.updated', $user, $data);

        return back()->with('status', 'Account updated.');
    }
}
