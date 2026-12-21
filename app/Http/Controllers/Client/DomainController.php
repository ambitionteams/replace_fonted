<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\DnsProvider;
use App\Services\Billing\BillingService;
use App\Services\Dns\DnsManager;
use App\Services\Dns\RecordRules;
use App\Services\Pricing\PricingService;
use App\Services\Registrars\DomainOperations;
use App\Services\Registrars\EppRequests;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * My domains: nameservers, registrar lock, DNS records, EPP (transfer-out) code request and renewal (no auto-renew toggle: renewals are invoiced and done by staff, owner 2026-12-15).
 * Changes go to the registrar through DomainOperations. With no registrar connected they are saved here and
 * applied by our team, which the page says plainly.
 * Owner rules: the EPP code is never shown from the API; after the 60-day lock the client asks and the domain team
 * emails it (EppRequests). Nameservers stay on ours unless an admin allows changes (clientsCanChangeNameservers()).
 */
class DomainController extends Controller
{
    use Concerns;

    public function __construct(private readonly BillingService $billing, private readonly DomainOperations $ops, private readonly DnsManager $dns, private readonly PricingService $pricing) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        return view('dashboard.domains.index', [
            'domains' => $request->user()->domains()
                ->when($q !== '', fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->orderByRaw("case when status in ('active','pending_transfer') then 0 else 1 end")->orderBy('expires_at')->orderBy('id')
                ->paginate(25)->withQueryString(),
            'totalDomains' => $q !== '' ? $request->user()->domains()->count() : null,
        ]);
    }

    public function show(Domain $domain): View
    {
        $this->own($domain);
        $domain->loadMissing('dnsProvider');
        if (request()->boolean('check')) {
            // "Check live": fresh public DNS lookup; a pending nameserver request that is now live is closed.
            app(\App\Services\Domains\NameserverCheck::class)->check($domain);
            $domain->refresh();
        }
        $nsStatus = $this->dns->nameserverStatus($domain, request()->boolean('check'));

        return view('dashboard.domains.show', [
            'domain' => $domain,
            'canChangeNameservers' => $this->ops->clientCanChangeNameservers($domain),
            'openInvoice' => $domain->openInvoice(),
            'defaultNameservers' => $domain->expectedNameservers(),
            'records' => $domain->dnsRecords()->get(),
            'connected' => $this->ops->hasApi($domain),
            'nsStatus' => $nsStatus,
            'dnsReady' => $nsStatus['state'] === 'ok',
            'dnsAvailable' => ! $domain->hasDnsZone() && DnsProvider::default() !== null,
        ]);
    }

    public function nameservers(Request $request, Domain $domain): RedirectResponse
    {
        $this->own($domain);
        abort_unless($domain->status === 'active', 404);

        $data = $request->validate([
            'ns' => ['required', 'array', 'min:2', 'max:4'],
            'ns.*' => ['nullable', 'string', 'max:253', 'regex:/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i'],
        ], ['ns.*.regex' => 'Enter a hostname like ns1.example.com.']);

        $ns = array_values(array_unique(array_map('strtolower', array_filter($data['ns']))));
        if (count($ns) < 2) {
            return back()->withErrors(['ns' => 'Enter at least two different nameservers.'])->withInput();
        }

        $back = redirect()->to(route('dashboard.domains.show', $domain).'#h-ns');
        $pending = 'Request received. Our domain team will set these nameservers at the registry; this shows Pending until they are live.';

        // Owner 2026-12-19: a mapped domain (or every domain when the admin allows it) changes at the registrar now;
        // otherwise, or if the registrar refuses right now, the change waits as a Pending request for the domain team.
        if (! $this->ops->clientCanChangeNameservers($domain)) {
            $this->ops->requestNameservers($domain, $ns);

            return $back->with('status', $pending);
        }
        [$ok] = $this->ops->setNameservers($domain, $ns);
        if (! $ok) {
            $this->ops->requestNameservers($domain, $ns);

            return $back->with('status', $pending);
        }
        $domain->forceFill(['nameservers' => $ns, 'ns_checked_at' => null])->save(); // re-checked first by domains:check-ns
        $this->ops->settleNameserverRequest($domain);

        return $back->with('status', $this->ops->hasApi($domain)
            ? 'Nameservers updated at the registry. DNS can take up to 24 hours to update worldwide.'
            : 'Nameservers saved. They reach the registry within a few hours; DNS can take up to 24 hours to update worldwide.');
    }

