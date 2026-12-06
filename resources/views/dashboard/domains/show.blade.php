@extends('layouts.dashboard', ['title' => $domain->name])

@php
    $ns = old('ns', $domain->nameservers ?: $defaultNameservers);
    $ns = array_pad(array_values($ns), 4, '');
    $active = $domain->status === 'active';
@endphp

@section('dashboard')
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
                <span class="block text-sm">We raise a renewal invoice {{ config('billing.renewal_notice_days') }} days before expiry.</span>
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
        <p class="mt-1 text-sm">Point the domain at our hosting (default) or at another DNS provider.</p>
        @if ($active)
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
        @if ($epp)
            <div class="mt-4 rounded-[var(--radius-control)] border border-line-sky bg-ice px-4 py-3">
                <p class="text-sm">EPP code for {{ $domain->name }}, shown once:</p>
                <p class="mt-1 select-all break-all font-mono text-lg font-semibold text-ink">{{ $epp }}</p>
            </div>
        @elseif ($active)
            <form method="POST" action="{{ route('dashboard.domains.epp', $domain) }}" class="mt-4">
                @csrf
                <button class="btn-outline"><x-lucide name="key-round" class="size-4" />Show EPP code</button>
            </form>
        @else
            <p class="mt-3 text-sm">Available once the domain is active.</p>
        @endif
    </section>

    <section class="card min-w-0 p-6 xl:col-span-2" aria-labelledby="h-dns">
        <h2 id="h-dns" class="text-xl font-bold">DNS records</h2>
        <p class="mt-1 text-sm">These records are used while the domain points at our nameservers ({{ implode(', ', $defaultNameservers) }}).
            @unless ($connected) Our team publishes changes, usually within an hour. @endunless</p>

        @if ($records->isNotEmpty())
            <div class="mt-4 overflow-x-auto">
                <table class="data-table w-full min-w-[36rem]">
                    <caption class="sr-only">DNS records for {{ $domain->name }}</caption>
                    <thead><tr><th scope="col">Type</th><th scope="col">Name</th><th scope="col">Value</th><th scope="col">TTL</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($records as $record)
                            <tr>
                                <td class="font-semibold text-ink">{{ $record->type }}</td>
                                <td class="break-all">{{ $record->name }}</td>
                                <td class="max-w-xs break-all font-mono text-sm">@if ($record->priority !== null)<span class="text-ink-soft">{{ $record->priority }}</span> @endif{{ $record->content }}</td>
                                <td>{{ $record->ttl }}</td>
                                <td class="text-right">
                                    <form method="POST" action="{{ route('dashboard.domains.dns.destroy', [$domain, $record]) }}" data-confirm="Delete this {{ $record->type }} record?">
                                        @csrf @method('DELETE')
                                        <button class="text-sm font-semibold text-danger hover:underline">Delete<span class="sr-only"> {{ $record->type }} {{ $record->name }}</span></button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="mt-4 text-sm">No custom records yet.</p>
        @endif

        @if ($active)
            <form method="POST" action="{{ route('dashboard.domains.dns.store', $domain) }}" class="mt-6 grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-[7rem_minmax(0,1fr)_minmax(0,2fr)_6rem_7rem_auto]" novalidate>
                @csrf
                <div>
                    <label for="dns-type" class="field-label">Type</label>
                    <select id="dns-type" name="type" class="field py-2.5">
                        @foreach (\App\Models\DnsRecord::TYPES as $type)<option @selected(old('type') === $type)>{{ $type }}</option>@endforeach
                    </select>
                </div>
                <x-form.field name="name" id="dns-name" label="Name" :value="old('name', '@')" bag="dns" autocomplete="off" spellcheck="false" />
                <x-form.field name="content" id="dns-content" label="Value" bag="dns" autocomplete="off" spellcheck="false" />
                <x-form.field name="priority" id="dns-priority" label="Priority" type="number" min="0" max="65535" bag="dns" hint="MX/SRV" />
                <div>
                    <label for="dns-ttl" class="field-label">TTL</label>
                    <select id="dns-ttl" name="ttl" class="field py-2.5">
                        @foreach ([300 => '5 min', 600 => '10 min', 1800 => '30 min', 3600 => '1 hour', 14400 => '4 hours', 86400 => '1 day'] as $sec => $label)<option value="{{ $sec }}" @selected((int) old('ttl', 3600) === $sec)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <button class="btn-primary"><x-lucide name="plus" class="size-4" />Add record</button>
            </form>
        @endif
    </section>
</div>
@endsection
