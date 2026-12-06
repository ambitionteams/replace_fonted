<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\DnsRecord;
use App\Models\Domain;
use App\Services\Billing\BillingService;
use App\Services\Registrars\DomainOperations;
use App\Services\Support\TicketService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * My domains: nameservers, registrar lock, DNS records, EPP (transfer-out) code, auto-renew and renewal.
 * Changes go to the registrar through DomainOperations. With no registrar connected they are saved here and
 * applied by our team, which the page says plainly.
 */
class DomainController extends Controller
{
    use Concerns;

    public function __construct(private readonly BillingService $billing, private readonly DomainOperations $ops) {}

    public function index(Request $request): View
    {
        return view('dashboard.domains.index', [
            'domains' => $request->user()->domains()->orderByRaw("case when status in ('active','pending_transfer') then 0 else 1 end")->orderBy('expires_at')->get(),
        ]);
    }

    public function show(Domain $domain, ?string $epp = null): View
    {
        $this->own($domain);

        return view('dashboard.domains.show', [
            'domain' => $domain,
            'epp' => $epp,
            'openInvoice' => $domain->openInvoice(),
            'defaultNameservers' => array_values(config('billing.nameservers')),
            'records' => $domain->dnsRecords()->get(),
            'connected' => $this->ops->registrarFor($domain) !== null,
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

        [$ok, $message] = $this->ops->setNameservers($domain, $ns);
        if (! $ok) {
            return back()->withInput()->with('error', $message);
        }
        $domain->update(['nameservers' => $ns]);

        return back()->with('status', $this->ops->registrarFor($domain)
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

    public function autoRenew(Request $request, Domain $domain): RedirectResponse
    {
        $this->own($domain);
        $domain->update(['auto_renew' => $request->boolean('auto_renew')]);

        return back()->with('status', $domain->auto_renew
            ? 'Auto-renew is on. We raise a renewal invoice '.config('billing.renewal_notice_days').' days before expiry.'
            : 'Auto-renew is off. Renew before the expiry date to keep this domain.');
    }

    /** Shows the transfer-out code once, in this response only (never stored in the session or the page by default). */
    public function epp(Domain $domain, TicketService $tickets): View|RedirectResponse
    {
        $this->own($domain);
        abort_unless($domain->status === 'active', 404);

        if ($this->ops->registrarFor($domain)) {
            [$ok, $message, $code] = $this->ops->eppCode($domain);
            if ($ok && $code) {
                Audit::log('domain.epp_viewed', $domain);

                return $this->show($domain, $code);
            }

            return redirect()->route('dashboard.domains.show', $domain)->with('error', $message ?? 'The registry did not return a code.');
        }

        if ($domain->epp_code) {
            Audit::log('domain.epp_viewed', $domain);

            return $this->show($domain, $domain->epp_code);
        }

        $ticket = $tickets->open($domain->user, 'support', "EPP code request for {$domain->name}",
            "Please send me the EPP (transfer) code for {$domain->name}.", null, 'high');

        return redirect()->route('dashboard.tickets.show', $ticket)
            ->with('status', 'We have asked the registry for your EPP code. It will appear in this ticket, usually within one working hour.');
    }

    public function storeDns(Request $request, Domain $domain): RedirectResponse
    {
        $this->own($domain);
        abort_unless($domain->status === 'active', 404);
        abort_if($domain->dnsRecords()->count() >= 100, 422, 'Too many records.');

        $data = $request->validateWithBag('dns', [
            'type' => ['required', Rule::in(DnsRecord::TYPES)],
            'name' => ['nullable', 'string', 'max:253', 'regex:/^(@|\*|(\*\.)?[a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9])?(\.[a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9])?)*)$/i'],
            'content' => ['required', 'string', 'max:2048', $this->contentRule((string) $request->input('type'))],
            'ttl' => ['required', 'integer', Rule::in([300, 600, 1800, 3600, 14400, 86400])],
            'priority' => [Rule::requiredIf(in_array($request->input('type'), ['MX', 'SRV'], true)), 'nullable', 'integer', 'min:0', 'max:65535'],
        ], [
            'name.regex' => 'Use @ for the domain itself, or a label like www or mail.',
        ]);

        $domain->dnsRecords()->create([
            'type' => $data['type'],
            'name' => strtolower($data['name'] ?: '@'),
            'content' => trim($data['content']),
            'ttl' => $data['ttl'],
            'priority' => in_array($data['type'], ['MX', 'SRV'], true) ? $data['priority'] : null,
        ]);

        return $this->afterDnsChange($domain, 'Record added.');
    }

    public function destroyDns(Domain $domain, DnsRecord $record): RedirectResponse
    {
        $this->own($domain);
        abort_unless($record->domain_id === $domain->id, 404);
        $record->delete();

        return $this->afterDnsChange($domain, 'Record deleted.');
    }

    public function renew(Request $request, Domain $domain): RedirectResponse
    {
        $this->own($domain);
        abort_unless(in_array($domain->status, ['active', 'expired'], true), 404);
        $years = (int) $request->validate(['years' => ['required', 'integer', 'min:1', 'max:10']])['years'];

        return redirect()->route('dashboard.invoices.show', $this->billing->renewDomain($domain, $years))
            ->with('status', 'Renewal invoice ready. Pay it to extend '.$domain->name.'.');
    }

    private function afterDnsChange(Domain $domain, string $done): RedirectResponse
    {
        [$ok, $message] = $this->ops->pushDns($domain);

        return redirect()->to(route('dashboard.domains.show', $domain).'#h-dns')
            ->with($ok ? 'status' : 'error', $ok ? $done.' Changes can take up to an hour to show worldwide.' : $message);
    }

    private function contentRule(string $type): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($type) {
            $value = trim((string) $value);
            $ok = match ($type) {
                'A' => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false,
                'AAAA' => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false,
                'CNAME', 'MX' => (bool) preg_match('/^([a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\.?$/i', $value),
                default => ! preg_match('/[\r\n]/', $value),
            };
            if (! $ok) {
                $fail(match ($type) {
                    'A' => 'Enter an IPv4 address like 203.0.113.10.',
                    'AAAA' => 'Enter an IPv6 address.',
                    'CNAME', 'MX' => 'Enter a hostname like mail.example.com.',
                    default => 'Enter the value on one line.',
                });
            }
        };
    }
}
