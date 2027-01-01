@extends('layouts.admin', ['title' => 'Service #'.$service->id])

@php
    $staff = auth()->user();
    $billing = $staff->hasPermission('services.manage');
    $isPanelPlan = in_array($automation['module'] ?? null, ['cpanel', 'directadmin'], true) || ($service->isHosting() && $service->server_id && ! $service->hasVpsControl());
    $isVps = (! $isPanelPlan && $service->isServer()) || ($automation['module'] ?? null) === \App\Services\Provisioning\Provisioner::VPS_MODULE;
    $isEmailProduct = \App\Services\Email\EmailProvisioner::handles($automation['module'] ?? null);
    $built = $isEmailProduct ? (filled($service->provider_order_id) && $service->status === 'active') : ($isVps ? filled($service->vm_id) : ($service->server_id && filled($service->username)));
    // A live service brought over from WHMCS was bought / built there: never offer to buy or build it again.
    $blocked = \App\Services\Orders\OrderGate::reason($service); // its order is not paid / accepted: it cannot be made active
    $awaits = $blocked !== null;
    $unbuildable = \App\Services\Orders\OrderGate::reason($service, true) !== null;
    $imported = $service->legacy_whmcs_service_id && $service->status !== 'pending';
    $canTerminate = in_array($service->status, ['active', 'suspended'], true) || app(\App\Services\Provisioning\Provisioner::class)->accountLeft($service);
    $byHand = str_contains((string) $service->provisioning_error, \App\Services\Provisioning\Provisioner::PLAN_BY_HAND);
    $canProvision = $automation && ! $built && ! $imported && ! $unbuildable && in_array($service->status, ['active', 'pending'], true);
    if ($panel) {
        $pills = ['running' => ['Running', 'pill-good'], 'stopped' => ['Stopped', 'pill-muted'], 'suspended' => ['Suspended', 'pill-bad'], 'unknown' => ['Status unknown', 'pill-warn']]; // same classes ui.js writes on refresh
        [$stateText, $stateClass] = $pills[$status->state] ?? $pills['unknown'];
    }
    $crumb = $staff->hasPermission('services.view') ? ['Services', route('admin.services')] : [$service->user->name, route('admin.clients.show', $service->user)];
    $row = 'grid grid-cols-[8.5rem_minmax(0,1fr)] gap-3 px-6 py-2.5';
@endphp

@section('admin')
<x-ui.page-header icon="server" tone="cobalt" :title="'#'.$service->id.' '.$service->name()" :breadcrumb="[$crumb, ['#'.$service->id]]">
    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-status :status="$service->status" />
        @if ($panel)
            <span class="{{ $stateClass }}" data-vps-state><span class="pill-dot"></span>{{ $stateText }}</span>
            @if ($node->driver === 'simulator')<x-ui.badge variant="info">Simulated server (test mode)</x-ui.badge>@endif
        @endif
        <span><a href="{{ route('admin.clients.show', $service->user) }}" class="font-semibold text-cobalt hover:underline">{{ $service->user->name }}</a>{{ $service->user->clientLabel() ? ' · '.$service->user->clientLabel() : '' }} · {{ $service->user->email }}</span>
    </div>
    @if ($billing)
        <x-slot:actions>
            <form id="svc-actions" method="POST" action="{{ route('admin.services.action', $service) }}" class="flex flex-wrap gap-2">
                @csrf
                @if ($canProvision)
                    <x-ui.button variant="primary" name="action" value="provision" :icon="$service->provisioning_error ? 'rotate-cw' : 'plus'">{{ $isEmailProduct ? ($service->provisioning_error ? 'Retry purchase' : 'Buy at ResellerClub now') : ($service->provisioning_error ? 'Retry provisioning' : ($isVps ? 'Create VM now' : 'Create account')) }}</x-ui.button>
                @endif
                @if ($service->status === 'suspended')<x-ui.button variant="outline" name="action" value="unsuspend" icon="circle-play">Unsuspend</x-ui.button>@endif
            </form>
            @if ($service->status === 'active')<x-ui.button type="button" variant="outline" icon="circle-pause" data-dialog-open="svc-suspend">Suspend</x-ui.button>@endif
            @if ($canTerminate)<x-ui.button type="button" variant="destructive-outline" icon="trash-2" data-dialog-open="svc-terminate">Terminate</x-ui.button>@endif
            @if (in_array($service->status, ['pending', 'active', 'suspended'], true))<x-ui.button type="button" variant="outline" icon="ban" data-dialog-open="svc-cancel">Cancel service</x-ui.button>@endif
            @if ($service->canBeDeleted())<x-ui.button type="button" variant="destructive-outline" icon="trash-2" data-dialog-open="svc-delete">Delete</x-ui.button>@endif
        </x-slot:actions>
    @endif
