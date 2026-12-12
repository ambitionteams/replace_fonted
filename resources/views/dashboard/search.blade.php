@extends('layouts.client', ['title' => 'Search'])

@section('client')
<x-ui.page-header icon="search" tone="cobalt" title="Search your account" description="Find a service, domain, invoice or ticket." />

<form role="search" method="GET" action="{{ route('dashboard.search') }}" class="flex max-w-2xl flex-col gap-2 sm:flex-row">
    <label for="search-q" class="sr-only">Search services, domains, invoices and tickets</label>
    <div class="min-w-0 flex-1"><x-ui.input id="search-q" type="search" name="q" :value="$q" maxlength="80" icon="search" placeholder="Domain, invoice number, ticket number or subject" autofocus /></div>
    <x-ui.button variant="primary" icon="search" class="shrink-0">Search</x-ui.button>
</form>

@if (mb_strlen($q) >= 2)
    <p class="mt-6 text-sm" role="status"><span class="font-semibold text-ink">{{ $total }}</span> {{ \Illuminate\Support\Str::plural('result', $total) }} for "{{ $q }}".</p>
    @if ($total === 0)
        <x-ui.empty-state icon="search-x" title="Nothing matched" description="Try a domain name, an invoice number (for example 42) or a word from a ticket subject." class="mt-4" />
    @else
        <div class="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-2">
            @foreach ([
                'services' => ['Services', 'server'], 'domains' => ['Domains', 'globe'],
                'invoices' => ['Invoices', 'receipt-indian-rupee'], 'tickets' => ['Tickets', 'life-buoy'],
            ] as $key => [$label, $icon])
                @continue($results[$key]->isEmpty())
                <x-ui.card as="section" class="min-w-0" aria-labelledby="r-{{ $key }}">
                    <x-ui.card.header border>
                        <x-ui.card.title id="r-{{ $key }}" class="flex items-center gap-2 text-base"><x-lucide :name="$icon" class="size-4.5 text-cobalt" />{{ $label }}</x-ui.card.title>
                        <x-ui.card.action><x-ui.badge variant="muted">{{ $results[$key]->count() }}</x-ui.badge></x-ui.card.action>
                    </x-ui.card.header>
                    <ul class="divide-y divide-line-sky">
                        @foreach ($results[$key] as $item)
                            <li>
                                @switch($key)
                                    @case('services')
                                        <a href="{{ $item->hasVpsControl() ? route('dashboard.vps.show', $item) : route('dashboard.services.show', $item) }}" class="flex items-center justify-between gap-3 px-6 py-3 hover:bg-ice/60">
                                            <span class="min-w-0"><span class="block truncate font-semibold text-ink">{{ $item->name() }}</span><span class="text-sm">{{ $item->domain }}</span></span><x-status :status="$item->status" />
                                        </a>
                                        @break
                                    @case('domains')
                                        <a href="{{ route('dashboard.domains.show', $item) }}" class="flex items-center justify-between gap-3 px-6 py-3 hover:bg-ice/60">
                                            <span class="truncate font-semibold text-ink">{{ $item->name }}</span><x-status :status="$item->status" />
                                        </a>
                                        @break
                                    @case('invoices')
                                        <a href="{{ route('dashboard.invoices.show', $item) }}" class="flex items-center justify-between gap-3 px-6 py-3 hover:bg-ice/60">
                                            <span class="truncate font-semibold text-ink">{{ $item->displayNumber() }}</span>
                                            <span class="flex items-center gap-3"><x-money :amount="$item->total" :currency="$item->currency" class="text-sm font-semibold text-ink" /><x-status :status="$item->status" /></span>
                                        </a>
                                        @break
                                    @case('tickets')
                                        <a href="{{ route('dashboard.tickets.show', $item) }}" class="flex items-center justify-between gap-3 px-6 py-3 hover:bg-ice/60">
                                            <span class="truncate font-semibold text-ink">#{{ $item->number }} {{ $item->subject }}</span><x-status :status="$item->status" />
                                        </a>
                                        @break
                                @endswitch
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endforeach
        </div>
    @endif
@elseif ($q !== '')
    <p class="mt-6 text-sm">Type at least 2 characters.</p>
@endif
@endsection
