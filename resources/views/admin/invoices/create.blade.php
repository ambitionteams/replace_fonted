@extends('layouts.admin', ['title' => 'Create invoice'])

@section('admin')
<x-ui.page-header icon="receipt-indian-rupee" tone="amber-strong" title="Create invoice" :breadcrumb="[['Invoices', route('admin.invoices')], ['Create invoice']]"
    description="Make an invoice for a client: renew their domains and services, or write your own lines. GST is added from the client's billing address." />

<x-ui.card as="section" class="mb-6" title="Client">
    @if ($client)
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="min-w-0"><a href="{{ route('admin.clients.show', $client) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $client->name }}</a>@if ($client->client_number) · #{{ $client->client_number }}@endif <span class="block break-all text-sm">{{ $client->email }}</span></p>
            <x-ui.button variant="outline" size="sm" icon="repeat" :href="route('admin.invoices.create')">Change client</x-ui.button>
        </div>
        @if (! $client->hasBillingAddress())<x-ui.alert variant="warning" class="mt-4">This client has no complete billing address, so GST may be worked out for the wrong state. Fill it in on the client page first.</x-ui.alert>@endif
    @else
        <form method="GET" action="{{ route('admin.invoices.create') }}" class="flex flex-wrap items-end gap-3" role="search">
            <div class="grid min-w-0 flex-1 gap-1.5 sm:max-w-md">
                <x-ui.label for="find">Find a client</x-ui.label>
                <x-ui.input id="find" name="find" type="search" icon="search" :value="$find" placeholder="Name, email, domain or client number" autofocus />
            </div>
            <x-ui.button variant="outline" icon="search">Search</x-ui.button>
        </form>
        @if ($find !== '')
            <ul class="mt-4 divide-y divide-line-sky rounded-lg border border-line-sky" aria-label="Matching clients">
                @forelse ($matches as $m)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <span class="min-w-0"><span class="font-semibold text-ink">{{ $m->name }}</span>@if ($m->client_number) · #{{ $m->client_number }}@endif <span class="block break-all text-sm">{{ $m->email }}</span></span>
                        <x-ui.button size="sm" variant="secondary" :href="route('admin.invoices.create', ['client' => $m->id])">Choose</x-ui.button>
                    </li>
                @empty
                    <li class="px-4 py-3">No client matches "{{ $find }}".</li>
                @endforelse
            </ul>
        @endif
    @endif
</x-ui.card>