</x-ui.page-header>

@if ($billing)
    @if ($service->status === 'active')
        <x-ui.dialog.confirm id="svc-suspend" :title="'Suspend service #'.$service->id.'?'" :action="route('admin.services.action', $service)" confirm="Suspend service" icon="circle-pause">
            The {{ $isVps ? 'virtual machine' : 'control panel account' }} is suspended first, then the status here. The client sees the reason.
            <x-slot:fields><input type="hidden" name="action" value="suspend"></x-slot:fields>
            <div class="mt-3 grid gap-1.5">
                <x-ui.label for="svc-reason">Suspension reason</x-ui.label>
                <x-ui.input id="svc-reason" name="reason" placeholder="Overdue invoice" />
            </div>
        </x-ui.dialog.confirm>
    @endif
    @if ($canTerminate)
        <x-ui.dialog.confirm id="svc-terminate" :title="'Terminate service #'.$service->id.'?'" :action="route('admin.services.action', $service)" confirm="Terminate service">
            {{ $isVps ? 'The virtual machine and its disks are deleted.' : 'The hosting account and its files are deleted.' }} This cannot be undone.
            <x-slot:fields><input type="hidden" name="action" value="terminate"></x-slot:fields>
        </x-ui.dialog.confirm>
    @endif
    @if (in_array($service->status, ['pending', 'active', 'suspended'], true))
        <x-ui.dialog.confirm id="svc-cancel" :title="'Cancel service #'.$service->id.'?'" :action="route('admin.services.cancel', $service)" confirm="Cancel service" cancel="Keep it" icon="ban">
            The status becomes Cancelled and no more renewal emails are sent. The account on the server is not removed: use Terminate for that.
            <div class="mt-3 grid gap-1.5">
                <x-ui.label for="svc-cancel-reason">Reason (for the audit log)</x-ui.label>
                <x-ui.input id="svc-cancel-reason" name="reason" placeholder="Client asked in ticket #..." />
            </div>
        </x-ui.dialog.confirm>
    @endif
    @if ($service->canBeDeleted())
        <x-ui.dialog.confirm id="svc-delete" :title="'Delete service #'.$service->id.'?'" :action="route('admin.services.destroy', $service)" method="DELETE" confirm="Delete service">
            The service record is removed from this client. Its invoices and tickets stay. This cannot be undone. Active and suspended services can never be deleted.
        </x-ui.dialog.confirm>
    @endif
@endif

@if ($service->provisioning_error)
    <x-ui.alert variant="destructive" :title="$byHand ? 'Paid plan change: do it by hand' : ($service->isEmail() ? 'Email order waiting for staff (the client is not told why)' : 'Provisioning failed')" class="mb-6"><span class="break-words">{{ $service->provisioning_error }}</span></x-ui.alert>
@endif

@include('admin.partials.accept-first', ['item' => $service])
@if ($service->serverConfig())
    <x-ui.card as="section" class="mb-6" aria-labelledby="h-config">
        <h2 id="h-config" class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="cpu" class="size-5 text-cobalt" />Server configuration</h2>
        @include('admin.partials.server-config')
    </x-ui.card>
@endif

