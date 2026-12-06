@extends('layouts.admin', ['title' => $client->name])

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.clients') }}" class="font-semibold text-cobalt hover:underline">Clients</a> <span aria-hidden="true">/</span> {{ $client->name }}</nav>
<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="text-3xl font-bold">{{ $client->name }}</h1>
    <x-status :status="$client->status" />
    @if ($client->hasTwoFactor())<span class="pill-good"><span class="pill-dot" aria-hidden="true"></span>2FA on</span>@endif
</div>

<div class="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <div class="min-w-0 space-y-6">
        <section class="card overflow-x-auto p-6" aria-labelledby="h-services">
            <h2 id="h-services" class="text-xl font-bold">Services</h2>
            <table class="data-table mt-4 w-full min-w-[36rem]">
                <thead><tr><th scope="col">Service</th><th scope="col">Domain</th><th scope="col">Next due</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse ($client->services as $service)
                        <tr><td>{{ $service->name() }}</td><td class="break-all">{{ $service->domain }}</td><td>{{ $service->next_due_at?->format('j M Y') }}</td><td><x-status :status="$service->status" /></td></tr>
                    @empty <tr><td colspan="4">No services.</td></tr> @endforelse
                </tbody>
            </table>
        </section>
        <section class="card overflow-x-auto p-6" aria-labelledby="h-domains">
            <h2 id="h-domains" class="text-xl font-bold">Domains</h2>
            <table class="data-table mt-4 w-full min-w-[30rem]">
                <thead><tr><th scope="col">Domain</th><th scope="col">Expires</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse ($client->domains as $domain)
                        <tr><td class="break-all">{{ $domain->name }}</td><td>{{ $domain->expires_at?->format('j M Y') }}</td><td><x-status :status="$domain->status" /></td></tr>
                    @empty <tr><td colspan="3">No domains.</td></tr> @endforelse
                </tbody>
            </table>
        </section>
        <section class="card overflow-x-auto p-6" aria-labelledby="h-invoices">
            <h2 id="h-invoices" class="text-xl font-bold">Invoices</h2>
            <table class="data-table mt-4 w-full min-w-[30rem]">
                <thead><tr><th scope="col">Invoice</th><th scope="col">Date</th><th scope="col">Total</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr><td><a href="{{ route('admin.invoices.show', $invoice) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->displayNumber() }}</a></td><td>{{ $invoice->created_at->format('j M Y') }}</td><td><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td><td><x-status :status="$invoice->status" /></td></tr>
                    @empty <tr><td colspan="4">No invoices.</td></tr> @endforelse
                </tbody>
            </table>
        </section>
        <section class="card p-6" aria-labelledby="h-tickets">
            <h2 id="h-tickets" class="text-xl font-bold">Tickets</h2>
            <ul class="mt-4 divide-y divide-line-sky">
                @forelse ($tickets as $ticket)
                    <li class="flex items-center justify-between gap-3 py-2.5"><a href="{{ route('admin.tickets.show', $ticket) }}" class="min-w-0 truncate font-semibold text-cobalt hover:underline">#{{ $ticket->number }} {{ $ticket->subject }}</a><x-status :status="$ticket->status" /></li>
                @empty <li class="py-2.5 text-sm">No tickets.</li> @endforelse
            </ul>
        </section>
    </div>

    <aside class="space-y-6">
        <section class="card p-6 text-sm" aria-labelledby="h-details">
            <h2 id="h-details" class="text-xl font-bold">Details</h2>
            <dl class="mt-3 space-y-2">
                <div><dt>Email</dt><dd class="break-all font-semibold text-ink">{{ $client->email }}</dd></div>
                <div><dt>Phone</dt><dd class="font-semibold text-ink">{{ $client->phone ?: '—' }}</dd></div>
                <div><dt>Company</dt><dd class="font-semibold text-ink">{{ $client->company ?: '—' }}</dd></div>
                <div><dt>GSTIN</dt><dd class="font-semibold text-ink">{{ $client->gstin ?: '—' }}</dd></div>
                <div><dt>Address</dt><dd class="font-semibold text-ink">{{ collect([$client->address_line1, $client->address_line2, $client->city, $client->stateName(), $client->postcode, $client->country])->filter()->implode(', ') ?: '—' }}</dd></div>
                @if ($client->legacy_whmcs_client_id)<div><dt>WHMCS client ID</dt><dd class="font-semibold text-ink">{{ $client->legacy_whmcs_client_id }}</dd></div>@endif
                @if ($client->legacy_password)<div><dt>Password</dt><dd class="font-semibold text-ink">Imported from WHMCS, upgrades at first login</dd></div>@endif
                <div><dt>Joined</dt><dd class="font-semibold text-ink">{{ $client->created_at->format('j M Y') }}</dd></div>
            </dl>
        </section>
        @if (auth()->user()->hasRole('admin'))
            <form method="POST" action="{{ route('admin.clients.update', $client) }}" class="card p-6" novalidate>
                @csrf @method('PUT')
                <h2 class="text-xl font-bold">Access</h2>
                <label for="c-role" class="field-label mt-4">Role</label>
                <select id="c-role" name="role" class="field py-2.5">@foreach (\App\Models\User::ROLES as $value => $label)<option value="{{ $value }}" @selected($client->role === $value)>{{ $label }}</option>@endforeach</select>
                <label for="c-status" class="field-label mt-4">Account</label>
                <select id="c-status" name="status" class="field py-2.5">@foreach (['active' => 'Active', 'inactive' => 'Inactive', 'closed' => 'Closed (cannot log in)'] as $value => $label)<option value="{{ $value }}" @selected($client->status === $value)>{{ $label }}</option>@endforeach</select>
                <button class="btn-outline mt-5">Save access</button>
            </form>
        @endif
    </aside>
</div>
@endsection
