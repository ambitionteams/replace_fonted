<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\Registrar;
use App\Services\Registrars\DomainOperations;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Domains for staff. Buying is manual: a paid register / transfer / renew waits here until staff complete it at the
 * registrar and press "Mark active" (picking the registrar account + expiry) or "Mark renewed". Changes for a registrar
 * without an API (BigRock) arrive as tasks with a "Done" button. See DomainOperations.
 */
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
                ->when($request->boolean('tasks'), fn ($query) => $query->where(fn ($w) => $w->whereNotNull('pending_action')->orWhereNotNull('manual_task')))
                ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
                // Work for staff first: paid orders / renewals waiting, then manual registrar tasks.
                ->orderByRaw('case when pending_action is not null then 0 when manual_task is not null then 1 else 2 end')
                ->orderBy('expires_at')->paginate(50)->withQueryString(),
            'waiting' => Domain::whereNotNull('pending_action')->count(),
            'tasks' => Domain::whereNotNull('manual_task')->count(),
            'registrars' => Registrar::orderBy('name')->get(),
        ]);
    }

    public function action(Request $request, Domain $domain, DomainOperations $ops): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['sync', 'mark_active', 'mark_renewed', 'task_done', 'expiry'])],
            'registrar_id' => ['nullable', 'integer', Rule::exists('registrars', 'id')],
            'expires_at' => ['required_if:action,expiry', 'required_if:action,mark_active', 'nullable', 'date'],
        ]);
        $expires = filled($data['expires_at'] ?? null) ? Carbon::parse($data['expires_at'])->startOfDay() : null;

        [$ok, $message] = match ($data['action']) {
            'sync' => $ops->sync($domain),
            // Registered / transferred by hand at the chosen registrar account.
            'mark_active' => [true, $ops->markActive($domain, isset($data['registrar_id']) ? Registrar::find($data['registrar_id']) : null, $expires)],
            'mark_renewed' => $domain->pending_action === 'renew' || $domain->status === 'expired'
                ? [true, $ops->markRenewed($domain, $expires)]
                : [false, 'There is no paid renewal waiting for this domain.'],
            'task_done' => [true, $ops->clearManualTask($domain)],
            'expiry' => [(bool) $domain->forceFill(['expires_at' => $expires])->save(), null],
        };
        Audit::log('domain.admin_'.$data['action'], $domain, ['ok' => $ok]);

        $done = [
            'sync' => 'synced from the registrar', 'mark_active' => 'marked active', 'mark_renewed' => 'marked renewed',
            'task_done' => 'task marked done', 'expiry' => 'expiry date saved',
        ][$data['action']];

        return back()->with($ok ? 'status' : 'error', $ok ? "{$domain->name}: {$done}." : "{$domain->name}: ".($message ?? $domain->fresh()->sync_error));
    }
}