@if ($service->isEmail())
    @php
        $setup = (array) $service->providerData('setup', []);
        $dnsText = collect((array) $service->providerData('dns', []))->map(fn ($r) => trim(($r['type'] ?? '').' '.($r['host'] ?? '@').' '.($r['value'] ?? '').' '.($r['priority'] ?? '')))->implode("\n");
    @endphp
    <x-ui.card as="section" class="mb-6 min-w-0" aria-labelledby="h-email" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-email">Business email</x-ui.card.title>
            <x-ui.card.description>{{ $service->quantity }} {{ str($service->group === 'workspace' ? 'user' : 'mailbox')->plural((int) $service->quantity) }} · {{ $service->group === 'workspace' ? 'Google Workspace' : 'Titan Business Email' }} · {{ $imported ? 'imported from WHMCS (bought there)' : ($isEmailProduct ? 'bought automatically from ResellerClub' : 'manual (set the plan\'s Provisioning at Pricing to automate it)') }}</x-ui.card.description>
        </x-ui.card.header>
        <dl class="grid divide-y divide-line-sky text-sm md:grid-cols-2 md:divide-y-0">
            <div class="{{ $row }}"><dt>ResellerClub order</dt><dd class="font-semibold text-ink">{{ $service->provider_order_id ?: 'Not bought yet' }}</dd></div>
            <div class="{{ $row }}"><dt>Admin login</dt><dd class="break-all font-semibold text-ink">{{ $service->username ?: (! empty($setup['username']) && $service->domain ? $setup['username'].'@'.$service->domain.' (asked for)' : '–') }}</dd></div>
            <div class="{{ $row }}"><dt>Client's name</dt><dd class="font-semibold text-ink">{{ trim(($setup['first_name'] ?? '').' '.($setup['last_name'] ?? '')) ?: '–' }}</dd></div>
            <div class="{{ $row }}"><dt>Recovery email</dt><dd class="break-all font-semibold text-ink">{{ $setup['alternate_email'] ?? '–' }}</dd></div>
            @if ($balance = $service->providerData('balance_checked'))
                <div class="{{ $row }}"><dt>Balance at order</dt><dd class="font-semibold text-ink">{{ trim(($balance['currency'] ?? '').' '.number_format((float) ($balance['available'] ?? 0), 2)) }}</dd></div>
            @endif
            @if ($found = (array) $service->providerData('details', []))
                <div class="{{ $row }}"><dt>At ResellerClub</dt><dd class="font-semibold text-ink">{{ $found['currentstatus'] ?? $found['orderstatus'] ?? '–' }}@if (! empty($found['plan_name'] ?? $found['planname'] ?? null)) · {{ $found['plan_name'] ?? $found['planname'] }}@endif</dd></div>
                <div class="{{ $row }}"><dt>Mailboxes · expiry</dt><dd class="font-semibold text-ink">{{ $found['noofaccounts'] ?? '–' }}@if (! empty($found['used_account_count'])) ({{ $found['used_account_count'] }} used)@endif · {{ ! empty($found['endtime']) && is_numeric($found['endtime']) && $found['endtime'] > 0 ? \Illuminate\Support\Carbon::createFromTimestamp((int) $found['endtime'])->format('j M Y') : '–' }}</dd></div>
            @endif
            @if ($loginError = $service->providerData('login_error'))
                <div class="{{ $row }} md:col-span-2"><dt>Login note</dt><dd class="break-words font-semibold text-amber-strong">{{ $loginError }}</dd></div>
            @endif
        </dl>
        @if ($billing)
            <form method="POST" action="{{ route('admin.services.email-find', $service) }}" class="flex flex-wrap items-center gap-3 border-t border-line-sky px-6 py-4">
                @csrf
                <x-ui.button :variant="$service->provider_order_id ? 'outline' : 'primary'" icon="search">{{ $service->provider_order_id ? 'Fetch again from ResellerClub' : 'Find at ResellerClub' }}</x-ui.button>
                <p class="min-w-0 flex-1 text-sm">Looks up {{ $service->domain ?: 'the domain' }} with your saved ResellerClub API key and fills in the order ID, status, expiry, mailboxes and DNS records by itself. It only reads: nothing is bought or changed.</p>
            </form>
            <form method="POST" action="{{ route('admin.services.email', $service) }}" class="border-t border-line-sky" novalidate>
                @csrf @method('PUT')
                <div class="grid gap-4 p-6 md:grid-cols-2">
                    <p class="text-sm md:col-span-2">Bought it by hand, or the login could not be made automatically? Save the details here: the client sees them in their dashboard (the password stays encrypted and is shown to them only on request).</p>
                    <x-form.field name="provider_order_id" id="em-order" label="ResellerClub order ID" :value="old('provider_order_id', $service->provider_order_id)" spellcheck="false" />
                    <x-form.field name="username" id="em-user" type="email" label="Admin login (email)" :value="old('username', $service->username)" spellcheck="false" />
                    <x-form.field name="password" id="em-pass" type="password" label="Password" autocomplete="new-password" :placeholder="filled($service->password) ? 'Saved. Leave blank to keep it' : ''" />
                    <x-form.field name="webmail" id="em-webmail" label="Webmail link" :value="old('webmail', $service->providerData('links.webmail'))" placeholder="Default for this product" spellcheck="false" />
                    <x-form.field name="admin_link" id="em-admin" label="Email admin link" :value="old('admin_link', $service->providerData('links.admin'))" placeholder="Default for this product" spellcheck="false" />
                    <div class="md:col-span-2">
                        <x-ui.label for="em-dns">DNS records, one per line: TYPE HOST VALUE [PRIORITY]</x-ui.label>
                        <textarea id="em-dns" name="dns" rows="4" class="mt-2 w-full rounded-lg border border-input bg-paper px-3 py-2 font-mono text-sm text-ink shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" placeholder="MX @ mx1.titan.email 10&#10;TXT @ v=spf1 include:spf.titan.email ~all">{{ is_array(old('dns')) ? $dnsText : old('dns', $dnsText) }}</textarea>
                        <p class="mt-1 text-sm">Leave empty to show the product's standard records.</p>
                        @error('dns')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    @if ($service->status === 'pending' && ! $awaits)
                        <div class="md:col-span-2"><x-ui.checkbox name="activate" value="1" id="em-activate" label="Mark the service active and email the client that it is ready" /></div>
                    @endif
                </div>
                <x-ui.card.footer><x-ui.button variant="primary" icon="check">Save email details</x-ui.button></x-ui.card.footer>
            </form>
        @endif
    </x-ui.card>
