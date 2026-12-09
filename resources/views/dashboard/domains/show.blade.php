@extends('layouts.client', ['title' => $domain->name])

@php
    $ns = old('ns', $domain->nameservers ?: $defaultNameservers);
    $ns = array_pad(array_values($ns), 4, '');
    $active = $domain->status === 'active';
@endphp

@section('client')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('dashboard.domains') }}" class="font-semibold text-cobalt hover:underline">My domains</a> <span aria-hidden="true">/</span> {{ $domain->name }}</nav>

<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="break-all text-3xl font-bold">{{ $domain->name }}</h1>
    <x-status :status="$domain->status" />
</div>

@if ($domain->status === 'pending_transfer')
    <p class="mt-4 rounded-[var(--radius-control)] border border-line-sky bg-cobalt-tint px-4 py-3 text-sm font-medium text-cobalt">
        Transfers usually finish within 5 to 7 days. Your current registrar may email you to approve it; approving it speeds things up.
    </p>
@endif
@if ($domain->pending_action)
    <p class="mt-4 rounded-[var(--radius-control)] border border-line-sky bg-cobalt-tint px-4 py-3 text-sm font-medium text-cobalt">
        {{ \App\Services\Registrars\DomainOperations::PENDING_MESSAGES[$domain->pending_action] ?? 'Our domain team is working on this domain.' }}
    </p>
@endif

<x-billing-summary :record="$domain" :tax="true" class="mt-8" />

