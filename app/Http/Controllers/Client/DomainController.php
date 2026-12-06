<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Services\Billing\BillingService;
use App\Services\Support\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * My domains: nameservers, EPP (transfer-out) code, auto-renew and renewal.
 * Changes are saved here; the registrar API driver (later phase) pushes them to the registry. Until then our
 * team applies them, which the page says plainly.
 */
class DomainController extends Controller
{
    use Concerns;

    public function __construct(private readonly BillingService $billing) {}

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
        $domain->update(['nameservers' => $ns]);

        return back()->with('status', 'Nameservers saved. They reach the registry within a few hours; DNS can take up to 24 hours to update worldwide.');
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

        if ($domain->epp_code) {
            return $this->show($domain, $domain->epp_code);
        }

        $ticket = $tickets->open($domain->user, 'support', "EPP code request for {$domain->name}",
            "Please send me the EPP (transfer) code for {$domain->name}.", null, 'high');

        return redirect()->route('dashboard.tickets.show', $ticket)
            ->with('status', 'We have asked the registry for your EPP code. It will appear in this ticket, usually within one working hour.');
    }

    public function renew(Request $request, Domain $domain): RedirectResponse
    {
        $this->own($domain);
        abort_unless(in_array($domain->status, ['active', 'expired'], true), 404);
        $years = (int) $request->validate(['years' => ['required', 'integer', 'min:1', 'max:10']])['years'];

        return redirect()->route('dashboard.invoices.show', $this->billing->renewDomain($domain, $years))
            ->with('status', 'Renewal invoice ready. Pay it to extend '.$domain->name.'.');
    }
}