@endif

@if ($service->renewsThroughTeam() && in_array($service->status, ['active', 'suspended'], true) && $service->isRecurring() && \App\Models\Order::mayRecordPayment($staff))
    {{-- Owner 2027-01-01: the client asks for the renewal on WhatsApp or by ticket and pays there. --}}
    @php $openRenewal = $service->openInvoice('renew_service'); @endphp
    <x-ui.card as="section" id="renew" class="mb-6 min-w-0 scroll-mt-24" aria-labelledby="h-renew" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-renew" class="flex items-center gap-2"><x-lucide name="refresh-cw" class="size-5 text-cobalt" />Renew for {{ $service->cycleLabel() }}</x-ui.card.title>
            <x-ui.card.description>The client paid the renewal on WhatsApp, UPI or bank? Enter it here: the invoice is made and paid, and the date moves on{{ $service->next_due_at ? ' from '.$service->next_due_at->format('j M Y') : '' }}. Price: <x-money :amount="$openRenewal?->subtotal ?? $service->recurring_amount" :currency="$service->currency" class="font-semibold text-ink" />.</x-ui.card.description>
        </x-ui.card.header>
        <form method="POST" action="{{ route('admin.services.renew-paid', $service) }}" class="space-y-5 p-6">
            @csrf
            @if ($errors->renew->any())<p class="field-error" role="alert">{{ $errors->renew->first() }}</p>@endif
            <x-admin.payment-received id="rn" :client="$service->user" required :currency="$service->currency" :tax="$service->user->isIndian()" />
            <x-ui.button variant="primary" icon="check">Record payment and renew</x-ui.button>
        </form>
    </x-ui.card>
@endif