<div class="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-2">
    <section class="card p-6" aria-labelledby="h-renewal">
        <h2 id="h-renewal" class="text-xl font-bold">Renewal</h2>
        <dl class="mt-4 grid grid-cols-2 gap-4">
            <div><dt class="text-sm">Expires</dt><dd class="font-semibold text-ink">{{ $domain->expires_at?->format('j M Y') ?? 'After the transfer' }}</dd></div>
            <div><dt class="text-sm">Renewal price</dt><dd class="font-semibold text-ink"><x-money :amount="$domain->recurring_amount" :currency="$domain->currency" />/yr <span class="font-normal text-ink-soft">+ tax</span></dd></div>
        </dl>

        <form method="POST" action="{{ route('dashboard.domains.auto-renew', $domain) }}" class="mt-6 flex items-center justify-between gap-4 rounded-[var(--radius-control)] border border-line-sky px-4 py-3">
            @csrf @method('PUT')
            <input type="hidden" name="auto_renew" value="0">
            <label for="auto-renew" class="min-w-0">
                <span class="block font-semibold text-ink">Auto-renew</span>
                <span class="block text-sm">We raise a renewal invoice {{ config('billing.renewal_invoice_days') }} days before expiry.</span>
            </label>
            <span class="flex items-center gap-3">
                <input id="auto-renew" type="checkbox" name="auto_renew" value="1" class="peer sr-only" data-autosubmit @checked($domain->auto_renew)>
                <label for="auto-renew" class="switch" aria-hidden="true"></label>
                <noscript><button class="btn-soft px-3 py-1.5 text-sm">Save</button></noscript>
            </span>
        </form>

        @if ($openInvoice)
            <p class="mt-5 flex flex-wrap items-center gap-3 rounded-[var(--radius-control)] bg-amber-tint px-4 py-3 text-sm font-medium text-amber-strong">
                Renewal invoice {{ $openInvoice->displayNumber() }} is waiting for payment.
                <a href="{{ route('dashboard.invoices.show', $openInvoice) }}" class="font-semibold underline underline-offset-2">View and pay</a>
            </p>
        @elseif (in_array($domain->status, ['active', 'expired'], true))
            <form method="POST" action="{{ route('dashboard.domains.renew', $domain) }}" class="mt-5 flex flex-wrap items-end gap-3">
                @csrf
                <div>
                    <label for="years" class="field-label">Renew for</label>
                    <select id="years" name="years" class="field w-auto py-2.5">
                        @foreach ([1, 2, 3, 5] as $y)<option value="{{ $y }}">{{ $y }} {{ \Illuminate\Support\Str::plural('year', $y) }}</option>@endforeach
                    </select>
                </div>
                <button class="btn-primary"><x-lucide name="refresh-cw" class="size-4" />Renew now</button>
            </form>
        @endif
    </section>

    <section class="card p-6" aria-labelledby="h-ns">
        <h2 id="h-ns" class="text-xl font-bold">Nameservers</h2>
        @if (! $canChangeNameservers)
            <p class="mt-1 text-sm">Your domain uses our nameservers, so your website, email and DNS records work with no setup.</p>
            <ul class="mt-4 space-y-1.5" aria-label="Our nameservers">
                @foreach ($defaultNameservers as $value)
                    <li class="flex items-center gap-2 font-mono text-sm font-semibold text-ink"><x-lucide name="server" class="size-4 text-cobalt" />{{ $value }}</li>
                @endforeach
            </ul>
            @php $current = array_values(array_filter((array) $domain->nameservers)); @endphp
            @if ($current && array_map('strtolower', $current) !== array_map('strtolower', $defaultNameservers))
                <p class="mt-3 text-sm">Currently set at the registry: {{ implode(', ', $current) }}. Our team can move it to the nameservers above.</p>
            @endif
            <p class="mt-4 text-sm"><a href="#h-dns" class="font-semibold text-cobalt hover:underline">Manage your records in the zone editor below</a>: A, AAAA, CNAME, MX, TXT, SRV and CAA.</p>
        @elseif ($active)
            <p class="mt-1 text-sm">Point the domain at our hosting (default) or at another DNS provider.</p>
            <form method="POST" action="{{ route('dashboard.domains.nameservers', $domain) }}" class="mt-4 space-y-3" novalidate>
                @csrf @method('PUT')
                @foreach ($ns as $i => $value)
                    <x-form.field name="ns[{{ $i }}]" :label="'Nameserver '.($i + 1).($i > 1 ? ' (optional)' : '')" :value="$value" :id="'ns-'.$i" autocomplete="off" spellcheck="false" />
                @endforeach
                @error('ns')<p class="field-error">{{ $message }}</p>@enderror
                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <button class="btn-primary">Save nameservers</button>
                    <span class="text-sm">Ours: {{ implode(', ', $defaultNameservers) }}</span>
                </div>
            </form>
        @else
            <p class="mt-1 text-sm">Point the domain at our hosting (default) or at another DNS provider.</p>
            <ul class="mt-4 space-y-1 text-sm font-semibold text-ink">
                @foreach (array_filter($ns) as $value)<li>{{ $value }}</li>@endforeach
            </ul>
            <p class="mt-3 text-sm">You can change nameservers once the domain is active.</p>
        @endif
    </section>

    <section class="card p-6" aria-labelledby="h-lock">
        <h2 id="h-lock" class="text-xl font-bold">Registrar lock</h2>
        <p class="mt-1 text-sm">Keeps the domain from being transferred away without you. Turn it off only while you move the domain to another registrar.</p>
        @if ($active)
            <form method="POST" action="{{ route('dashboard.domains.lock', $domain) }}" class="mt-4 flex items-center justify-between gap-4 rounded-[var(--radius-control)] border border-line-sky px-4 py-3">
                @csrf @method('PUT')
                <input type="hidden" name="registrar_lock" value="0">
                <label for="registrar-lock" class="min-w-0">
                    <span class="block font-semibold text-ink">Transfer lock</span>
                    <span class="block text-sm">{{ $domain->registrar_lock ? 'On: transfers are blocked.' : 'Off: the domain can be transferred.' }}</span>
                </label>
                <span class="flex items-center gap-3">
                    <input id="registrar-lock" type="checkbox" name="registrar_lock" value="1" class="peer sr-only" data-autosubmit @checked($domain->registrar_lock)>
                    <label for="registrar-lock" class="switch" aria-hidden="true"></label>
                    <noscript><button class="btn-soft px-3 py-1.5 text-sm">Save</button></noscript>
                </span>
            </form>
        @else
            <p class="mt-3 text-sm">Available once the domain is active.</p>
        @endif
    </section>

    <section class="card p-6" aria-labelledby="h-epp">
        <h2 id="h-epp" class="text-xl font-bold">Transfer out (EPP code)</h2>
        <p class="mt-1 text-sm">Moving this domain to another registrar? You'll need its EPP (authorisation) code. Keep it private: anyone with it can move your domain.</p>
        @if (! $active)
            <p class="mt-3 text-sm">Available once the domain is active.</p>
        @elseif ($domain->hasOpenEppRequest())
            <p class="mt-4 rounded-[var(--radius-control)] border border-line-sky bg-cobalt-tint px-4 py-3 text-sm font-medium text-cobalt" role="status">
                Request sent on {{ $domain->epp_requested_at->format('j M Y') }}. Our domain team will reply in your support ticket with the code, usually within one working day.
                @if ($domain->epp_ticket_id)<a href="{{ route('dashboard.tickets.show', $domain->epp_ticket_id) }}" class="font-semibold underline underline-offset-2">Open the ticket</a>@endif
            </p>
        @elseif ($domain->eppLocked())
            <div class="mt-4">
                <button type="button" class="btn-outline cursor-not-allowed opacity-60" aria-disabled="true" aria-describedby="epp-lock-note">
                    <x-lucide name="lock" class="size-4" />Get EPP code
                </button>
                <p id="epp-lock-note" class="mt-2 text-sm">
                    Available from {{ $domain->eppAvailableFrom()->format('j M Y') }}. Registries do not allow a transfer in the first {{ config('registrars.epp_lock_days') }} days after a domain is bought.
                </p>
            </div>
        @else
            <form method="POST" action="{{ route('dashboard.domains.epp', $domain) }}" class="mt-4">
                @csrf
                <button class="btn-outline"><x-lucide name="key-round" class="size-4" />Get EPP code</button>
                <p class="mt-2 text-sm">For your security the code is not shown here: we open a support ticket and our domain team replies there with the code.
                    @if ($domain->epp_sent_at) Last code sent on {{ $domain->epp_sent_at->format('j M Y') }}. @endif</p>
            </form>
        @endif
    </section>

    <section class="card min-w-0 scroll-mt-24 p-6 xl:col-span-2" aria-labelledby="h-dns">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="h-dns" class="text-xl font-bold">DNS zone editor</h2>
                <p class="mt-1 text-sm">
                    @if ($domain->hasDnsZone())
                        Hosted on our DNS. Changes are published straight away and reach visitors as the old TTL expires.
                    @else
                        Used while the domain points at our nameservers ({{ implode(', ', $defaultNameservers) }}).
                        @unless ($connected) Our team publishes changes, usually within an hour. @endunless
                    @endif
                </p>
            </div>
            @if ($active && $dnsAvailable)
                <form method="POST" action="{{ route('dashboard.domains.dns.enable', $domain) }}" data-confirm="Host the DNS for {{ $domain->name }} with us? We will point its nameservers to our DNS.">
                    @csrf<button class="btn-soft px-3.5 py-2 text-sm"><x-lucide name="power" class="size-4" />Use our DNS hosting</button>
                </form>
            @endif
        </div>

        @if ($domain->hasDnsZone())
            <x-dns.nameservers class="mt-5" :domain="$domain" :status="$nsStatus" :check-url="route('dashboard.domains.show', [$domain, 'check' => 1]).'#h-dns'" />
        @endif

        <x-dns.zone-editor class="mt-5" :domain="$domain" :records="$records" routes="dashboard.domains.dns" :editable="$active"
            :can-proxy="$domain->dnsProvider?->driver === 'cloudflare'" :export-url="route('dashboard.domains.dns.export', $domain)" />
    </section>
</div>
@endsection