@if ($client)
@if ($errors->any())
    <x-ui.alert variant="destructive" class="mb-6" title="The invoice is not created yet">
        <ul class="list-disc pl-5">@foreach (array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach</ul>
    </x-ui.alert>
@endif

@if ($items->count() >= 10 || $q !== '')
    <form method="GET" action="{{ route('admin.invoices.create') }}" class="mb-4 flex flex-wrap items-end gap-3" role="search">
        <input type="hidden" name="client" value="{{ $client->id }}">
        <div class="grid min-w-0 flex-1 gap-1.5 sm:max-w-md">
            <x-ui.label for="item">Find a domain or service of this client</x-ui.label>
            <x-ui.input id="item" name="item" type="search" icon="search" :value="$q" placeholder="Domain name" />
        </div>
        <x-ui.button variant="outline" icon="search">Search</x-ui.button>
    </form>
@endif

<form method="POST" action="{{ route('admin.invoices.store') }}" class="space-y-6" novalidate>
    @csrf
    <input type="hidden" name="user_id" value="{{ $client->id }}">

    <x-ui.card as="section" title="Renew" description="Tick what this invoice renews. When it is paid, a service gets its new due date and a domain goes to the domain team. The soonest 25 of each are listed.">
        @if ($whmcsOpen && $items->contains('whmcs', true))
            <x-ui.alert variant="warning" class="mb-4">Items marked WHMCS still follow WHMCS: their dates come from there until you close it. Record the renewal in WHMCS too.</x-ui.alert>
        @endif
        <x-ui.table flush label="Items to renew" :empty="$items->isEmpty()" :empty-title="$q !== '' ? 'Nothing found' : 'This client has nothing to renew'" empty-icon="calendar-clock">
            <x-slot:head><th scope="col">Renew</th><th scope="col">Domain or service</th><th scope="col">Expiry date</th><th scope="col">Length</th><th scope="col" class="num">Price before tax</th></x-slot:head>
            @foreach ($items as $i)
                @php
                    $field = $i['type'] === 'service' ? 'services' : 'domains';
                    $blocked = $i['open'] || $i['closed'];
                    $on = old('user_id') ? in_array((string) $i['id'], array_map('strval', (array) old($field, [])), true) : $picked === $i['key'];
                @endphp
                <tr>
                    <td><input type="checkbox" name="{{ $field }}[]" value="{{ $i['id'] }}" class="ui-checkbox" aria-label="Renew {{ $i['name'] }}{{ $i['detail'] ? ' '.$i['detail'] : '' }}" @checked($on && ! $blocked) @disabled($blocked)></td>
                    <td><span class="font-semibold text-ink">{{ $i['name'] }}</span>@if ($i['whmcs']) <x-ui.badge variant="muted">WHMCS</x-ui.badge>@endif
                        <span class="block text-xs">{{ $i['detail'] }}</span>
                        @if ($i['open'])<a href="{{ route('admin.invoices.show', $i['open']) }}" class="block text-xs font-semibold text-cobalt hover:underline">Unpaid renewal invoice {{ $i['open']->displayNumber() }}</a>
                        @elseif ($i['closed'])<span class="block text-xs text-amber-strong">{{ $i['closed'] }}</span>@endif
                    </td>
                    <td class="whitespace-nowrap">{{ $i['date']?->format('j M Y') ?? 'Not set' }}</td>
                    <td>
                        @if ($i['type'] === 'domain' && ! $blocked)
                            <select name="years[{{ $i['id'] }}]" class="field h-9 w-auto py-1 text-sm" aria-label="Years for {{ $i['name'] }}">
                                @for ($y = 1; $y <= $i['max_years']; $y++)<option value="{{ $y }}" @selected((int) old('years.'.$i['id'], 1) === $y)>{{ $y }} {{ str('year')->plural($y) }}</option>@endfor
                            </select>
                        @else{{ $i['per'] }}@endif
                    </td>
                    <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$i['price']" :currency="$i['currency']" />@if ($i['type'] === 'domain')<span class="block text-xs font-normal text-ink-soft">per year</span>@endif</td>
                </tr>
            @endforeach
        </x-ui.table>
    </x-ui.card>

    <x-ui.card as="section" title="Other lines" description="Anything else you charge for, with the amount before tax. Empty rows are left out.">
        <div class="grid gap-3">
            @for ($n = 0; $n < $rows; $n++)
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_11rem]">
                    <x-ui.field :name="'lines['.$n.'][description]'" :id="'l-desc-'.$n" :label="'Description '.($n + 1)" :value="old('lines.'.$n.'.description')" />
                    <x-ui.field :name="'lines['.$n.'][amount]'" :id="'l-amt-'.$n" :label="'Amount '.($n + 1)" type="number" step="0.01" min="0.01" input-class="price" :value="old('lines.'.$n.'.amount')" />
                </div>
            @endfor
        </div>
    </x-ui.card>

    <x-ui.card as="section" title="Invoice">
        <div class="grid gap-4 sm:grid-cols-2 lg:max-w-xl">
            <x-ui.field name="currency" id="i-currency" label="Currency" type="select" :options="array_combine($currencies, $currencies)" :value="old('currency', $currency)" />
            <x-ui.field name="due_at" id="i-due" label="Due date" type="date" :value="old('due_at', $due)" required />
            <x-ui.field name="notes" id="i-notes" label="Notes (optional)" type="textarea" rows="3" maxlength="1000" class="sm:col-span-2" :value="old('notes')" hint="Printed at the bottom of the invoice, but not on a GST invoice." />
        </div>
        <div class="mt-5 flex flex-wrap gap-3 border-t border-line-sky pt-5">
            <x-ui.button type="submit" name="send" value="1" variant="primary" icon="send">Create and email to client</x-ui.button>
            <x-ui.button type="submit" name="send" value="0" variant="outline" icon="check">Create only</x-ui.button>
        </div>
        <p class="mt-3 text-sm">The email goes to {{ $client->email }} with the invoice as a PDF.</p>
    </x-ui.card>
</form>
@endif
@endsection
