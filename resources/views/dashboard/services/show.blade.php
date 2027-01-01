@extends('layouts.client', ['title' => $service->name()])

@php
    $plan = $service->plan();
    $panelLabel = $service->hasPanel() ? ($service->server->moduleLabel() === 'DirectAdmin' ? 'DirectAdmin' : 'cPanel') : null;
    $canRenew = in_array($service->status, ['active', 'suspended'], true) && $service->isRecurring();
    // Paying lifts a suspension only when it was for not paying.
    $restore = ! \App\Services\Provisioning\Provisioner::meansUnpaid((string) $service->suspension_reason) ? 'Contact our support team to restore it.'
        : ($service->status === 'suspended' && $service->openInvoice('renew_service') ? 'Pay the open invoice to restore it.' : 'Renew the service to restore it.');
@endphp

@section('client')
<x-ui.page-header icon="server" tone="cobalt" :title="$service->name()" :breadcrumb="[['My services', route('dashboard.services')], [$service->name()]]">
    <p class="mt-2 flex flex-wrap items-center gap-2 text-sm"><x-status :status="$service->status" /> <span class="truncate">{{ $service->domain ?: 'No domain set' }}</span> <span aria-hidden="true">·</span> <span>Service #{{ $service->id }}</span></p>
    <x-slot:actions>
        <x-ui.button variant="outline" icon="life-buoy" :href="route('dashboard.tickets.create', ['service' => $service->id])">Get help with this</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

