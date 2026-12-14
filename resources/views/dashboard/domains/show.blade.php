@extends('layouts.client', ['title' => $domain->name])

@php
    $ns = old('ns', $domain->nameservers ?: $defaultNameservers);
    $ns = array_pad(array_values($ns), 4, '');
    $active = $domain->status === 'active';
@endphp

@section('client')
<x-ui.page-header :title="$domain->name" icon="globe" :breadcrumb="[['My domains', route('dashboard.domains')], [$domain->name]]" class="[&_h1]:break-all">
    <p class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-status :status="$domain->status" />
        @if ($domain->expires_at)<span>Expires {{ $domain->expires_at->format('j M Y') }}</span>@endif
        <span aria-hidden="true">·</span><span>Auto-renew {{ $domain->auto_renew ? 'on' : 'off' }}</span>
    </p>
    <x-slot:actions>
        <x-ui.button variant="outline" icon="life-buoy" :href="route('dashboard.tickets.create')">Get help</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="space-y-3">
    @if ($domain->status === 'pending_transfer')
        <x-ui.alert variant="info" icon="arrow-right-left" title="Transfer in progress">
            Transfers usually finish within 5 to 7 days. Your current registrar may email you to approve it; approving it speeds things up.
        </x-ui.alert>
    @endif
    @if ($domain->pending_action)
        <x-ui.alert variant="info" icon="loader-circle">
            {{ \App\Services\Registrars\DomainOperations::PENDING_MESSAGES[$domain->pending_action] ?? 'Our domain team is working on this domain.' }}
        </x-ui.alert>
    @endif
</div>

<x-billing-summary :record="$domain" :tax="true" class="mt-6" />

