<?php

namespace App\Http\Controllers\Admin;

use App\Mail\VpsLoginReady;
use App\Models\Payment;
use App\Services\Billing\BillingService;
use App\Services\Billing\InvoiceEditor;
use App\Services\Orders\OrderManager;
use Illuminate\Validation\ValidationException;
use App\Services\Orders\OrderGate;
use App\Services\Support\TicketService;
use Illuminate\Support\Facades\Mail;
use App\Http\Controllers\Controller;
use App\Jobs\ChangeServiceState;
use App\Models\Service;
use App\Models\VpsNode;
use App\Services\Provisioning\Provisioner;
use App\Services\Virtualization\VncConsole;
use App\Services\Virtualization\VpsDriverInterface;
use App\Services\Virtualization\VpsManager;
use App\Support\AdminTable;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * All hosting services, with manual lifecycle actions that run the same Provisioner as the automation, and one
 * service's screen: details, "Retry provisioning" / "Create VM now", and for a VPS the live control panel (Admin\VpsController).
 */
class ServiceController extends Controller
{
    public function index(Request $request): View
    {
        $perPage = AdminTable::perPage($request);

        return view('admin.services', [
            'q' => trim((string) $request->query('q')),
            'perPage' => $perPage,
            'perPageOptions' => AdminTable::perPageOptions(),
            'services' => $this->filteredQuery($request)->paginate($perPage)->withQueryString(),
            'found' => $this->filteredQuery($request)->reorder()->setEagerLoads([])->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all(),
            'groups' => ['' => 'Any'] + collect(app(\App\Services\Pricing\PricingService::class)->groups())->map(fn ($g) => $g['name'] ?? '')->filter()->all(),
            'cycles' => ['' => 'Any'] + collect(\App\Enums\BillingCycle::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all(),
            'servers' => ['' => 'Any'] + \App\Models\Server::orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filteredQuery($request);
        Audit::log('service.exported', null, ['filters' => $request->only(self::FILTERS)]);

        return AdminTable::streamCsv(
            'services-'.now()->format('Y-m-d').'.csv',
            [
                'ID', 'Service', 'Group', 'Domain', 'Client #', 'Client Name', 'Client Email',
                'Server / Node', 'Username / VM ID', 'IP Address', 'Cycle', 'First Payment',
                'Recurring', 'Currency', 'Next Due', 'Status', 'Provisioning Error',
            ],
            function () use ($query) {
                foreach ($query->cursor() as $service) {
                    yield [
                        $service->id,
                        $service->name(),
                        $service->group,
                        $service->domain ?? '',
                        $service->user?->client_number ? '#'.$service->user->client_number : '',
                        $service->user?->name ?? '',
                        $service->user?->email ?? '',
                        $service->isServer() ? ($service->vpsNode?->name ?? '') : ($service->server?->name ?? ''),
                        $service->isServer() ? ($service->vm_id ?? '') : ($service->username ?? ''),
                        $service->ip_address ?? '',
                        $service->cycleLabel(),
                        $service->first_payment_amount !== null ? number_format((float) $service->first_payment_amount, 2, '.', '') : '',
                        number_format((float) $service->recurring_amount, 2, '.', ''),
                        $service->currency,
                        $service->next_due_at?->toDateString() ?? '',
                        $service->status,
                        $service->provisioning_error ?? '',
                    ];
                }
            }
        );
    }

    /** Up to this many ticked services are done while staff wait; more go to the queue, one job each. */
    private const BULK_NOW = 3;

    private const BULK_MAX = 1000;

    /**
     * Suspend, unsuspend or retry many services at once: the ticked rows, or (all=1) every service of the current search,
     * whose filters come in the address. Suspend and unsuspend also reach the server when only the status here says so.
     */
    public function bulk(Request $request, Provisioner $provisioner): RedirectResponse
    {
        $data = $request->validate([
            'bulk_action' => ['required', Rule::in(['provision', 'suspend', 'unsuspend'])],
            'all' => ['nullable', 'boolean'],
            'ids' => ['required_unless:all,1', 'array', 'min:1', 'max:'.max(AdminTable::PER_PAGE)],
            'ids.*' => ['integer'],
        ], [
            'ids.required_unless' => 'Select at least one service first.',
        ]);
        $action = $data['bulk_action'];

        if ($request->boolean('all')) {
            if ($action === 'provision' || collect($request->query())->only(self::FILTERS)->filter(fn ($v) => filled($v))->isEmpty()) {
                return back()->with('error', 'Search or filter first: "all found" never means every service you have.');
            }
            $query = $this->filteredQuery($request);
        } else {
            $query = Service::whereIn('id', $data['ids']);
        }
        $selected = (clone $query)->count();
        if ($action !== 'provision') {
            $query->whereIn('status', ['active', 'suspended']);
        }
        if ((clone $query)->count() > self::BULK_MAX) {
            return back()->with('error', 'That is more than '.self::BULK_MAX.' services. Narrow the search first.');
        }
        $services = $query->get();
        $queued = $action !== 'provision' && $services->count() > self::BULK_NOW;
        $reason = 'Suspended in bulk by '.$request->user()->name;
        $okCount = $failCount = 0;

        foreach ($services as $service) {
            if ($queued) {
                ChangeServiceState::dispatch($service->id, $action, $service->status, $reason);

                continue;
            }
            $ok = match ($action) {
                'provision' => ! OrderGate::reason($service, true) && $provisioner->create($service),
                'suspend' => $provisioner->suspend($service, $reason),
                'unsuspend' => $provisioner->unsuspend($service),
            };
            $ok ? $okCount++ : $failCount++;
        }

        Audit::log('service.bulk_action', null, [
            'action' => $action, 'selected' => $selected, 'services' => $services->modelKeys(),
            'queued' => $queued ? $services->count() : 0, 'succeeded' => $okCount, 'failed' => $failCount,
        ]);

        $n = $queued ? $services->count() : $okCount;
        $msg = $queued
            ? "{$n} services are being {$action}ed one by one. Open this page again in a few minutes; the ones that fail are under Problems > Provisioning errors."
            : "Updated {$n} ".str('service')->plural($n).'.';
        if ($failCount > 0) {
            $msg .= " {$failCount} failed (check provisioning errors).";
        }
        if ($skipped = $selected - $services->count()) {
            $msg .= " {$skipped} skipped: only active and suspended services can be {$action}ed.";
        }

        return back()->with($n > 0 ? 'status' : 'error', $msg);
    }

    /** $secret / $console are passed only by the POST that created them (VpsController), never stored or flashed. */
    public function show(Service $service, ?string $secret = null, ?string $secretLabel = null, ?VncConsole $console = null): View
    {
        $service->load('user', 'server', 'vpsNode');
        $vps = app(VpsManager::class);
        $panel = $service->hasVpsControl() && $service->vpsNode?->is_active;
        $driver = $panel ? $vps->for($service) : null;

        return view('admin.services-show', [
            'service' => $service,
            'automation' => app(Provisioner::class)->automation($service),
            'panel' => $panel,
            'node' => $service->vpsNode,
            'status' => $panel ? $vps->status($service) : null,
            'features' => $driver ? collect(VpsDriverInterface::FEATURES)->mapWithKeys(fn ($f) => [$f => $driver->supports($f)]) : collect(),
            'systems' => $panel ? $service->vpsNode->operatingSystems() : [],
            'keys' => $service->user->sshKeys()->latest()->get(),
            'nodes' => auth()->user()->hasPermission('vps_nodes.manage') ? VpsNode::orderBy('name')->get(['id', 'name', 'driver', 'location']) : collect(),
            'secret' => $secret,
            'secretLabel' => $secretLabel,
            'console' => $console,
            // WHMCS-style product details form (services.manage): every plan and server to choose from.
            'plans' => auth()->user()->hasPermission('services.manage') ? \App\Models\HostingPlan::orderBy('group')->orderBy('sort_order')->get(['slug', 'name', 'group', 'is_active', 'server_package']) : collect(),
            'servers' => auth()->user()->hasPermission('services.manage') ? \App\Models\Server::orderBy('name')->get(['id', 'name', 'module', 'hostname', 'packages', 'is_active']) : collect(),
        ]);
    }

    public function action(Request $request, Service $service, Provisioner $provisioner): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['provision', 'suspend', 'unsuspend', 'terminate'])],
            'reason' => ['nullable', 'string', 'max:160'],
        ]);

        if ($data['action'] === 'provision' && ($blocked = OrderGate::reason($service, true))) {
            return back()->with('error', $blocked);
        }
        $ok = match ($data['action']) {
            'provision' => $provisioner->create($service, retry: true),
            'suspend' => $provisioner->suspend($service, $data['reason'] ?: 'Suspended by staff'),
            'unsuspend' => $provisioner->unsuspend($service),
            'terminate' => $provisioner->terminate($service),
        };
        if ($ok && $data['action'] === 'terminate') {
            \App\Models\Order::closeIfDead($service->order_id);
        }

        return back()->with($ok ? 'status' : 'error', $ok
            ? 'Done: '.$data['action'].' for service #'.$service->id.'.'
            : 'The control panel refused it: '.$service->fresh()->provisioning_error);
    }

    /**
     * Owner 2026-12-18: the client asks to cancel in a ticket; staff press Cancel. Only the record changes (status cancelled,
     * no more renewals); the account on the server stays until staff Terminate it.
     */
    public function cancel(Request $request, Service $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:160']]);
        if (in_array($service->status, ['cancelled', 'terminated'], true)) {
            return back()->with('error', 'Service #'.$service->id.' is already '.$service->status.'.');
        }
        $old = $service->status;
        $service->forceFill(['status' => 'cancelled', 'terminated_at' => $service->terminated_at ?? now()])->save();
        Audit::log('service.cancelled', $service, ['from' => $old, 'reason' => $data['reason'] ?? null]);

        return back()->with('status', 'Service #'.$service->id.' is cancelled: no more renewal emails. The account on the server is not removed (use Terminate for that).');
    }

    /** Owner 2026-12-18: delete a service that is not live. Active and suspended services can never be deleted. */
    public function destroy(Service $service): RedirectResponse
    {
        if (! $service->canBeDeleted()) {
            return back()->with('error', 'An '.$service->status.' service cannot be deleted. Cancel or terminate it first.');
        }
        $meta = ['id' => $service->id, 'client' => $service->user_id, 'name' => $service->name(), 'domain' => $service->domain, 'status' => $service->status];
        $userId = $service->user_id;
        $service->delete();
        Audit::log('service.deleted', null, $meta);

        return redirect()->route('admin.clients.show', $userId)->with('status', 'Service #'.$meta['id'].' deleted.');
    }

    /** A Windows RDP / Residential VPS renewal the client paid on WhatsApp: the renewal invoice, its payment and the new date in one step (owner 2027-01-01). */
    public function renewPaid(Request $request, Service $service, BillingService $billing, OrderManager $orders): RedirectResponse
    {
        abort_unless($service->renewsThroughTeam() && in_array($service->status, ['active', 'suspended'], true) && $service->isRecurring(), 404);
        $data = $request->validateWithBag('renew', [
            'method' => ['required', Rule::in(array_keys(Payment::RECEIVED_BY))],
            'reference' => ['required', 'string', 'max:80'],
            'received' => [$service->user->isIndian() ? 'required' : 'nullable', Rule::in(['price', 'gst'])],
            'gstin' => ['nullable', 'string', 'max:20'],
        ], OrderController::PAYMENT_MESSAGES);
        try {
            if (($data['received'] ?? null) === 'gst') {
                $orders->addGstin($service->user, $data['gstin'] ?? null);
            }
            $invoice = $orders->recordPayment(fn () => $billing->renewService($service), $request->user(), $data['method'], $data['reference'], ($data['received'] ?? 'gst') !== 'price');
        } catch (ValidationException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        Audit::log('service.renewed_by_staff', $service, ['invoice' => $invoice->displayNumber(), 'until' => $service->fresh()->next_due_at?->toDateString()]);

        return back()->with('status', 'Renewed until '.($service->fresh()->next_due_at?->format('j M Y') ?? '–').'. Invoice '.$invoice->displayNumber().' is paid.');
    }

    /**
     * Owner 2026-12-14: a VPS built by hand (KVM, no panel link). Staff enter the IP, SSH port, username and root password
     * (write-only: blank keeps the saved one); "activate" turns a pending service active; "ticket" opens a support ticket
     * in the client's name with the login details (for PuTTY / SSH) and emails the client that it is there (the email
     * itself never carries the password). The password is kept encrypted on the service; the audit log never has it.
     */
    public function loginDetails(Request $request, Service $service, TicketService $tickets, InvoiceEditor $editor): RedirectResponse
    {
        abort_unless($service->isServer() && ! $service->hasVpsControl(), 404);
        abort_unless($service->loginMayBeSetBy($request->user()), 403, 'Your role cannot change this server.');
        $desktop = $service->group === 'rdp' || $request->input('protocol', $service->providerData('vps.protocol')) === 'rdp';
        $data = $request->validate([
            'protocol' => ['nullable', 'in:ssh,rdp'],
            'ip_address' => ['required', 'ip'],
            'ssh_port' => ['required', 'integer', 'between:1,65535', ...($desktop ? ['not_in:22'] : [])],
            'username' => $desktop ? ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._\\\\-]*$/'] : ['required', 'string', 'max:32', 'regex:/^[a-z_][a-z0-9_-]*$/'],
            'password' => [filled($service->password) ? 'nullable' : 'required', 'string', 'min:8', 'max:128'],
            'os' => ['nullable', 'string', 'max:60'],
            'hostname' => ['nullable', 'string', 'max:190'],
            'activate' => ['nullable', 'boolean'],
            'ticket' => ['nullable', 'boolean'],
        ], ['username.regex' => $desktop ? 'Use the Windows user name, such as Administrator.' : 'Use a Linux user name such as root.',
            'ssh_port.not_in' => 'Port 22 is for SSH. Remote Desktop normally uses port 3389.']);

        // The client never gets a server before the order is paid and accepted.
        if ($service->status === 'pending' && (($data['activate'] ?? false) || ($data['ticket'] ?? false)) && ($blocked = OrderGate::reason($service))) {
            return back()->withInput($request->except('password'))->with('error', $blocked);
        }

        $fill = [
            'ip_address' => $data['ip_address'],
            'username' => $data['username'],
            'domain' => ($data['hostname'] ?? null) ?: $service->domain,
            'provider_data' => array_replace((array) $service->provider_data, ['vps' => ['port' => (int) $data['ssh_port'], 'os' => $data['os'] ?? null, 'protocol' => $desktop ? 'rdp' : 'ssh']]),
        ];
        if (filled($data['password'] ?? null)) {
            $fill['password'] = $data['password'];
        }
        $activate = ($data['activate'] ?? false) && $service->status === 'pending';
        if ($activate) {
            $fill += ['status' => 'active', 'activated_at' => $service->activated_at ?? now(), 'provisioning_error' => null,
                'next_due_at' => $service->next_due_at ?? now()->addMonthsNoOverflow(\App\Enums\BillingCycle::from($service->cycle instanceof \BackedEnum ? $service->cycle->value : $service->cycle)->months())];
        }
        $oldDomain = $service->domain;
        $service->forceFill($fill)->save();
        $editor->offer($service, $oldDomain);
        \Illuminate\Support\Facades\Cache::forget("server-status:{$service->id}");

        $ticket = null;
        if ($data['ticket'] ?? false) {
            $ticket = $tickets->openForClient($service->user, $request->user(), 'support', ($desktop ? 'RDP' : 'VPS').' login details: '.$service->ip_address,
                $this->loginTicketBody($service, $request->user()->name), serviceId: $service->id, email: false);
            try {
                Mail::to($service->user->email)->send(new VpsLoginReady($service, $ticket));
            } catch (\Throwable $e) {
                report($e);
            }
        }
        Audit::log('service.vps_login_saved', $service, [
            'ip' => $service->ip_address, 'username' => $service->username,
            'password' => filled($data['password'] ?? null) ? 'replaced' : 'unchanged', 'activated' => $activate, 'ticket' => $ticket?->number,
        ]);

        return back()->with('status', 'Login details saved.'.($activate ? ' The service is active.' : '')
            .($ticket ? " Ticket #{$ticket->number} with the login details was opened for the client." : ''));
    }

    private function loginTicketBody(Service $service, string $staffName): string
    {
        $port = (int) $service->providerData('vps.port', 22);
        $os = $service->providerData('vps.os');
        if ($service->usesRemoteDesktop()) {
            return implode("\n", array_filter([
                'Hello '.$service->user->name.',',
                '',
                'Your Windows server '.$service->name().' is ready. This is your login details:',
                '',
                'Computer: '.$service->desktopAddress(),
                'Username: '.$service->username,
                'Password: '.$service->password,
                $os ? 'Operating system: '.$os : null,
                '',
                'How to connect:',
                '- Windows PC: open the Start menu, search for Remote Desktop Connection, type the computer address above, press Connect, then enter the username and password.',
                '- Mac: install the Windows App from the Mac App Store, click + and Add PC, type the computer address above, then open it and enter the username and password.',
                '',
                'For your security, change the password after your first login and keep this ticket private.',
                '',
                'Regards,',
                $staffName,
            ], fn ($line) => $line !== null));
        }

        return implode("\n", array_filter([
            'Hello '.$service->user->name.',',
            '',
            'Your server '.$service->name().' is ready. This is your login details:',
            '',
            'IP address: '.$service->ip_address,
            'SSH port: '.$port,
            'Username: '.$service->username,
            'Password: '.$service->password,
            $os ? 'Operating system: '.$os : null,
            '',
            'You can use these details in PuTTY or any SSH client:',
            '- PuTTY: Host Name '.$service->ip_address.', Port '.$port.', Connection type SSH, then log in as '.$service->username.' with the password above.',
            '- Terminal (Mac, Linux or Windows): ssh '.$service->username.'@'.$service->ip_address.($port !== 22 ? ' -p '.$port : ''),
            '',
            'For your security, change the password after your first login (run: passwd) and keep this ticket private.',
            '',
            'Regards,',
            $staffName,
        ], fn ($line) => $line !== null));
    }

    /**
     * Email bought by hand (or a login the API could not create): order id, admin login, password (write-only, blank
     * keeps it), links and DNS records. "activate" turns a pending service active and emails the client.
     */
    /** "Find at ResellerClub": links a mailbox bought earlier (e.g. in WHMCS) to its ResellerClub order by domain (read-only). */
    public function findEmailOrder(Service $service, \App\Services\Email\EmailProvisioner $email): RedirectResponse
    {
        abort_unless($service->isEmail(), 404);
        [$ok, $message] = $email->findOrder($service);

        return redirect(route('admin.services.show', $service).'#h-email')->with($ok ? 'status' : 'error', $message);
    }

    public function email(Request $request, Service $service): RedirectResponse
    {
        abort_unless($service->isEmail(), 404);
        $data = $request->validate([
            'provider_order_id' => ['nullable', 'string', 'max:64'],
            'username' => ['nullable', 'email', 'max:190'],
            'password' => ['nullable', 'string', 'max:190'],
            'webmail' => ['nullable', 'url:https', 'max:300'],
            'admin_link' => ['nullable', 'url:https', 'max:300'],
            'dns' => ['nullable', 'string', 'max:4000'],
            'activate' => ['nullable', 'boolean'],
        ]);

        $dns = [];
        foreach (preg_split('/\R/', trim((string) ($data['dns'] ?? ''))) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = preg_split('/\s+/', trim($line), 3);
            $type = strtoupper($parts[0] ?? '');
            if (! in_array($type, ['MX', 'TXT', 'CNAME', 'SRV'], true) || count($parts) < 3) {
                return back()->withInput()->withErrors(['dns' => "Use TYPE HOST VALUE [PRIORITY] on each line, e.g. MX @ mx1.titan.email 10 (got: {$line})."]);
            }
            $value = $parts[2];
            $priority = null;
            if ($type !== 'TXT' && preg_match('/^(.*\S)\s+(\d{1,5})$/', $value, $m)) {
                [$value, $priority] = [$m[1], (int) $m[2]];
            }
            $dns[] = ['type' => $type, 'host' => $parts[1], 'value' => $value, 'priority' => $priority];
        }

        $fill = [
            'provider_order_id' => ($data['provider_order_id'] ?? null) ?: $service->provider_order_id,
            'username' => ($data['username'] ?? null) ?: $service->username,
            'provider_data' => array_replace((array) $service->provider_data, [
                'links' => array_filter(['webmail' => $data['webmail'] ?? null, 'admin' => $data['admin_link'] ?? null]),
                'dns' => $dns,
                'login_error' => null,
            ]),
        ];
        if (filled($data['password'] ?? null)) {
            $fill['password'] = $data['password'];
        }
        $activate = ($data['activate'] ?? false) && $service->status === 'pending';
        $blocked = $activate ? OrderGate::reason($service) : null;
        $activate = $activate && ! $blocked;
        if ($activate) {
            $fill += ['status' => 'active', 'activated_at' => $service->activated_at ?? now(), 'provisioning_error' => null,
                'next_due_at' => $service->next_due_at ?? now()->addMonthsNoOverflow(\App\Enums\BillingCycle::tryFrom((string) $service->cycle)?->months() ?? 12)];
        }
        $service->forceFill($fill)->save();
        Audit::log('service.email_details_saved', $service, ['order_id' => $service->provider_order_id, 'password' => filled($data['password'] ?? null) ? 'replaced' : 'unchanged', 'activated' => $activate]);

        if ($activate) {
            try {
                \Illuminate\Support\Facades\Mail::to($service->user->email)->send(new \App\Mail\EmailServiceReady($service));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back()->with('status', $activate ? 'Saved. The service is active and the client was emailed.' : 'Email details saved.')->with($blocked ? ['error' => $blocked] : []);
    }

    /** Every list filter (kept by Export CSV and the pager). */
    public const FILTERS = ['q', 'status', 'renewing', 'errors', 'client', 'group', 'cycle', 'server', 'due_from', 'due_to', 'created_from', 'created_to', 'amount_min', 'amount_max'];

    private function filteredQuery(Request $request): Builder
    {
        $q = trim((string) $request->query('q'));
        // ?renewing=10|30: active services whose next due date is within that many days (status report links), soonest first.
        $renewing = in_array((int) $request->query('renewing'), [10, 30], true) ? (int) $request->query('renewing') : null;

        return Service::with('user', 'server', 'vpsNode')
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->boolean('errors'), fn ($query) => $query->whereNotNull('provisioning_error'))
            ->when($renewing, fn ($query) => $query->where('status', 'active')->whereBetween('next_due_at', [now(), now()->addDays($renewing)])->orderBy('next_due_at'))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('domain', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%")
                ->orWhere('ip_address', 'like', "%{$q}%")->orWhere('plan_slug', 'like', "%{$q}%")->orWhere('id', ctype_digit(ltrim($q, '#')) ? (int) ltrim($q, '#') : -1)
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))))
            // Advanced search
            ->tap(fn ($query) => AdminTable::client($query, $request->query('client')))
            ->when($request->query('group'), fn ($query, $group) => $query->where('group', (string) $group))
            ->when($request->query('cycle'), fn ($query, $cycle) => $query->where('cycle', (string) $cycle))
            ->when($request->query('server'), fn ($query, $server) => $query->where('server_id', (int) $server))
            ->tap(fn ($query) => AdminTable::dateRange($query, $request, 'next_due_at', 'due'))
            ->tap(fn ($query) => AdminTable::dateRange($query, $request, 'created_at', 'created'))
            ->tap(fn ($query) => AdminTable::amountRange($query, $request, 'recurring_amount', 'amount'))
            ->latest('id');
    }
}
