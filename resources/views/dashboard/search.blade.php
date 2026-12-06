@extends('layouts.client', ['title' => 'Search'])

@section('client')
<h1 class="text-3xl font-bold">Search your account</h1>
<form role="search" method="GET" action="{{ route('dashboard.search') }}" class="mt-5 flex max-w-2xl gap-2">
    <label for="search-q" class="sr-only">Search services, domains, invoices and tickets</label>
    <input id="search-q" type="search" name="q" value="{{ $q }}" maxlength="80" class="field mt-0" placeholder="Domain, invoice number, ticket number or subject" autofocus>
    <button class="btn-primary shrink-0"><x-lucide name="search" class="size-4" />Search</button>
</form>

@if (mb_strlen($q) >= 2)
    <p class="mt-6" role="status">{{ $total }} {{ \Illuminate\Support\Str::plural('result', $total) }} for "{{ $q }}".</p>
    <div class="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-2">
        @foreach ([
            'services' => ['Services', 'server'], 'domains' => ['Domains', 'globe'],
            'invoices' => ['Invoices', 'receipt-indian-rupee'], 'tickets' => ['Tickets', 'life-buoy'],
        ] as $key => [$label, $icon])
            @continue($results[$key]->isEmpty())
            <section class="card min-w-0 p-5" aria-labelledby="r-{{ $key }}">
                <h2 id="r-{{ $key }}" class="flex items-center gap-2 text-lg font-bold"><x-lucide :name="$icon" class="size-5 text-cobalt" />{{ $label }}</h2>
                <ul class="mt-2 divide-y divide-line-sky">
                    @foreach ($results[$key] as $item)
                        <li>
                            @switch($key)
                                @case('services')
                                    <a href="{{ $item->hasVpsControl() ? route('dashboard.vps.show', $item) : route('dashboard.services.show', $item) }}" class="flex items-center justify-between gap-3 py-2.5 hover:text-cobalt">
                                        <span class="min-w-0"><span class="block truncate font-semibold text-ink">{{ $item->name() }}</span><span class="text-sm">{{ $item->domain }}</span></span><x-status :status="$item->status" />
                                    </a>
                                    @break
                                @case('domains')
                                    <a href="{{ route('dashboard.domains.show', $item) }}" class="flex items-center justify-between gap-3 py-2.5 hover:text-cobalt">
                                        <span class="truncate font-semibold text-ink">{{ $item->name }}</span><x-status :status="$item->status" />
                                    </a>
                                    @break
                                @case('invoices')
                                    <a href="{{ route('dashboard.invoices.show', $item) }}" class="flex items-center justify-between gap-3 py-2.5 hover:text-cobalt">
                                        <span class="truncate font-semibold text-ink">{{ $item->displayNumber() }}</span>
                                        <span class="text-right"><x-money :amount="$item->total" :currency="$item->currency" class="block text-sm font-semibold text-ink" /><x-status :status="$item->status" /></span>
                                    </a>
                                    @break
                                @case('tickets')
                                    <a href="{{ route('dashboard.tickets.show', $item) }}" class="flex items-center justify-between gap-3 py-2.5 hover:text-cobalt">
                                        <span class="truncate font-semibold text-ink">#{{ $item->number }} {{ $item->subject }}</span><x-status :status="$item->status" />
                                    </a>
                                    @break
                            @endswitch
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
    @if ($total === 0)
        <p class="mt-2">Try a domain name, an invoice number (for example 42) or a word from a ticket subject.</p>
    @endif
@elseif ($q !== '')
    <p class="mt-6">Type at least 2 characters.</p>
@endif
@endsection