<div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
    {{-- ============================== RENEWAL ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-renewal">
        <x-ui.card.header>
            <x-ui.card.title id="h-renewal">Renewal</x-ui.card.title>
            <x-ui.card.description>Keep the domain yours: renew early or let us raise the invoice for you.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content class="space-y-5">
            <dl class="grid grid-cols-2 gap-3">
                <div class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt class="text-sm">Expires</dt><dd class="mt-0.5 font-semibold text-ink">{{ $domain->expires_at?->format('j M Y') ?? 'After the transfer' }}</dd></div>
                <div class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt class="text-sm">Renewal price</dt><dd class="mt-0.5 font-semibold text-ink"><x-money :amount="$domain->recurring_amount" :currency="$domain->currency" />/yr <span class="font-normal text-ink-soft">+ tax</span></dd></div>
            </dl>

            <form method="POST" action="{{ route('dashboard.domains.auto-renew', $domain) }}" class="rounded-lg border border-line-sky px-4 py-3">
                @csrf @method('PUT')
                <input type="hidden" name="auto_renew" value="0">
                <x-ui.switch id="auto-renew" name="auto_renew" value="1" data-autosubmit :checked="$domain->auto_renew" label="Auto-renew"
                             :description="'We raise a renewal invoice '.config('billing.renewal_invoice_days').' days before expiry.'" />
                <noscript><x-ui.button size="sm" variant="secondary" class="mt-3">Save</x-ui.button></noscript>
            </form>

            @php $renewal = $domain->renewal(); @endphp
            @if ($openInvoice)
                <x-ui.alert variant="warning" icon="receipt-indian-rupee" title="Renewal invoice {{ $openInvoice->displayNumber() }} is waiting for payment">
                    <x-slot:actions>
                        <x-ui.button size="sm" variant="outline" :href="route('dashboard.invoices.show', $openInvoice)">View and pay</x-ui.button>
                        @if ($renewal['open'])<x-ui.button size="sm" variant="ghost" :href="route('dashboard.domains.renew.form', $domain)">Change years</x-ui.button>@endif
                    </x-slot:actions>
                </x-ui.alert>
            @elseif ($renewal['open'])
                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.button icon="refresh-cw" :href="route('dashboard.domains.renew.form', $domain)">Renew now</x-ui.button>
                    <p class="text-sm">Up to {{ $renewal['max_years'] }} {{ str('year')->plural($renewal['max_years']) }}@if ($renewal['grace_until']) · <span class="font-semibold text-amber-strong">expired: renew before {{ $renewal['grace_until']->format('j M Y') }}</span>@endif</p>
                </div>
            @elseif (! $domain->pending_action)
                <p class="text-sm" data-renewal-closed>{{ $renewal['reason'] }}</p>
            @endif
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== NAMESERVERS ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-ns">
        <x-ui.card.header>
            <x-ui.card.title id="h-ns">Nameservers</x-ui.card.title>
            <x-ui.card.description>
                @if (! $canChangeNameservers)
                    Your domain uses our nameservers, so your website, email and DNS records work with no setup.
                @else
                    Point the domain at our hosting (default) or at another DNS provider.
                @endif
            </x-ui.card.description>
            @if (! $canChangeNameservers)<x-ui.card.action><x-ui.badge variant="success" icon="shield-check">Managed by us</x-ui.badge></x-ui.card.action>@endif
        </x-ui.card.header>
        <x-ui.card.content>
            @if (! $canChangeNameservers)
                <ul class="divide-y divide-line-sky rounded-lg border border-line-sky bg-ice/40" aria-label="Our nameservers">
                    @foreach ($defaultNameservers as $value)
                        <li class="flex items-center gap-3 px-4 py-2.5 font-mono text-sm font-semibold text-ink"><x-lucide name="server" class="size-4 shrink-0 text-cobalt" /><span class="min-w-0 break-all">{{ $value }}</span></li>
                    @endforeach
                </ul>
                @php $current = array_values(array_filter((array) $domain->nameservers)); @endphp
                @if ($current && array_map('strtolower', $current) !== array_map('strtolower', $defaultNameservers))
                    <p class="mt-3 text-sm">Currently set at the registry: {{ implode(', ', $current) }}. Our team can move it to the nameservers above.</p>
                @endif
                <p class="mt-4 text-sm"><a href="#h-dns" class="font-semibold text-cobalt hover:underline">Manage your records in the zone editor below</a>: A, AAAA, CNAME, MX, TXT, SRV and CAA.</p>
            @elseif ($active)
                <form method="POST" action="{{ route('dashboard.domains.nameservers', $domain) }}" class="space-y-3" novalidate>
                    @csrf @method('PUT')
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach ($ns as $i => $value)
                            <x-form.field name="ns[{{ $i }}]" :label="'Nameserver '.($i + 1).($i > 1 ? ' (optional)' : '')" :value="$value" :id="'ns-'.$i" autocomplete="off" spellcheck="false" />
                        @endforeach
                    </div>
                    @error('ns')<p class="text-sm font-medium text-danger">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <x-ui.button>Save nameservers</x-ui.button>
                        <span class="text-sm">Ours: {{ implode(', ', $defaultNameservers) }}</span>
                    </div>
                </form>
            @else
                <ul class="space-y-1 font-mono text-sm font-semibold text-ink">
                    @foreach (array_filter($ns) as $value)<li>{{ $value }}</li>@endforeach
                </ul>
                <p class="mt-3 text-sm">You can change nameservers once the domain is active.</p>
            @endif
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== REGISTRAR LOCK ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-lock">
        <x-ui.card.header>
            <x-ui.card.title id="h-lock">Registrar lock</x-ui.card.title>
            <x-ui.card.description>Keeps the domain from being transferred away without you. Turn it off only while you move the domain to another registrar.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content>
            @if ($active)
                <form method="POST" action="{{ route('dashboard.domains.lock', $domain) }}" class="rounded-lg border border-line-sky px-4 py-3">
                    @csrf @method('PUT')
                    <input type="hidden" name="registrar_lock" value="0">
                    <x-ui.switch id="registrar-lock" name="registrar_lock" value="1" data-autosubmit :checked="$domain->registrar_lock" label="Transfer lock"
                                 :description="$domain->registrar_lock ? 'On: transfers are blocked.' : 'Off: the domain can be transferred.'" />
                    <noscript><x-ui.button size="sm" variant="secondary" class="mt-3">Save</x-ui.button></noscript>
                </form>
            @else
                <p class="text-sm">Available once the domain is active.</p>
            @endif
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== EPP CODE ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-epp">
        <x-ui.card.header>
            <x-ui.card.title id="h-epp">Transfer out (EPP code)</x-ui.card.title>
            <x-ui.card.description>Moving this domain to another registrar? You'll need its EPP (authorisation) code. Keep it private: anyone with it can move your domain.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content>
            @if (! $active)
                <p class="text-sm">Available once the domain is active.</p>
            @elseif ($domain->hasOpenEppRequest())
                <x-ui.alert variant="info" icon="ticket" title="EPP code requested">
                    Request sent on {{ $domain->epp_requested_at->format('j M Y') }}. Our domain team will reply in your support ticket with the code, usually within one working day.
                    @if ($domain->epp_ticket_id)
                        <x-slot:actions><x-ui.button size="sm" variant="outline" icon="external-link" :href="route('dashboard.tickets.show', $domain->epp_ticket_id)">Open the ticket</x-ui.button></x-slot:actions>
                    @endif
                </x-ui.alert>
            @elseif ($domain->eppLocked())
                <x-ui.tooltip :text="'Locked until '.$domain->eppAvailableFrom()->format('j M Y')">
                    <x-ui.button type="button" variant="outline" icon="lock" aria-disabled="true" aria-describedby="epp-lock-note">Get EPP code</x-ui.button>
                </x-ui.tooltip>
                <p id="epp-lock-note" class="mt-3 flex items-start gap-2 rounded-lg bg-ice px-3 py-2.5 text-sm">
                    <x-lucide name="calendar-clock" class="mt-0.5 size-4 shrink-0 text-cobalt" />
                    <span>Available from {{ $domain->eppAvailableFrom()->format('j M Y') }}. Registries do not allow a transfer in the first {{ config('registrars.epp_lock_days') }} days after a domain is bought.</span>
                </p>
            @else
                <form method="POST" action="{{ route('dashboard.domains.epp', $domain) }}">
                    @csrf
                    <x-ui.button variant="outline" icon="key-round">Get EPP code</x-ui.button>
                    <p class="mt-3 text-sm">For your security the code is not shown here: we open a support ticket and our domain team replies there with the code.
                        @if ($domain->epp_sent_at) Last code sent on {{ $domain->epp_sent_at->format('j M Y') }}. @endif</p>
                </form>
            @endif
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== DNS ============================== --}}
    <x-ui.card as="section" class="relative min-w-0 scroll-mt-24 xl:col-span-2" aria-labelledby="h-dns">
        <x-ui.card.header>
            <x-ui.card.title id="h-dns">DNS zone editor</x-ui.card.title>
            <x-ui.card.description>
                @if ($domain->hasDnsZone())
                    Hosted on our DNS. Changes are published straight away and reach visitors as the old TTL expires.
                @else
                    Opens once the domain points at our nameservers ({{ implode(', ', $defaultNameservers) }}). Records are saved on our DNS.
                @endif
            </x-ui.card.description>
            @if ($active && $dnsAvailable)
                <x-ui.card.action>
                    <x-ui.button type="button" size="sm" variant="secondary" icon="power" data-dialog-open="enable-dns">Use our DNS hosting</x-ui.button>
                </x-ui.card.action>
            @endif
        </x-ui.card.header>
        <x-ui.card.content>
            <x-dns.nameservers :domain="$domain" :status="$nsStatus" :check-url="route('dashboard.domains.show', [$domain, 'check' => 1]).'#h-dns'" />

            @if ($dnsReady)
                <x-dns.zone-editor class="mt-5" :domain="$domain" :records="$records" routes="dashboard.domains.dns" :editable="$active"
                    :can-proxy="$domain->dnsProvider?->driver === 'cloudflare'" :export-url="route('dashboard.domains.dns.export', $domain)" />
            @else
                <x-ui.alert variant="warning" icon="hourglass" title="Please wait: we are confirming your DNS" class="mt-5" data-dns-waiting>
                    DNS management opens here once {{ $domain->name }} uses the nameservers above. Set them at your domain registrar
                    if you have not yet. A nameserver update can take up to 24 hours to go live; press Check again to look now.
                    Your records are then saved on our DNS servers.
                </x-ui.alert>
            @endif
        </x-ui.card.content>
    </x-ui.card>
</div>

@if ($active && $dnsAvailable)
    <x-ui.dialog.confirm id="enable-dns" title="Host the DNS for {{ $domain->name }} with us?" :action="route('dashboard.domains.dns.enable', $domain)" variant="primary" icon="power" confirm="Use our DNS hosting">
        We will create a zone with your current records and point the domain's nameservers to our DNS.
    </x-ui.dialog.confirm>
@endif
@endsection
