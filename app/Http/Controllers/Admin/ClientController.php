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

    /** Role and account status (admins only). */
    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'status' => ['required', Rule::in(['active', 'inactive', 'closed'])],
        ]);
        if ($user->is($request->user()) && ($data['role'] !== 'admin' || $data['status'] !== 'active')) {
            return back()->with('error', 'You cannot remove your own admin access.');
        }
        $user->forceFill($data)->save();
        Audit::log('user.updated', $user, $data);

        return back()->with('status', 'Account updated.');
    }
}