@if ($isVps && ! $panel && ! $service->hasVpsControl())
    {{-- Owner 2026-12-14: a KVM VPS built by hand. Staff hand over the root login here; the client sees it on their service page. --}}
    @php
        $loginSaved = filled($service->ip_address) && filled($service->password);
        $desktop = $service->usesRemoteDesktop();
    @endphp
    <x-ui.card as="section" id="login-details" class="mb-6 min-w-0 scroll-mt-24" aria-labelledby="h-login" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-login" class="flex items-center gap-2"><x-lucide name="terminal" class="size-5 text-cobalt" />{{ $desktop ? 'RDP login details' : 'VPS login details' }}</x-ui.card.title>
            <x-ui.card.description>
                @if ($service->status === 'pending')
                    Build the server, then enter its IP and {{ $desktop ? 'Windows login' : 'root login' }} here and press Save and activate. The client gets a ticket with the login details and how to connect.
                @else
                    The login the client sees on their service page. Leave the password empty to keep the saved one.
                @endif
            </x-ui.card.description>
            @if ($loginSaved)<x-ui.card.action><x-ui.badge variant="success" icon="check">Handed over</x-ui.badge></x-ui.card.action>@endif
        </x-ui.card.header>
        @if ($service->loginMayBeSetBy($staff))
            <form method="POST" action="{{ route('admin.services.login-details', $service) }}" novalidate>
                @csrf @method('PUT')
                <div class="grid grid-cols-1 gap-4 p-6 md:grid-cols-2 xl:grid-cols-[minmax(0,1.2fr)_7rem_minmax(0,1fr)_minmax(0,1.2fr)]">
                    @if ($service->group !== 'rdp')
                        <div class="md:col-span-2 xl:col-span-4">
                            <label for="vl-protocol" class="text-sm font-semibold text-ink">How does the client connect?</label>
                            <select name="protocol" id="vl-protocol" class="field mt-1.5 w-full md:max-w-md">
                                <option value="ssh" @selected(old('protocol', $desktop ? 'rdp' : 'ssh') === 'ssh')>SSH (Linux), port 22</option>
                                <option value="rdp" @selected(old('protocol', $desktop ? 'rdp' : 'ssh') === 'rdp')>Remote Desktop (Windows), port 3389</option>
                            </select>
                        </div>
                    @endif
                    <x-form.field name="ip_address" id="vl-ip" label="IP address" :value="old('ip_address', $service->ip_address)" placeholder="203.0.113.10" required spellcheck="false" />
                    <x-form.field name="ssh_port" id="vl-port" :label="$service->group === 'rdp' ? 'RDP port' : 'Port'" type="number" min="1" max="65535" :value="old('ssh_port', $service->providerData('vps.port', $desktop ? 3389 : 22))" required />
                    <x-form.field name="username" id="vl-user" label="Username" :value="old('username', $service->username ?: ($desktop ? 'Administrator' : 'root'))" required spellcheck="false" />
                    <x-form.field name="password" id="vl-pass" type="password" :label="$desktop ? 'Password' : 'Root password'" autocomplete="new-password" :required="! $loginSaved"
                        :hint="$loginSaved ? 'Saved. Leave empty to keep it.' : null" />
                    <x-form.field name="os" id="vl-os" label="Operating system (optional)" :value="old('os', $service->providerData('vps.os', $service->group === 'rdp' ? 'Windows 10' : null))" placeholder="Ubuntu 24.04" />
                    <x-form.field name="hostname" id="vl-host" label="Hostname (optional)" class="xl:col-span-2" :value="old('hostname', $service->domain)" placeholder="server1.example.com" spellcheck="false" />
                </div>
                <div class="grid gap-3 border-t border-line-sky px-6 py-4">
                    @if ($service->status === 'pending' && ! $awaits)
                        <x-ui.checkbox name="activate" value="1" id="vl-activate" :checked="true" label="Activate the service (the client can see it as active)" />
                    @endif
                    <x-ui.checkbox name="ticket" value="1" id="vl-ticket" :checked="! $loginSaved && ! $awaits" :label="'Open a ticket for '.$service->user->name.' with these login details and email them that it is there'" />
                </div>
                <x-ui.card.footer><x-ui.button variant="primary" icon="check">{{ $service->status === 'pending' && ! $awaits ? 'Save and activate' : 'Save login details' }}</x-ui.button></x-ui.card.footer>
            </form>
        @else
            <dl class="grid divide-y divide-line-sky text-sm">
                <div class="{{ $row }}"><dt>IP address</dt><dd class="font-semibold text-ink">{{ $service->ip_address ?: '–' }}</dd></div>
                <div class="{{ $row }}"><dt>Username</dt><dd class="font-semibold text-ink">{{ $service->username ?: '–' }}</dd></div>
            </dl>
        @endif
    </x-ui.card>
@endif
@include('admin.invoices.lines-popup')
@if ($unbuildable && $service->status === 'active' && $billing)
    <x-ui.alert variant="warning" class="mb-6" title="This service is active, but its order is not paid">Record the payment on its invoice, or set the status to Pending under Product details.</x-ui.alert>