    public function lock(Request $request, Domain $domain): RedirectResponse
    {
        $this->own($domain);
        abort_unless($domain->status === 'active', 404);
        $locked = $request->boolean('registrar_lock');

        [$ok, $message] = $this->ops->setLock($domain, $locked);
        if (! $ok) {
            return back()->with('error', $message);
        }
        $domain->update(['registrar_lock' => $locked]);

        return back()->with('status', $locked
            ? 'Registrar lock is on. Nobody can transfer this domain away.'
            : 'Registrar lock is off. Turn it back on once your transfer is done.');
    }

    /**
     * Owner rule 2: never calls the registrar and never shows a code. Refused before the EPP lock ends; after that it
     * records one open request with one support ticket, alerts the domain team, and sends the client to that ticket,
     * where the team replies with the code. A second click goes to the same ticket.
     */
    public function epp(Domain $domain, EppRequests $requests): RedirectResponse
    {
        $this->own($domain);
        abort_unless($domain->status === 'active', 404);

        [$outcome, $message, $ticket] = $requests->request($domain);
        if ($ticket) {
            return redirect()->route('dashboard.tickets.show', $ticket)->with('status', $message);
        }

        return redirect()->to(route('dashboard.domains.show', $domain).'#h-epp')
            ->with($outcome === 'locked' ? 'error' : 'status', $message);
    }

    public function storeDns(Request $request, Domain $domain): RedirectResponse
    {
        $this->own($domain);
        abort_unless($domain->status === 'active', 404);
        abort_if($domain->dnsRecords()->count() >= config('dns.max_records'), 422, 'Too many records.');

        if ($locked = $this->dnsLocked($domain)) {
            return $locked;
        }

        $record = $domain->dnsRecords()->create(RecordRules::validate($request, $domain));
        Audit::log('dns.record_added', $domain, $record->only(['type', 'name', 'content']));

        return $this->afterDnsChange($domain, 'Record added.');
    }

    public function updateDns(Request $request, Domain $domain, DnsRecord $record): RedirectResponse
    {
        $this->own($domain);
        abort_unless($domain->status === 'active' && $record->domain_id === $domain->id, 404);

        if ($locked = $this->dnsLocked($domain)) {
            return $locked;
        }

        $before = $record->only(['type', 'name', 'content']);
        $record->update(RecordRules::validate($request, $domain, ignore: $record));
        Audit::log('dns.record_updated', $domain, ['before' => $before, 'after' => $record->only(['type', 'name', 'content'])]);

        return $this->afterDnsChange($domain, 'Record saved.');
    }