{{-- ============================== ONE-CLICK LOGIN ============================== --}}
@if ($panelLabel)
    <section aria-labelledby="h-panel" class="mb-6 flex flex-col gap-4 rounded-xl border border-cobalt/20 bg-paper p-5 shadow-[var(--shadow-card)] sm:p-6 lg:flex-row lg:items-center">
        <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-paper text-cobalt ring-1 ring-inset ring-line-sky"><x-lucide name="layout-panel-left" class="size-6" /></span>
        <div class="min-w-0 flex-1">
            <h2 id="h-panel" class="font-display text-lg font-semibold text-ink">{{ $panelLabel }}</h2>
            <p class="text-sm">Username <span class="font-mono font-semibold text-ink">{{ $service->username }}</span>
                @if ($service->status === 'active') · opens in a new tab with a one-time link. No password needed.@endif</p>
            @unless ($service->status === 'active')
                <p class="mt-1 text-sm font-medium text-amber-strong">Control panel login is paused while the service is suspended. {{ $restore }}</p>
            @endunless
        </div>
        @if ($service->status === 'active')
            <div class="flex flex-col gap-2 sm:flex-row">
                <form method="POST" action="{{ route('dashboard.services.sso', $service) }}" target="_blank" data-no-busy>
                    @csrf<input type="hidden" name="target" value="panel">
                    <x-ui.button variant="primary" size="lg" icon="log-in" class="w-full">Log in to control panel</x-ui.button>
                </form>
                <form method="POST" action="{{ route('dashboard.services.sso', $service) }}" target="_blank" data-no-busy>
                    @csrf<input type="hidden" name="target" value="webmail">
                    <x-ui.button variant="outline" size="lg" icon="mail" class="w-full">Log in to Webmail</x-ui.button>
                </form>
            </div>
        @endif
    </section>
    @if ($service->status === 'active')
        @php
            $directPort = $panelLabel === 'DirectAdmin' ? 2222 : 2083;
            $panelUrl = 'https://'.$service->server->hostname.':'.$directPort;
        @endphp
        {{-- Login details: shown only in the response to the POST that asked for them (never stored in the session). --}}
        <section aria-labelledby="h-panel-login" id="panel-login" class="mb-6 scroll-mt-24 rounded-xl border border-line-sky bg-paper px-5 py-4 shadow-[var(--shadow-card)] sm:px-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="h-panel-login" class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="key-round" class="size-4 text-cobalt" />{{ $panelLabel }} login details</h2>
                @unless ($panelLogin || \App\Support\Impersonation::active())
                    <form method="POST" action="{{ route('dashboard.services.panel-login', $service) }}#panel-login">
                        @csrf<x-ui.button size="sm" variant="secondary" icon="eye">Show login details</x-ui.button>
                    </form>
                @endunless
            </div>
            @if ($panelLogin)
                <dl class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-3" data-panel-login>
                    <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt>{{ $panelLabel }} URL</dt><dd class="mt-0.5"><x-copy :value="$panelUrl" /></dd></div>
                    <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt>Username</dt><dd class="mt-0.5"><x-copy :value="$service->username" /></dd></div>
                    <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt>Password</dt>
                        <dd class="mt-0.5">
                            @if (filled($service->password))
                                <x-copy :value="(string) $service->password" data-panel-password />
                            @else
                                <span class="text-ink">Not saved here. Set a new one below with Change {{ $panelLabel }} password.</span>
                            @endif
                        </dd>
                    </div>
                </dl>
                <p class="mt-3 text-sm">Keep these private. Open the URL in your browser, or use them in FTP and other apps.</p>
            @elseif (\App\Support\Impersonation::active())
                <p class="mt-1 text-sm" data-panel-login-locked>Only the client can see the password. Staff set a new one from the admin service page (Product details).</p>
            @else
                <p class="mt-1 text-sm">See your {{ $panelLabel }} address, username and password to log in directly.</p>
            @endif
            @if ($nameservers = $service->panelNameservers())
                <div class="mt-4 border-t border-line-sky pt-4" data-panel-nameservers>
                    <h3 class="flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide name="network" class="size-4 text-cobalt" />Nameservers of this server</h3>
                    <p class="mt-1 text-sm">Set these at your domain{{ $service->domain ? ' '.$service->domain : '' }} so your website and email open from this hosting.</p>
                    <ul class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                        @foreach ($nameservers as $ns)<li class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><x-copy :value="$ns" /></li>@endforeach
                    </ul>
                </div>
            @endif
        </section>
        <details class="mb-6 rounded-xl border border-line-sky bg-paper px-5 py-4 shadow-[var(--shadow-card)] sm:px-6" id="panel-password" @if ($errors->panelPassword->any()) open @endif>
            <summary class="flex cursor-pointer items-center gap-2 font-semibold text-ink"><x-lucide name="key-round" class="size-4 text-cobalt" />Change {{ $panelLabel }} password</summary>
            <p class="mt-2 text-sm">Only needed to log in directly at <span class="font-mono font-semibold text-ink">{{ $service->server->hostname }}:{{ $directPort }}</span> or from FTP and other apps. The one-click login above never needs it.</p>
            <form method="POST" action="{{ route('dashboard.services.panel-password', $service) }}" class="mt-4 grid max-w-2xl grid-cols-1 gap-4 sm:grid-cols-2" novalidate>
                @csrf
                <x-form.field name="password" id="panel-pass" type="password" label="New password" bag="panelPassword" autocomplete="new-password" required aria-describedby="panel-pass-rules" />
                <x-form.field name="password_confirmation" id="panel-pass-confirm" type="password" label="Type it again" bag="panelPassword" autocomplete="new-password" required />
                <div class="sm:col-span-2"><x-password-checklist for="panel-pass" /><p class="mt-1.5 text-sm">No spaces or quotes.</p></div>
                <div class="sm:col-span-2"><x-ui.button variant="primary" icon="check">Change password</x-ui.button></div>
            </form>
        </details>
    @endif
@endif

