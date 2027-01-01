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
use App\Support\PasswordRules;
use Illuminate\Http\RedirectResponse;
use App\Support\ClientSearch;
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
        $q = ClientSearch::term($request->query('q'));

        return view('dashboard.services.index', [
            'services' => ClientSearch::services($request->user()->services(), $q, $request->user())
                ->orderByRaw("case status when 'active' then 0 when 'suspended' then 1 when 'pending' then 2 else 3 end")->latest()->orderByDesc('id')
                ->paginate(25)->withQueryString(),
            'searching' => $q !== '',
        ]);
    }

    /** $emailPassword / $serverPassword / $panelLogin are passed only by the POST that asked to see them, never stored in the session. */
    public function show(Service $service, ?string $emailPassword = null, ?string $serverPassword = null, bool $panelLogin = false): View
    {
        $this->own($service);
        $email = $service->isEmail() ? app(EmailProvisioner::class) : null;

        return view('dashboard.services.show', [
            'service' => $service,
            'emailLinks' => $email?->links($service),
            'emailDns' => $email?->dnsRecords($service) ?? [],
            'emailPassword' => $emailPassword,
            'serverPassword' => $serverPassword,
            'panelLogin' => $panelLogin,
            'loginTicket' => $service->hasServerLogin()
                ? \App\Models\Ticket::where('user_id', $service->user_id)->where('service_id', $service->id)->where(fn ($t) => $t->where('subject', 'like', 'VPS login details%')->orWhere('subject', 'like', 'RDP login details%'))->latest('id')->first()
                : null,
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

    /** "Email admin" for Titan: a fresh one-use sign-in link to the client's Titan admin panel (mailboxes are added there). */
    public function emailAdmin(Service $service, \App\Services\Email\EmailProvisioner $email): RedirectResponse
    {
        $this->own($service);
        abort_unless($service->isEmail() && $service->status === 'active', 404);
        $url = $email->signInUrl($service);
        Audit::log('service.email_admin_opened', $service, ['signed_in' => $url !== null]);

        return $url
            ? redirect()->away($url)
            : back()->with('error', 'We could not open your email admin right now. Please try again in a few minutes, or open a ticket and we will help.');
    }

    /** Shows the control panel URL, username and password (owner 2026-12-19), once, in this response only. */
    public function panelLogin(Service $service): View
    {
        $this->own($service);
        abort_unless($service->status === 'active' && $service->hasPanel() && filled($service->username), 404);
        Audit::log('service.panel_login_viewed', $service);

        return $this->show($service, panelLogin: true);
    }

    /** Shows the root password of a server staff handed over by hand, once, in this response only. */
    public function serverPassword(Service $service): View
    {
        $this->own($service);
        abort_unless($service->status === 'active' && $service->hasServerLogin() && filled($service->password), 404);
        Audit::log('service.server_password_viewed', $service);

        return $this->show($service, serverPassword: (string) $service->password);
    }

    public function renew(Service $service): RedirectResponse
    {
        $this->own($service);
        abort_unless(in_array($service->status, ['active', 'suspended'], true) && $service->isRecurring(), 404);
        if ($service->renewsThroughTeam()) {
            return redirect()->route('dashboard.services.show', $service)->with('error', 'Please renew this service with our sales or support team on WhatsApp, or open a ticket.');
        }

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

    /** The client sets a new cPanel / DirectAdmin password. Never flashed, logged or shown back. */
    public function panelPassword(Request $request, Service $service): RedirectResponse
    {
        $this->own($service);
        abort_unless($service->status === 'active' && $service->hasPanel(), 404);
        $password = $request->validateWithBag('panelPassword', [
            'password' => ['required', 'confirmed', 'max:64', PasswordRules::account(),
                'not_regex:/[\s"\'\\\\]/'],
        ], [
            'password.not_regex' => 'Leave out spaces, quotes and backslashes.',
        ])['password'];
        if ($service->username && stripos($password, (string) $service->username) !== false) {
            return back()->withErrors(['password' => 'The password must not contain your username.'], 'panelPassword');
        }

        try {
            $this->provisioner->changePassword($service, $password);
        } catch (ProvisioningException $e) {
            report($e);
            $weak = (bool) preg_match('/strength|weak|dictionary/i', $e->getMessage());

            return back()->withErrors(['password' => $weak
                ? 'The control panel says this password is too weak. Try a longer one with a symbol.'
                : 'We could not change the password right now. Please try again in a minute, or open a ticket.'], 'panelPassword');
        }

        return redirect()->to(route('dashboard.services.show', $service).'#h-panel')
            ->with('status', 'Password changed. Use it with username '.$service->username.' to log in to the control panel directly; the one-click login keeps working.');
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