    public function exportDns(Domain $domain): Response
    {
        $this->own($domain);

        return response($this->dns->zoneFile($domain), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'X-Robots-Tag' => 'noindex',
            'Content-Disposition' => 'attachment; filename="'.$domain->name.'.zone"',
        ]);
    }

    /** "Use our DNS": creates the zone at the default provider and points the nameservers at it. */
    public function enableDns(Domain $domain): RedirectResponse
    {
        $this->own($domain);
        abort_unless($domain->status === 'active' && ! $domain->hasDnsZone(), 404);

        [$ok, $message] = $this->dns->enable($domain);

        return redirect()->to(route('dashboard.domains.show', $domain).'#h-dns')
            ->with($ok ? 'status' : 'error', $ok ? $message : 'We could not turn on DNS hosting right now. Our team has been alerted.');
    }
    public function destroyDns(Domain $domain, DnsRecord $record): RedirectResponse
    {
        $this->own($domain);
        abort_unless($record->domain_id === $domain->id, 404);
        if ($locked = $this->dnsLocked($domain)) {
            return $locked;
        }
        $record->delete();
        Audit::log('dns.record_deleted', $domain, $record->only(['type', 'name', 'content']));

        return $this->afterDnsChange($domain, 'Record deleted.');
    }

    /** Renewal checkout: pick the years, see the new expiry date and the price, then continue to payment. */
    public function renewForm(Domain $domain): View
    {
        $this->own($domain);
        $renewal = $domain->renewal();
        $perYear = (float) $domain->recurring_amount > 0
            ? (float) $domain->recurring_amount
            : ($this->pricing->tldPrice($domain->tld, 'renew', $domain->currency) ?? 0.0);
        $open = $domain->openInvoice();

        return view('dashboard.domains.renew', [
            'domain' => $domain,
            'renewal' => $renewal,
            'perYear' => $perYear,
            // 1 to 5 years, plus 10 when the registry allows it: short list, the usual choices.
            'options' => collect(range(1, max(1, min(5, $renewal['max_years']))))->when($renewal['max_years'] >= 10, fn ($c) => $c->push(10))->mapWithKeys(fn (int $y) => [$y => [
                'expires' => $domain->expiryAfterRenewal($y),
                'amount' => round($perYear * $y, 2),
            ]])->all(),
            'openInvoice' => $open,
            'openYears' => (int) ($open?->items()->where('domain_id', $domain->id)->first()?->meta['years'] ?? 0),
        ]);
    }

    public function renew(Request $request, Domain $domain): RedirectResponse
    {
        $this->own($domain);
        $renewal = $domain->renewal();
        if (! $renewal['open']) {
            return redirect()->route('dashboard.domains.renew.form', $domain)->with('error', $renewal['reason']);
        }
        $years = (int) $request->validate(['years' => ['required', 'integer', 'min:1', 'max:'.$renewal['max_years']]], [
            'years.max' => 'You can add at most '.$renewal['max_years'].' '.str('year')->plural($renewal['max_years']).' to this domain now.',
        ])['years'];
        $invoice = $this->billing->renewDomain($domain, $years);
        Audit::log('domain.renewal_requested', $domain, ['years' => $years, 'invoice' => $invoice->id]);

        return redirect()->route('dashboard.invoices.show', $invoice)
            ->with('status', 'Renewal for '.$domain->name.' is ready: '.$years.' '.str('year')->plural($years)
                .($domain->expires_at ? ', new expiry '.$domain->expiryAfterRenewal($years)->format('j M Y') : '').'. Pay below to confirm it.');
    }

    /**
     * Owner rule: the client manages DNS only once the domain answers from our nameservers (live lookup). Until then
     * the zone editor stays closed and the page asks them to wait for the nameserver update.
     */
    private function dnsLocked(Domain $domain): ?RedirectResponse
    {
        if ($this->dns->nameserverStatus($domain)['state'] === 'ok') {
            return null;
        }

        return redirect()->to(route('dashboard.domains.show', $domain).'#h-dns')
            ->with('error', 'Please wait: DNS management opens once your nameservers point to us. Press Check again after you update them.');
    }

    private function afterDnsChange(Domain $domain, string $done): RedirectResponse
    {
        // Nameservers are ours: the records live in our DNS zone (WHM zone editor, our VPS or Cloudflare), never at the registrar.
        if (! $domain->hasDnsZone() && DnsProvider::default()) {
            [$ok] = $this->dns->enable($domain);
            $message = 'Saved here, but the DNS server did not accept the change yet. Our team has been alerted.';
        } else {
            [$ok, $message] = $this->dns->push($domain);
        }

        return redirect()->to(route('dashboard.domains.show', $domain).'#h-dns')
            ->with($ok ? 'status' : 'error', $ok ? $done.' Changes can take up to an hour to show worldwide.' : $message);
    }
}