{{-- ============================== HOSTING STILL BEING SET UP ============================== --}}
@if ($service->isHosting() && ! $panelLabel && ! $service->hasServerLogin() && ! $service->hasVpsControl() && ! $service->legacy_whmcs_service_id && in_array($service->status, ['pending', 'active'], true))
    <x-ui.alert variant="info" icon="timer-reset" class="mb-6" data-hosting-setup>
        @if ($service->status === 'pending' && $service->openInvoice('new_service'))
            <p class="font-semibold text-ink">Waiting for payment</p>
            <p>Once the invoice is paid we create your control panel{{ $service->domain ? ' for '.$service->domain : '' }}, and your login details and nameservers show here.</p>
        @elseif (! $service->domain)
            <p class="font-semibold text-ink">We need your primary domain</p>
            <p>Your control panel is created for one main domain. <a href="{{ route('dashboard.tickets.create', ['service' => $service->id]) }}" class="font-semibold text-cobalt hover:underline">Tell us which domain to use</a> and we set it up.</p>
        @else
            <p class="font-semibold text-ink">We are setting up your control panel</p>
            <p>The account for {{ $service->domain }} is being created. Your username, password and nameservers show on this page as soon as it is ready, and we email you. Nothing for you to do.</p>
        @endif
    </x-ui.alert>
    {{-- An automatic plan is ready within seconds: the page opens again by itself until the login shows (3 minutes at most). --}}
    @if ($service->status === 'pending' && $service->domain && ! $service->provisioning_error && ! $service->openInvoice('new_service') && request()->isMethod('GET')
        && app(\App\Services\Provisioning\Provisioner::class)->automation($service))
        @push('scripts')
            <script data-setup-refresh>
                (function () {
                    const key = 'setup-{{ $service->id }}', first = Number(sessionStorage.getItem(key)) || Date.now();
                    sessionStorage.setItem(key, first);
                    if (Date.now() - first < 180000) setTimeout(() => location.reload(), 5000);
                })();
            </script>
        @endpush
    @endif
@endif

{{-- ============================== RDP / RESIDENTIAL: what happens now ============================== --}}
@if ($service->status === 'pending' && in_array($service->group, \App\Models\Service::HAND_BUILT_GROUPS, true) && ! $service->openInvoice('new_service'))
    <x-ui.alert variant="info" icon="timer-reset" class="mb-6" data-server-setup>
        <p class="font-semibold text-ink">Our team is setting up your server</p>
        <p>Your login details will arrive in a support ticket and show on this page.@if ($service->group === 'residential') <a href="{{ route('dashboard.tickets.create', ['service' => $service->id]) }}" class="font-semibold text-cobalt hover:underline">Tell us which operating system you want</a>, if you have not yet.@endif</p>
    </x-ui.alert>
@endif

