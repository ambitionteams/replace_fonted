<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\Billing\BillingService;
use App\Services\Email\EmailProvisioner;
use App\Services\Pricing\PricingService;
use App\Services\Provisioning\Provisioner;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServerDriver;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Hosting services: specs, renewal, prorated upgrade, downgrade at renewal and control panel single sign-on. */
class ServiceController extends Controller
{
    use Concerns;

    public function __construct(
        private readonly BillingService $billing,
        private readonly PricingService $pricing,
        private readonly Provisioner $provisioner,
    ) {}

    public function index(Request $request): View
    {
        return view('dashboard.services.index', [
            'services' => $request->user()->services()->orderByRaw("case status when 'active' then 0 when 'suspended' then 1 when 'pending' then 2 else 3 end")->latest()->get(),
        ]);
    }

    /** $emailPassword is passed only by the POST that asked to see it (emailPassword()), never stored in the session. */
    public function show(Service $service, ?string $emailPassword = null): View
    {
        $this->own($service);
        $email = $service->isEmail() ? app(EmailProvisioner::class) : null;

        return view('dashboard.services.show', [
            'service' => $service,
            'emailLinks' => $email?->links($service),
            'emailDns' => $email?->dnsRecords($service) ?? [],
            'emailPassword' => $emailPassword,
            'upgrades' => $service->pending_plan_slug ? [] : $this->billing->upgradeOptions($service),
            'downgrades' => $this->billing->downgradeOptions($service),
            'pendingPlan' => $service->pending_plan_slug ? $this->pricing->plan($service->pending_plan_slug) : null,
            'openInvoice' => $service->openInvoice(),
        ]);
    }

    /** Shows the email admin password once, in this response only. */
    public function emailPassword(Service $service): View
    {
        $this->own($service);
        abort_unless($service->isEmail() && $service->status === 'active' && filled($service->username) && filled($service->password), 404);
        Audit::log('service.email_password_viewed', $service);

        return $this->show($service, (string) $service->password);
    }

    public function renew(Service $service): RedirectResponse
    {
        $this->own($service);
        abort_unless(in_array($service->status, ['active', 'suspended'], true) && $service->isRecurring(), 404);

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

    /** Schedules a downgrade for the next renewal; an empty plan cancels the scheduled one. */
    public function downgrade(Request $request, Service $service): RedirectResponse
    {
        $this->own($service);
        $plan = $request->validate(['plan' => ['nullable', 'string', 'max:64']])['plan'] ?? null;

        if (! $this->billing->scheduleDowngrade($service, $plan ?: null)) {
            return back()->with('error', 'That plan is not available as a downgrade for this service.');
        }
        Audit::log($plan ? 'service.downgrade_scheduled' : 'service.downgrade_cancelled', $service, ['to' => $plan]);

        return back()->with('status', $plan
            ? 'Downgrade scheduled. It takes effect at your next renewal, at the new price.'
            : 'Downgrade cancelled. You stay on your current plan.');
    }

    /** One-time control panel or webmail login (cPanel create_user_session / DirectAdmin login URL). */
    public function sso(Request $request, Service $service): RedirectResponse
    {
        $this->own($service);
        abort_unless($service->status === 'active' && $service->hasPanel(), 404);
        $target = in_array($request->input('target'), ServerDriver::SSO_TARGETS, true) ? $request->input('target') : 'panel';

        try {
            $url = $this->provisioner->ssoUrl($service, $target);
        } catch (ProvisioningException $e) {
            report($e);

            return redirect()->route('dashboard.services.show', $service)
                ->with('error', 'We could not open your control panel right now. Please try again in a minute, or open a ticket.');
        }
        Audit::log('service.sso', $service, ['target' => $target]);

        return redirect()->away($url);
    }
}
