<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\Registrar;
use App\Services\Registrars\DomainOperations;
use App\Services\Registrars\EppRequests;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Domains for staff. Buying is manual: a paid register / transfer / renew waits here until staff complete it at the
 * registrar and press "Mark active" (picking the registrar account + expiry) or "Mark renewed" (a TLD with auto-purchase
 * on is registered / renewed through the API instead; a failed call lands here the same way). Changes for a registrar
 * without an API (BigRock) arrive as tasks with a "Done" button. Client EPP code requests (owner rule 2) are listed
 * with "Get EPP code from registrar" (shown once, in that response) and "Mark sent". See DomainOperations, EppRequests.
 */
class DomainController extends Controller
{
    public function index(Request $request): View
    {
        $q = strtolower(trim((string) $request->query('q')));
        $work = fn ($w) => $w->whereNotNull('pending_action')->orWhereNotNull('manual_task')->orWhereNotNull('epp_requested_at');

        return view('admin.domains', [
            'q' => $q,
            'domains' => Domain::with('user', 'registrar')
                ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
                ->when($request->boolean('errors'), fn ($query) => $query->whereNotNull('sync_error'))
                ->when($request->boolean('tasks'), fn ($query) => $query->where($work))
                ->when($request->boolean('epp'), fn ($query) => $query->whereNotNull('epp_requested_at'))
                ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
                // Work for staff first: paid orders / renewals waiting, EPP code requests, then manual registrar tasks.
                ->orderByRaw('case when pending_action is not null then 0 when epp_requested_at is not null then 1 when manual_task is not null then 2 else 3 end')
                ->orderBy('expires_at')->paginate(50)->withQueryString(),
            'waiting' => Domain::whereNotNull('pending_action')->count(),
            'tasks' => Domain::whereNotNull('manual_task')->count(),
            'eppRequests' => Domain::whereNotNull('epp_requested_at')->count(),
            'registrars' => Registrar::orderBy('name')->get(),
            'shownEpp' => null,
        ]);
    }

    public function action(Request $request, Domain $domain, DomainOperations $ops, EppRequests $epp): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['sync', 'mark_active', 'mark_renewed', 'task_done', 'expiry', 'epp_sent', 'nameservers'])],
            'registrar_id' => ['nullable', 'integer', Rule::exists('registrars', 'id')],
            'expires_at' => ['required_if:action,expiry', 'required_if:action,mark_active', 'nullable', 'date'],
            'ns' => ['required_if:action,nameservers', 'nullable', 'string', 'max:1100'],
        ]);
        $expires = filled($data['expires_at'] ?? null) ? Carbon::parse($data['expires_at'])->startOfDay() : null;
        $ns = array_values(array_unique(array_filter(array_map(fn ($n) => strtolower(trim($n)), preg_split('/[\s,]+/', (string) ($data['ns'] ?? '')) ?: []))));
        if ($data['action'] === 'nameservers' && (count($ns) < 2 || count($ns) > 4
            || array_filter($ns, fn ($n) => ! preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $n)))) {
            return back()->with('error', "{$domain->name}: enter two to four nameserver hostnames like ns1.example.com.");
        }

        [$ok, $message] = match ($data['action']) {
            'sync' => $ops->sync($domain),
            // Registered / transferred by hand at the chosen registrar account.
            'mark_active' => [true, $ops->markActive($domain, isset($data['registrar_id']) ? Registrar::find($data['registrar_id']) : null, $expires)],
            'mark_renewed' => $domain->pending_action === 'renew' || $domain->status === 'expired'
                ? [true, $ops->markRenewed($domain, $expires)]
                : [false, 'There is no paid renewal waiting for this domain.'],
            'task_done' => [true, $ops->clearManualTask($domain)],
            'expiry' => [(bool) $domain->forceFill(['expires_at' => $expires])->save(), null],
            'epp_sent' => $epp->markSent($domain, $request->user()) ?[true, null] : [false, 'There is no open EPP code request for this domain.'],
            // Staff may set any nameservers, also while clients are kept on ours (owner rule 4).
            'nameservers' => $this->setNameservers($ops, $domain, $ns),
        };
        Audit::log('domain.admin_'.$data['action'], $domain, ['ok' => $ok]);

        $done = [
            'sync' => 'synced from the registrar', 'mark_active' => 'marked active', 'mark_renewed' => 'marked renewed',
            'task_done' => 'task marked done', 'expiry' => 'expiry date saved', 'epp_sent' => 'EPP code request closed',
            'nameservers' => 'nameservers saved',
        ][$data['action']];

        return back()->with($ok ? 'status' : 'error', $ok ? "{$domain->name}: {$done}." : "{$domain->name}: ".($message ?? $domain->fresh()->sync_error));
    }

    private function setNameservers(DomainOperations $ops, Domain $domain, array $ns): array
    {
        [$ok, $message] = $ops->setNameservers($domain, $ns);
        if ($ok) {
            $domain->update(['nameservers' => $ns]);
            Audit::log('domain.nameservers_set_by_staff', $domain, ['nameservers' => $ns]);
        }

        return [$ok, $message];
    }

    /**
     * Domain team: fetch the EPP code from the registrar API (or the code on file for a registrar without one) and show it
     * once, in this response only: never flashed, stored or logged. The client gets it by email from the team.
     */
    public function epp(Request $request, Domain $domain, DomainOperations $ops): Response|RedirectResponse
    {
        if ($ops->hasApi($domain)) {
            [$ok, $message, $code] = $ops->eppCode($domain);
        } else {
            [$ok, $message, $code] = $domain->epp_code
                ? [true, null, $domain->epp_code]
                : [false, 'This registrar has no API here: get the code from the registrar panel and email it to the client.', null];
        }
        Audit::log('domain.epp_fetched', $domain, ['ok' => $ok && $code, 'source' => $ops->hasApi($domain) ? 'registrar' : 'on_file']);

        if (! $ok || ! $code) {
            return back()->with('error', "{$domain->name}: ".($message ?? 'The registry did not return a code.'));
        }

        $view = $this->index($request->duplicate(['q' => $domain->name]))->with('shownEpp', ['id' => $domain->id, 'code' => $code]);

        return response($view)->header('Cache-Control', 'no-store, private');
    }
}