@endif
@if ($billing && ! $isEmailProduct)
    @php
        $bag = $errors->getBag('details');
        $planNow = $plans->firstWhere('slug', $service->plan_slug);
        $pkgNow = $service->providerData('server_package') ?: $planNow?->server_package;
        $pkgNow = is_array(old('server_package')) ? $pkgNow : old('server_package', $pkgNow);
        $statuses = \App\Http\Controllers\Admin\ServiceDetailsController::STATUSES;
    @endphp
    <x-ui.card as="section" id="details" class="mb-6 scroll-mt-24" aria-labelledby="h-details" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-details" class="flex items-center gap-2"><x-lucide name="settings-2" class="size-5 text-cobalt" />Product details</x-ui.card.title>
            <x-ui.card.description>Like WHMCS: assign the server and account, change the product, domain, IP or status. Save changes only this record; tick a box below to also run it on the server.</x-ui.card.description>
        </x-ui.card.header>
        <form method="POST" action="{{ route('admin.services.details', $service) }}" class="grid gap-5 p-6" novalidate>
            @csrf @method('PUT')
            @if ($bag->any())
                <x-ui.alert variant="destructive" icon="circle-alert" title="Not saved">{{ $bag->first() }}</x-ui.alert>
            @endif
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <div class="grid gap-1.5">
                    <x-ui.label for="d-plan">Product / plan</x-ui.label>
                    <x-ui.select id="d-plan" name="plan_slug">
                        @if (! $planNow)<option value="{{ $service->plan_slug }}" selected>{{ $service->plan_slug }} (not in the catalogue)</option>@endif
                        @foreach ($plans->groupBy('group') as $group => $list)
                            <optgroup label="{{ $group }}">
                                @foreach ($list as $p)
                                    <option value="{{ $p->slug }}" @selected(old('plan_slug', $service->plan_slug) === $p->slug)>{{ $p->name }}{{ $p->is_active ? '' : ' (retired)' }}{{ $p->server_package ? ' · '.$p->server_package : '' }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </x-ui.select>
                </div>
                <div class="grid gap-1.5">
                    <x-ui.label for="d-server">Server</x-ui.label>
                    <x-ui.select id="d-server" name="server_id">
                        <option value="">No server (not assigned)</option>
                        @foreach ($servers as $s)
                            <option value="{{ $s->id }}" @selected((string) old('server_id', $service->server_id) === (string) $s->id)>{{ $s->name }} · {{ $s->moduleLabel() }} · {{ $s->hostname }}{{ $s->is_active ? '' : ' (off)' }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
                <div class="grid gap-1.5">
                    <x-ui.label for="d-status">Status</x-ui.label>
                    <x-ui.select id="d-status" name="status" :options="$statuses" :selected="old('status', $service->status)" />
                </div>
                <x-form.field name="domain" id="d-domain" :label="$isVps ? 'Hostname / domain' : 'Domain'" :value="old('domain', $service->domain)" bag="details" placeholder="example.com" />
                <x-form.field name="username" id="d-username" label="Account username" :value="old('username', $service->username)" bag="details" autocomplete="off" placeholder="cPanel / DirectAdmin user" />
                <x-form.field name="ip_address" id="d-ip" label="Dedicated IP (optional)" :value="old('ip_address', $service->ip_address)" bag="details" placeholder="103.0.0.10" />
                <x-form.field name="password" id="d-password" label="Panel password" type="password" bag="details" autocomplete="new-password"
                              :placeholder="filled($service->password) ? 'Saved: leave empty to keep it' : 'Not saved'" hint="To set it on the server: 12 characters or more, with a letter, a number and a special character." />
                <div class="grid gap-1.5">
                    <x-ui.label for="d-package">Package on the server</x-ui.label>
                    <input id="d-package" name="server_package" list="d-packages" value="{{ $pkgNow }}" class="field" autocomplete="off" placeholder="WHM package name">
                    <datalist id="d-packages">
                        @foreach ($servers->flatMap(fn ($s) => (array) $s->packages)->unique()->sort() as $pkg)<option value="{{ $pkg }}"></option>@endforeach
                    </datalist>
                    <p class="text-xs">Packages come from Servers > Load packages. Used only with the tick below.</p>
                </div>
            </div>
            <div class="grid gap-3 rounded-xl border border-line-sky bg-ice/60 p-4">
                <input type="hidden" name="push_package" value="0">
                <x-ui.checkbox name="push_package" value="1" id="d-push-package" label="Also change the package on the server (Change package)" description="Sends the package above to the server for this username." :checked="old('push_package') === '1'" />
                <input type="hidden" name="push_password" value="0">
                <x-ui.checkbox name="push_password" value="1" id="d-push-password" label="Also set the new password on the server (Change password)" description="Only when you typed a password above." :checked="old('push_password') === '1'" />
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button variant="primary" icon="save">Save changes</x-ui.button>
                <p class="text-xs">Status here changes only the record. To suspend or terminate the account on the server too, use the buttons at the top. Every change is in the audit log.</p>
            </div>
        </form>
    </x-ui.card>
@endif
<div class="grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-2">
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-service" :padding="false">
        <x-ui.card.header border><x-ui.card.title id="h-service">Service</x-ui.card.title></x-ui.card.header>
        <dl class="divide-y divide-line-sky text-sm">
            <div class="{{ $row }}"><dt>Plan</dt><dd class="font-semibold text-ink"><span class="font-mono text-xs">{{ $service->plan_slug }}</span> · {{ $service->cycleLabel() }}</dd></div>
            <div class="{{ $row }}"><dt>{{ $isVps ? 'Hostname' : 'Domain' }}</dt><dd class="break-all font-semibold text-ink">{{ $service->domain ?: '–' }}</dd></div>
            <div class="{{ $row }}"><dt>First payment</dt><dd class="price font-semibold text-ink"><x-money :amount="$service->first_payment_amount ?? $service->recurring_amount" :currency="$service->currency" /></dd></div>
            <div class="{{ $row }}"><dt>Recurring</dt><dd class="price font-semibold text-ink"><x-money :amount="$service->recurring_amount" :currency="$service->currency" /></dd></div>
            @if ($freeEnding = app(\App\Services\Cart\FreeDomains::class)->includedIn($service))
                @php $freeUsed = app(\App\Services\Cart\FreeDomains::class)->usedBy($service); @endphp
                <div class="{{ $row }}"><dt>Free domain</dt><dd class="break-all font-semibold text-ink">{{ $freeUsed ? $freeUsed->name : '.'.$freeEnding.', not used yet' }}</dd></div>
            @endif
            @if ($service->legacy_whmcs_service_id)<div class="{{ $row }}"><dt>Imported</dt><dd class="font-semibold text-ink">WHMCS #{{ $service->legacy_whmcs_service_id }}</dd></div>@endif
            <div class="{{ $row }}"><dt>Next due</dt><dd class="font-semibold text-ink">{{ $service->next_due_at?->format('j M Y') ?? '–' }}</dd></div>
            <div class="{{ $row }}"><dt>Automation</dt><dd class="font-semibold text-ink">{{ $automation ? $automation['module'].' · '.$automation['package'] : 'Manual (no module on the plan)' }}</dd></div>
            @if ($isVps)
                <div class="{{ $row }}"><dt>VPS node / VM</dt><dd class="break-all font-semibold text-ink">{{ $node ? $node->name.' ('.$node->driverLabel().')' : 'Not linked' }}{{ $service->vm_id ? ' / '.$service->vm_id : '' }}</dd></div>
                <div class="{{ $row }}"><dt>IP address</dt><dd>@if ($service->ip_address)<x-copy :value="$service->ip_address" />@else<span class="text-ink">–</span>@endif</dd></div>
            @else
                <div class="{{ $row }}"><dt>Server account</dt><dd class="break-all font-semibold text-ink">{{ $service->server ? $service->server->name.' / '.$service->username : 'No server account' }}</dd></div>
            @endif
            @if ($service->status === 'suspended' && $service->suspension_reason)
                <div class="{{ $row }}"><dt>Suspended</dt><dd class="font-semibold text-ink">{{ $service->suspension_reason }}</dd></div>
            @endif
        </dl>
    </x-ui.card>

    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-lifecycle" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-lifecycle">Lifecycle</x-ui.card.title>
            <x-ui.card.description>
                @if ($billing)
                    Provision, suspend, unsuspend and terminate are in the page header. They run the same automation as billing: the {{ $isVps ? 'virtual machine' : 'control panel account' }} changes first, then the status here.
                @else
                    Suspend, unsuspend, terminate and OS reinstall need the billing role.
                @endif
            </x-ui.card.description>
        </x-ui.card.header>
        <div class="grid gap-4 p-6">
            <ol class="grid gap-3 text-sm">
                @foreach ([['Ordered', $service->created_at?->timezone('Asia/Kolkata')->format('j M Y'), true], ['Built', $built ? ($isVps ? 'VM '.$service->vm_id : ($service->server?->name ?? 'yes')) : 'Not yet', $built], ['Next due', $service->next_due_at?->format('j M Y') ?? '–', $service->status === 'active'], ['Status', ucfirst($service->status), in_array($service->status, ['active'], true)]] as [$step, $value, $done])
                    <li class="flex items-center gap-3">
                        <span @class(['grid size-6 shrink-0 place-items-center rounded-full', 'bg-emerald-tint text-emerald-strong' => $done, 'bg-ice text-ink-soft ring-1 ring-inset ring-line' => ! $done])><x-lucide :name="$done ? 'check' : 'minus'" class="size-3.5" /></span>
                        <span class="w-24 shrink-0">{{ $step }}</span><span class="min-w-0 truncate font-semibold text-ink">{{ $value }}</span>
                    </li>
                @endforeach
            </ol>
            @if ($billing && ! $automation && ! $built)
                <x-ui.alert variant="info">This plan has no automatic set-up. Set it to Automatic with a server and package under Products & pricing, or build it by hand{{ $isVps ? ' and link the VM below' : ' and save the server, username and password under Product details' }}.</x-ui.alert>
            @elseif ($billing && $canProvision && $service->isHosting() && $service->status === 'active')
                <x-ui.alert variant="warning">No control panel account exists for this service, so the client cannot see any login details. {{ $service->domain ? 'Press Create account to make it now.' : 'Add the primary domain under Product details, then press Create account.' }}</x-ui.alert>
            @endif

            @if ($isVps && $nodes->isNotEmpty())
                <form method="POST" action="{{ route('admin.vps-nodes.link', $service) }}" class="grid grid-cols-1 gap-3 border-t border-line-sky pt-5 sm:grid-cols-[minmax(0,1fr)_8rem_auto] sm:items-end">
                    @csrf @method('PUT')
                    <x-ui.field name="vps_node_id" id="link-node" label="Link to VPS node">
                        <x-ui.select id="link-node" name="vps_node_id">
                            <option value="">Not linked (unlink)</option>
                            @foreach ($nodes as $n)<option value="{{ $n->id }}" @selected((int) $service->vps_node_id === $n->id)>{{ $n->name }} · {{ $n->driver }}{{ $n->location ? ' · '.$n->location : '' }}</option>@endforeach
                        </x-ui.select>
                    </x-ui.field>
                    <x-form.field name="vm_id" id="link-vm" label="VM id" :value="$service->vm_id" placeholder="101" />
                    <x-ui.button variant="outline" icon="link">Save link</x-ui.button>
                </form>
            @endif
        </div>
    </x-ui.card>
</div>

<x-billing-summary :record="$service" class="mt-6">
    @if ($service->order_id && $staff->hasPermission('orders.view'))
        <p class="mt-4 text-sm"><a href="{{ route('admin.orders.show', $service->order_id) }}" class="inline-flex items-center gap-1 font-semibold text-cobalt hover:underline">Open the order<x-lucide name="arrow-right" class="size-4" /></a></p>
    @endif
    @if ($billing)
        <form method="POST" action="{{ route('admin.services.billing', $service) }}" class="mt-6 grid grid-cols-1 gap-4 border-t border-line-sky pt-5 sm:grid-cols-2 xl:grid-cols-[repeat(4,minmax(0,1fr))_auto] xl:items-end" novalidate>
            @csrf @method('PUT')
            <x-form.field name="first_payment_amount" id="b-first" label="First payment ({{ $service->currency }})" type="number" step="0.01" min="0" :value="$service->first_payment_amount" />
            <x-form.field name="recurring_amount" id="b-recurring" label="Recurring amount ({{ $service->currency }})" type="number" step="0.01" min="0" :value="$service->recurring_amount" required />
            <x-ui.field name="cycle" id="b-cycle" label="Billing cycle" type="select" :options="collect(\App\Enums\BillingCycle::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()" :value="$service->cycle instanceof \BackedEnum ? $service->cycle->value : $service->cycle" />
            <x-form.field name="next_due_at" id="b-due" label="Next due date" type="date" :value="$service->next_due_at?->toDateString()" />
            <x-ui.button variant="outline" icon="check">Save billing</x-ui.button>
        </form>
        <p class="mt-3 text-xs">Changes are recorded in the audit log with the old values. Renewal invoices bill this recurring amount (like WHMCS); a scheduled downgrade moves to the smaller plan's catalogue price.</p>
    @endif
</x-billing-summary>

@if ($panel)
    <div class="mt-10 mb-4">
        <h2 class="font-display text-xl font-semibold text-ink">Server control</h2>
        <p class="mt-1 text-sm">The client's control panel, live from {{ $node->driverLabel() }}. Every action is recorded in the audit log under your name.</p>
    </div>
    <x-vps.panel :service="$service" :node="$node" :status="$status" :features="$features" :systems="$staff->hasPermission('vps.reinstall') ? $systems : []" :keys="$keys" :active="$service->status === 'active'"
                 :secret="$secret" :secret-label="$secretLabel" :console="$console"
                 :routes="['status' => 'admin.services.vps.status', 'power' => 'admin.services.vps.power', 'console' => 'admin.services.vps.console', 'password' => 'admin.services.vps.password', 'reinstall' => 'admin.services.vps.reinstall']" />
@elseif ($isVps && $built && ! $node?->is_active)
    <x-ui.alert variant="warning" class="mt-8">The VPS node for this service is inactive, so its control panel is hidden. Activate it at VPS nodes.</x-ui.alert>
@elseif ($isVps && ! $built)
    <x-ui.empty-state icon="server" title="No virtual machine yet" :description="$automation ? 'Use Create VM now to build it on a node in the plan\'s location.' : 'Link it to the VM it runs on.'" class="mt-8" />
@endif
@endsection