{{-- ============================== SERVER LOGIN (VPS handed over by staff) ============================== --}}
@if ($service->hasServerLogin())
    @php
        $sshPort = (int) $service->providerData('vps.port', 22);
        $sshCommand = 'ssh '.$service->username.'@'.$service->ip_address.($sshPort !== 22 ? ' -p '.$sshPort : '');
        $os = $service->providerData('vps.os');
        $desktop = $service->usesRemoteDesktop();
    @endphp
    <section aria-labelledby="h-ssh" id="server-login" class="mb-6 scroll-mt-24 rounded-xl border border-cobalt/20 bg-paper p-5 shadow-[var(--shadow-card)] sm:p-6">
        <div class="flex flex-wrap items-start gap-4">
            <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$desktop ? 'monitor' : 'terminal'" class="size-6" /></span>
            <div class="min-w-0 flex-1">
                <h2 id="h-ssh" class="font-display text-lg font-semibold text-ink">{{ $desktop ? 'Remote Desktop login' : 'Server login (SSH)' }}</h2>
                <p class="text-sm">{{ $desktop ? 'Use these details in Remote Desktop on your PC or Mac.' : 'Use these details in PuTTY or any SSH client.' }}@if ($os) Operating system: <span class="font-semibold text-ink">{{ $os }}</span>.@endif</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($service->hasShellControl())<x-ui.button size="sm" icon="layout-dashboard" :href="route('dashboard.servers.show', $service)">Control panel</x-ui.button>@endif
                @if ($loginTicket)
                    <x-ui.button variant="outline" size="sm" icon="life-buoy" :href="route('dashboard.tickets.show', $loginTicket)">Ticket #{{ $loginTicket->number }}</x-ui.button>
                @endif
            </div>
        </div>
        @unless ($service->status === 'active')
            <p class="mt-3 text-sm font-medium text-amber-strong">The server is suspended. {{ $restore }}</p>
        @endunless
        <dl class="mt-5 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
            <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt>{{ $desktop ? 'Computer address' : 'IP address' }}</dt><dd class="mt-0.5"><x-copy :value="$desktop ? $service->desktopAddress() : $service->ip_address" /></dd></div>
            <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt>{{ $desktop ? 'RDP port' : 'SSH port' }}</dt><dd class="mt-0.5 font-mono font-semibold text-ink">{{ $desktop ? (int) $service->providerData('vps.port', 3389) : $sshPort }}</dd></div>
            <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt>Username</dt><dd class="mt-0.5"><x-copy :value="$service->username" /></dd></div>
            <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt>{{ $desktop ? 'Password' : 'Root password' }}</dt>
                <dd class="mt-0.5">
                    @if ($serverPassword)
                        <x-copy :value="$serverPassword" data-server-password />
                    @elseif ($service->status === 'active' && filled($service->password))
                        <form method="POST" action="{{ route('dashboard.services.server-password', $service) }}">
                            @csrf<x-ui.button size="sm" variant="secondary" icon="eye">Show password</x-ui.button>
                        </form>
                    @else
                        <span class="text-ink">In your ticket</span>
                    @endif
                </dd>
            </div>
        </dl>
        <div class="mt-4 rounded-lg border border-line-sky px-4 py-3 text-sm">
            <p class="font-semibold text-ink">Connect</p>
            @if ($desktop)
                <ul class="mt-1.5 space-y-1">
                    <li><span class="font-semibold text-ink">Windows PC:</span> open the Start menu, search for Remote Desktop Connection, type the computer address and press Connect.</li>
                    <li><span class="font-semibold text-ink">Mac:</span> install the Windows App from the Mac App Store, click +, choose Add PC and type the computer address.</li>
                </ul>
                <p class="mt-2">After your first login, change the Windows password. To restart a server that does not answer, open a support ticket.</p>
            @else
            <ul class="mt-1.5 space-y-1">
                <li><span class="font-semibold text-ink">PuTTY:</span> Host Name {{ $service->ip_address }}, Port {{ $sshPort }}, Connection type SSH, then log in as {{ $service->username }}.</li>
                <li class="flex flex-wrap items-center gap-2"><span class="font-semibold text-ink">Terminal:</span> <x-copy :value="$sshCommand" /></li>
            </ul>
            <p class="mt-2">After your first login, change the password with <span class="font-mono font-semibold text-ink">passwd</span>.</p>
            @endif
        </div>
    </section>
@endif

