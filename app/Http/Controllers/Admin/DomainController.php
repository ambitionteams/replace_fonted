<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Services\Registrars\DomainOperations;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DomainController extends Controller
{
    public function index(Request $request): View
    {
        $q = strtolower(trim((string) $request->query('q')));

        return view('admin.domains', [
            'q' => $q,
            'domains' => Domain::with('user', 'registrar')
                ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
                ->when($request->boolean('errors'), fn ($query) => $query->whereNotNull('sync_error'))
                ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
                ->orderBy('expires_at')->paginate(50)->withQueryString(),
        ]);
    }

    public function action(Request $request, Domain $domain, DomainOperations $ops): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['sync', 'register', 'transfer', 'activate', 'expiry'])],
            'expires_at' => ['required_if:action,expiry', 'nullable', 'date'],
        ]);

        if (in_array($data['action'], ['register', 'transfer'], true)) {
            $domain->forceFill(['status' => $data['action'] === 'transfer' ? 'pending_transfer' : 'active'])->save();
        }

        [$ok, $message] = match ($data['action']) {
            'sync' => $ops->sync($domain),
            'register', 'transfer' => $ops->activate($domain, $data['action'], 1),
            // Done by hand at the registrar: record it here.
            'activate' => [(bool) $domain->forceFill(['status' => 'active', 'sync_error' => null, 'registered_at' => $domain->registered_at ?? now()])->save(), null],
            'expiry' => [(bool) $domain->forceFill(['expires_at' => $data['expires_at']])->save(), null],
        };
        Audit::log('domain.admin_'.$data['action'], $domain, ['ok' => $ok]);

        return back()->with($ok ? 'status' : 'error', $ok ? "{$domain->name}: {$data['action']} done." : "{$domain->name}: ".($domain->fresh()->sync_error ?? $message));
    }
}
