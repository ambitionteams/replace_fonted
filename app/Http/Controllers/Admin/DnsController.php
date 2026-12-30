<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DnsProvider;
use App\Models\DnsRecord;
use App\Models\Domain;
use App\Services\Dns\DnsManager;
use App\Services\Dns\RecordRules;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** DNS manager: every zone, and a full zone editor per domain (records, nameservers, provider, import/export). */
class DnsController extends Controller
{
    public function __construct(private readonly DnsManager $dns) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $filter = $request->query('filter');

        return view('admin.dns.index', [
            'domains' => Domain::with(['user', 'dnsProvider'])->withCount('dnsRecords')
                ->when($q !== '', fn ($query) => $query->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], strtolower($q)).'%'))
                ->when($filter === 'hosted', fn ($query) => $query->whereNotNull('dns_zone_id'))
                ->when($filter === 'not-hosted', fn ($query) => $query->whereNull('dns_zone_id'))
                ->when($filter === 'errors', fn ($query) => $query->whereNotNull('dns_error'))
                ->orderByRaw('case when dns_error is null then 1 else 0 end')->orderBy('name')
                ->paginate(25)->withQueryString(),
            'q' => $q,
            'filter' => $filter,
            'stats' => [
                'zones' => Domain::whereNotNull('dns_zone_id')->count(),
                'records' => DnsRecord::count(),
                'errors' => Domain::whereNotNull('dns_error')->count(),
                'providers' => DnsProvider::where('is_active', true)->count(),
            ],
        ]);
    }

    public function show(Request $request, Domain $domain): View
    {
        $domain->load(['user', 'dnsProvider', 'registrar']);

        return view('admin.dns.show', [
            'domain' => $domain,
            'records' => $domain->dnsRecords()->get(),
            'status' => $this->dns->nameserverStatus($domain, $request->boolean('check')),
            'providers' => DnsProvider::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, Domain $domain): RedirectResponse
    {
        abort_if($domain->dnsRecords()->count() >= config('dns.max_records'), 422, 'This zone has the most records allowed.');
        $record = $domain->dnsRecords()->create(RecordRules::validate($request, $domain));
        Audit::log('dns.record_added', $domain, $record->only(['type', 'name', 'content']));

        return $this->published($domain, 'Record added.');
    }

    public function update(Request $request, Domain $domain, DnsRecord $record): RedirectResponse
    {
        abort_unless($record->domain_id === $domain->id, 404);
        $before = $record->only(['type', 'name', 'content']);
        $record->update(RecordRules::validate($request, $domain, ignore: $record));
        Audit::log('dns.record_updated', $domain, ['before' => $before, 'after' => $record->only(['type', 'name', 'content'])]);

        return $this->published($domain, 'Record saved.');
    }

    public function destroy(Domain $domain, DnsRecord $record): RedirectResponse
    {
        abort_unless($record->domain_id === $domain->id, 404);
        $record->delete();
        Audit::log('dns.record_deleted', $domain, $record->only(['type', 'name', 'content']));

        return $this->published($domain, 'Record deleted.');
    }

    public function enable(Request $request, Domain $domain): RedirectResponse
    {
        $data = $request->validate(['provider' => ['required', Rule::exists('dns_providers', 'id')->where('is_active', true)]]);
        [$ok, $message] = $this->dns->enable($domain, DnsProvider::find($data['provider']));

        return back()->with($ok ? 'status' : 'error', $message);
    }

    public function disable(Domain $domain): RedirectResponse
    {
        [$ok, $message] = $this->dns->disable($domain);

        return back()->with($ok ? 'status' : 'error', $message);
    }

    public function sync(Domain $domain): RedirectResponse
    {
        [$ok, $message] = $this->dns->push($domain);
        Audit::log('dns.synced', $domain, ['ok' => $ok]);

        return back()->with($ok ? 'status' : 'error', $ok ? $message : ($domain->refresh()->dns_error ?? $message));
    }

    public function import(Domain $domain): RedirectResponse
    {
        [$ok, $message] = $this->dns->import($domain);

        return back()->with($ok ? 'status' : 'error', $message);
    }

    public function reset(Domain $domain): RedirectResponse
    {
        $count = $this->dns->applyTemplate($domain, replace: true);
        Audit::log('dns.reset', $domain, ['records' => $count]);

        return $this->published($domain, "Zone reset to the {$count} default records.");
    }

    /** Points the domain's nameservers (at the registrar) at this zone's nameservers. */
    public function point(Domain $domain): RedirectResponse
    {
        $ns = $domain->expectedNameservers();
        $ops = app(\App\Services\Registrars\DomainOperations::class);
        [$ok, $message] = $ops->setNameservers($domain, $ns);
        if (! $ok) {
            return back()->with('error', $message);
        }
        [$changed, $message] = $ops->nameserverResult($domain, $ns);
        $domain->update(['nameservers' => $ns]);
        Audit::log('dns.nameservers_pointed', $domain, ['nameservers' => $ns, 'at_registrar' => $changed]);

        return back()->with($changed ? 'status' : 'warning', $message);
    }

    public function export(Domain $domain): Response
    {
        return response($this->dns->zoneFile($domain), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'X-Robots-Tag' => 'noindex',
            'Content-Disposition' => 'attachment; filename="'.$domain->name.'.zone"',
        ]);
    }

    private function published(Domain $domain, string $done): RedirectResponse
    {
        [$ok, $message] = $this->dns->push($domain);

        return redirect()->to(route('admin.dns.show', $domain).'#zone')
            ->with($ok ? 'status' : 'error', $ok ? $done.' '.$message : $done.' '.($domain->refresh()->dns_error ?? $message));
    }
}
