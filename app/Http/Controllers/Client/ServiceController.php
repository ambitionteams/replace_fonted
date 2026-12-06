<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\Billing\BillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Hosting services: specs, renewal date, one-click renew and prorated upgrade. */
class ServiceController extends Controller
{
    use Concerns;

    public function __construct(private readonly BillingService $billing) {}

    public function index(Request $request): View
    {
        return view('dashboard.services.index', [
            'services' => $request->user()->services()->orderByRaw("case status when 'active' then 0 when 'suspended' then 1 when 'pending' then 2 else 3 end")->latest()->get(),
        ]);
    }

    public function show(Service $service): View
    {
        $this->own($service);

        return view('dashboard.services.show', [
            'service' => $service,
            'upgrades' => $this->billing->upgradeOptions($service),
            'openInvoice' => $service->openInvoice(),
        ]);
    }

    public function renew(Service $service): RedirectResponse
    {
        $this->own($service);
        abort_unless(in_array($service->status, ['active', 'suspended'], true), 404);

        return redirect()->route('dashboard.invoices.show', $this->billing->renewService($service))
            ->with('status', 'Renewal invoice ready. Pay it to extend your service.');
    }

    public function upgrade(Request $request, Service $service): RedirectResponse
    {
        $this->own($service);
        $plan = $request->validate(['plan' => ['required', 'string', 'max:64']])['plan'];
        $invoice = $this->billing->upgradeService($service, $plan);

        if (! $invoice) {
            return back()->with('error', 'That upgrade is not available for this service.');
        }

        return redirect()->route('dashboard.invoices.show', $invoice)
            ->with('status', 'Upgrade invoice ready. Your plan changes as soon as it is paid.');
    }
}