{{-- ============================== BUSINESS EMAIL ============================== --}}
@if ($service->isEmail())
    @php
        $seatWord = $service->group === 'workspace' ? 'user' : 'mailbox';
        $setup = (array) $service->providerData('setup', []);
    @endphp
    @if ($service->status === 'pending')
        <section aria-labelledby="h-email-setup" class="mb-6 flex flex-col gap-4 rounded-xl border border-cobalt/20 bg-paper p-5 shadow-[var(--shadow-card)] sm:flex-row sm:items-center sm:p-6">
            <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10"><x-lucide name="loader" class="size-6 motion-safe:animate-spin" /></span>
            <div class="min-w-0">
                <h2 id="h-email-setup" class="font-display text-lg font-semibold text-ink">We're setting up your email</h2>
                <p class="text-sm">{{ $service->quantity }} {{ str($seatWord)->plural((int) $service->quantity) }} for <span class="font-semibold text-ink">{{ $service->domain ?: 'your domain' }}</span>@if (! empty($setup['username'])), starting with <span class="font-semibold text-ink">{{ $setup['username'] }}{{ $service->domain ? '@'.$service->domain : '' }}</span>@endif.
                    @if ($openInvoice || ! $service->activated_at) Your login details appear here as soon as it is ready, and we email you. @endif</p>
            </div>
        </section>
    @elseif (in_array($service->status, ['active', 'suspended'], true))
        <section aria-labelledby="h-email-login" class="mb-6 overflow-hidden rounded-xl border border-cobalt/20 bg-paper shadow-[var(--shadow-card)]">
            <div class="flex flex-col gap-4 p-5 sm:p-6 lg:flex-row lg:items-center">
                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-linear-to-br from-cobalt to-indigo text-paper"><x-lucide name="mail" class="size-6" /></span>
                <div class="min-w-0 flex-1">
                    <h2 id="h-email-login" class="font-display text-lg font-semibold text-ink">Your business email</h2>
                    <p class="text-sm">{{ $service->quantity }} {{ str($seatWord)->plural((int) $service->quantity) }} on <span class="font-semibold text-ink">{{ $service->domain }}</span>.
                        @if ($service->status === 'suspended')<span class="font-medium text-amber-strong">Paused while the service is suspended. {{ $restore }}</span>@endif</p>
                </div>
                @if ($service->status === 'active')
                    <div class="flex flex-col gap-2 sm:flex-row">
                        @if ($emailLinks['webmail'])<x-ui.button variant="primary" size="lg" icon="mail-open" :href="$emailLinks['webmail']" target="_blank" rel="noopener">Open webmail</x-ui.button>@endif
                        @if (app(\App\Services\Email\EmailProvisioner::class)->hasSignIn($service))
                            <form method="POST" action="{{ route('dashboard.services.email-admin', $service) }}" target="_blank">@csrf<x-ui.button variant="outline" size="lg" icon="settings" class="w-full">Email admin (add mailboxes)</x-ui.button></form>
                        @elseif ($emailLinks['admin'])<x-ui.button variant="outline" size="lg" icon="settings" :href="$emailLinks['admin']" target="_blank" rel="noopener">Email admin</x-ui.button>@endif
                    </div>
                @endif
            </div>
            @if ($service->status === 'active')
                <div class="grid gap-3 border-t border-line-sky bg-ice/60 p-5 sm:grid-cols-3 sm:p-6">
                    @if (filled($service->username))
                        <div class="rounded-lg border border-line-sky bg-paper px-4 py-3">
                            <p class="text-sm">Admin login</p>
                            <p class="mt-0.5"><x-copy :value="$service->username" /></p>
                        </div>
                        <div class="rounded-lg border border-line-sky bg-paper px-4 py-3">
                            <p class="text-sm">Password</p>
                            @if ($emailPassword)
                                <p class="mt-0.5"><x-copy :value="(string) $emailPassword" /></p>
                                <p class="mt-1 text-sm">Shown once. Change it after your first login.</p>
                            @elseif (filled($service->password))
                                <form method="POST" action="{{ route('dashboard.services.email-password', $service) }}" class="mt-1">
                                    @csrf
                                    <x-ui.button variant="link" icon="eye">Show password</x-ui.button>
                                </form>
                            @else
                                <p class="mt-0.5 text-sm">Set when you first sign in.</p>
                            @endif
                        </div>
                    @else
                        <div class="rounded-lg border border-line-sky bg-paper px-4 py-3 sm:col-span-2">
                            <p class="text-sm">Admin login</p>
                            <p class="mt-0.5 font-semibold text-ink">Our team is adding your login details. They appear here shortly.</p>
                        </div>
                    @endif
                    <div class="rounded-lg border border-line-sky bg-paper px-4 py-3">
                        <p class="text-sm">Mail apps</p>
                        <p class="mt-0.5 font-semibold text-ink">iOS, Android, Outlook</p>
                        <p class="text-sm">Sign in with the same login.</p>
                    </div>
                </div>
                @if ($emailDns)
                    <div class="border-t border-line-sky p-5 sm:p-6">
                        <h3 class="font-display text-base font-semibold text-ink">DNS records for {{ $service->domain }}</h3>
                        <p class="mt-1 text-sm">Add these at the place that manages your domain's DNS so email reaches your new mailboxes. If your domain's DNS is with us, open a ticket and we add them for you.</p>
                        <div class="mt-3 overflow-x-auto rounded-lg border border-line-sky">
                            <table class="ui-table min-w-[34rem]">
                                <caption class="sr-only">DNS records to add</caption>
                                <thead><tr><th scope="col">Type</th><th scope="col">Host</th><th scope="col">Value</th><th scope="col">Priority</th></tr></thead>
                                <tbody>
                                    @foreach ($emailDns as $record)
                                        <tr>
                                            <td><x-ui.badge variant="info">{{ $record['type'] }}</x-ui.badge></td>
                                            <td class="font-mono text-sm text-ink">{{ $record['host'] ?? '@' }}</td>
                                            <td class="font-mono text-sm text-ink [overflow-wrap:anywhere]">{{ $record['value'] }}</td>
                                            <td class="text-sm">{{ $record['priority'] ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            @endif
        </section>
    @endif
@endif

<div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <div class="min-w-0 space-y-6">
        {{-- ============================== BILLING ============================== --}}
        <x-ui.card as="section" aria-labelledby="h-billing">
            <x-ui.card.header>
                <x-ui.card.title id="h-billing">Billing</x-ui.card.title>
                <x-ui.card.description>Renewal price and date for this service.</x-ui.card.description>
            </x-ui.card.header>
            <x-ui.card.content class="space-y-5">
                <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt class="text-sm">Billing period</dt><dd class="mt-0.5 font-semibold text-ink">Every {{ $service->cycleLabel() }}</dd></div>
                    <div class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt class="text-sm">Renewal price</dt><dd class="mt-0.5 font-semibold text-ink"><x-money :amount="$service->recurring_amount" :currency="$service->currency" /> <span class="font-normal text-ink-soft">+ tax</span></dd></div>
                    <div class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt class="text-sm">{{ $service->next_due_at ? 'Next renewal' : 'Status' }}</dt><dd class="mt-0.5 font-semibold text-ink">{{ $service->next_due_at?->format('j M Y') ?? ($service->status !== 'pending' ? ucfirst($service->status) : ($service->openInvoice('new_service') ? 'Activates when paid' : 'Being set up')) }}</dd></div>
                </dl>
                @if ($openInvoice)
                    <x-ui.alert variant="warning" icon="receipt-indian-rupee" title="Invoice {{ $openInvoice->displayNumber() }} is waiting for payment">
                        <x-slot:actions><x-ui.button size="sm" variant="outline" :href="route('dashboard.invoices.show', $openInvoice)">View and pay</x-ui.button></x-slot:actions>
                    </x-ui.alert>
                @endif
            </x-ui.card.content>
            @if ($canRenew && $service->renewsThroughTeam())
                @php $ask = ', I want to renew '.$service->name().' (service #'.$service->id.').'; @endphp
                <x-ui.card.footer id="renew" class="scroll-mt-24">
                    <p class="w-full text-sm"><strong class="text-ink">To renew, contact our team.</strong> Message sales or support on WhatsApp, or open a ticket. Pay there, send the screenshot, and we renew it for you.</p>
                    @if ($to = config('ambition.contact.sales_whatsapp'))<x-ui.button icon="message-circle" :href="\App\Support\Phone::whatsapp($to, 'Hello Sales Team'.$ask)" target="_blank" rel="noopener">Sales WhatsApp</x-ui.button>@endif
                    @if ($to = config('ambition.contact.whatsapp'))<x-ui.button variant="outline" icon="message-circle" :href="\App\Support\Phone::whatsapp($to, 'Hello Support Team'.$ask)" target="_blank" rel="noopener">Support WhatsApp</x-ui.button>@endif
                    <x-ui.button variant="outline" icon="message-square-plus" :href="route('dashboard.tickets.create')">Open a ticket</x-ui.button>
                </x-ui.card.footer>
            @elseif ($canRenew)
                <x-ui.card.footer>
                    <x-ui.button type="button" icon="refresh-cw" data-dialog-open="renew-service">Renew for {{ $service->cycleLabel() }}</x-ui.button>
                    <p class="text-sm">We raise an invoice; your renewal date moves forward once it's paid. After payment, please contact our support team. It is mandatory.</p>
                </x-ui.card.footer>
                <x-ui.dialog.confirm id="renew-service" title="Renew for {{ $service->cycleLabel() }}?" :action="route('dashboard.services.renew', $service)" variant="primary" icon="refresh-cw" confirm="Raise renewal invoice">
                    We'll raise an invoice for <x-money :amount="$service->recurring_amount" :currency="$service->currency" class="font-semibold text-ink" /> + tax for {{ $service->name() }}. Pay it from the invoice page by UPI, card, net banking or your wallet. <strong>After payment, please contact our support team. It is mandatory.</strong>
                </x-ui.dialog.confirm>
            @endif
        </x-ui.card>

        <x-billing-summary :record="$service" :tax="true" heading="Billing summary" />
    </div>

    <aside class="min-w-0 space-y-6">
        @if ($service->hasVpsControl() && $service->vpsNode?->is_active)
            <x-ui.card as="section" title="Server controls" description="Power, console, OS reinstall, root password and live usage.">
                <x-ui.button icon="terminal" class="w-full" :href="route('dashboard.vps.show', $service)">Manage VPS</x-ui.button>
            </x-ui.card>
        @endif

        {{-- ============================== UPGRADE ============================== --}}
        <x-ui.card as="section" aria-labelledby="h-upgrade">
            <x-ui.card.header>
                <x-ui.card.title id="h-upgrade">Upgrade</x-ui.card.title>
                @if ($upgrades)
                    <x-ui.card.description>Pay only the difference for the rest of this term, to {{ $service->next_due_at->format('j M Y') }}. Tax added at checkout.</x-ui.card.description>
                @endif
            </x-ui.card.header>
            <x-ui.card.content>
                @if ($upgrades)
                    <ul class="space-y-2.5">
                        @foreach ($upgrades as $slug => $option)
                            <li class="flex items-center justify-between gap-3 rounded-lg border border-line-sky px-4 py-3">
                                <span class="min-w-0"><span class="block font-semibold text-ink">{{ $option['name'] }}</span><span class="text-sm">Pay now <x-money :amount="$option['charge']" :currency="$service->currency" class="font-semibold text-ink" /></span></span>
                                <x-ui.button type="button" size="sm" variant="secondary" icon="arrow-up" data-dialog-open="upgrade-{{ $slug }}">Upgrade<span class="sr-only"> to {{ $option['name'] }}</span></x-ui.button>
                                <x-ui.dialog.confirm :id="'upgrade-'.$slug" :title="'Upgrade to '.$option['name'].'?'" :action="route('dashboard.services.upgrade', $service)" variant="primary" icon="arrow-up" confirm="Upgrade and raise invoice">
                                <x-slot:fields><input type="hidden" name="plan" value="{{ $slug }}"></x-slot:fields>
                                We'll raise an invoice for the prorated difference, <x-money :amount="$option['charge']" :currency="$service->currency" class="font-semibold text-ink" /> + tax. The new plan applies once it's paid.
                            </x-ui.dialog.confirm>
                        </li>
                        @endforeach
                    </ul>
                @elseif ($service->status === 'active' && $pendingPlan)
                    <p class="text-sm">A plan change is already booked, see below. Upgrades open again after it.</p>
                @elseif ($service->status === 'active' && (! $plan || str_starts_with((string) $service->plan_slug, 'whmcs-')))
                    <p class="text-sm">This plan is no longer sold, so it has no online upgrade. <a href="{{ route('dashboard.tickets.create', ['service' => $service->id]) }}" class="font-semibold text-cobalt hover:underline">Ask us</a> and we will find the right plan for you.</p>
                @elseif ($service->status === 'active' && in_array($service->group, \App\Models\Service::HAND_BUILT_GROUPS, true))
                    <p class="text-sm">For a bigger size, <a href="{{ route('sales') }}" class="font-semibold text-cobalt hover:underline">message our sales team</a> on WhatsApp.</p>
                @elseif ($service->status === 'active')
                    <p class="text-sm">You're on the largest plan in this range. For more power, <a href="{{ route('hosting.vps') }}" class="font-semibold text-cobalt hover:underline">look at VPS</a> or <a href="{{ route('dashboard.tickets.create', ['service' => $service->id]) }}" class="font-semibold text-cobalt hover:underline">ask us</a>.</p>
                @else
                    <p class="text-sm">Upgrades are available once the service is active and paid up.</p>
                @endif
            </x-ui.card.content>
        </x-ui.card>

        {{-- ============================== DOWNGRADE ============================== --}}
        @if ($downgrades || $pendingPlan)
            <x-ui.card as="section" aria-labelledby="h-downgrade">
                <x-ui.card.header>
                    <x-ui.card.title id="h-downgrade">Downgrade</x-ui.card.title>
                    @unless ($pendingPlan)
                        <x-ui.card.description>Switch to a smaller plan from your next renewal{{ $service->next_due_at ? ' on '.$service->next_due_at->format('j M Y') : '' }}. Nothing changes before then, and there's no charge now.</x-ui.card.description>
                    @endunless
                </x-ui.card.header>
                <x-ui.card.content>
                    @if ($pendingPlan)
                        <x-ui.alert variant="info" icon="calendar-clock">Moving to <span class="font-semibold text-ink">{{ $pendingPlan['name'] }}</span> at your renewal on {{ $service->next_due_at?->format('j M Y') ?? 'the next renewal' }}.</x-ui.alert>
                        <form method="POST" action="{{ route('dashboard.services.downgrade', $service) }}" class="mt-4">
                            @csrf
                            <input type="hidden" name="plan" value="">
                            <x-ui.button variant="outline" class="w-full">Keep my current plan</x-ui.button>
                        </form>
                    @else
                        <ul class="space-y-2.5">
                            @foreach ($downgrades as $slug => $option)
                                <li class="flex items-center justify-between gap-3 rounded-lg border border-line-sky px-4 py-3">
                                    <span class="min-w-0"><span class="block font-semibold text-ink">{{ $option['name'] }}</span><span class="text-sm">Renews at <x-money :amount="$option['renewal']" :currency="$service->currency" class="font-semibold text-ink" /></span></span>
                                    <x-ui.button type="button" size="sm" variant="outline" data-dialog-open="downgrade-{{ $slug }}">Schedule<span class="sr-only"> {{ $option['name'] }}</span></x-ui.button>
                                    <x-ui.dialog.confirm :id="'downgrade-'.$slug" :title="'Move to '.$option['name'].' at your next renewal?'" :action="route('dashboard.services.downgrade', $service)" variant="primary" icon="arrow-down" confirm="Schedule downgrade">
                                    <x-slot:fields><input type="hidden" name="plan" value="{{ $slug }}"></x-slot:fields>
                                    Check your site fits the smaller plan's limits. Nothing changes before the renewal, and you can cancel this any time until then.
                                </x-ui.dialog.confirm>
                            </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card.content>
            </x-ui.card>
        @endif

        {{-- ============================== DETAILS ============================== --}}
        <x-ui.card as="section" title="Service details">
            <dl class="space-y-2.5 text-sm">
                <div class="flex justify-between gap-3"><dt>Service ID</dt><dd class="font-semibold text-ink">#{{ $service->id }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Activated</dt><dd class="font-semibold text-ink">{{ $service->activated_at?->timezone('Asia/Kolkata')->format('j M Y') ?? 'Not yet' }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Ordered</dt><dd class="font-semibold text-ink">{{ $service->created_at->timezone('Asia/Kolkata')->format('j M Y') }}</dd></div>
            </dl>
            @unless ($service->hasPanel() || $service->hasServerLogin())
                <p class="mt-4 text-sm">{{ $service->isServer() ? 'Your server login details arrive in a support ticket when the server is set up.' : 'Your login details show on this page when the service is set up.' }}</p>
            @endunless
        </x-ui.card>
    </aside>
</div>
@endsection
