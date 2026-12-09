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
                        <tr><td><a href="{{ route('admin.services.show', $service) }}" class="font-semibold text-cobalt hover:underline">{{ $service->name() }}</a></td><td class="break-all">{{ $service->domain }}</td><td>{{ $service->next_due_at?->format('j M Y') }}</td><td><x-status :status="$service->status" /></td></tr>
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
                <div><dt>Account type</dt><dd class="font-semibold text-ink">{{ \App\Models\User::ACCOUNT_TYPES[$client->account_type] ?? 'Personal' }}</dd></div>
                <div><dt>Company</dt><dd class="font-semibold text-ink">{{ $client->company ?: '—' }}</dd></div>
                <div><dt>GSTIN</dt><dd class="font-semibold text-ink">{{ $client->gstin ?: '—' }}</dd></div>
                @if ($client->tax_id)<div><dt>Tax ID</dt><dd class="font-semibold text-ink">{{ $client->tax_id }}</dd></div>@endif
                <div><dt>Email verified</dt><dd class="font-semibold text-ink">{{ $client->email_verified_at?->format('j M Y') ?? 'Not yet' }}</dd></div>
                <div><dt>Address</dt><dd class="font-semibold text-ink">{{ collect([$client->address_line1, $client->address_line2, $client->city, $client->stateName(), $client->postcode, $client->country])->filter()->implode(', ') ?: '—' }}</dd></div>
                @if ($client->legacy_whmcs_client_id)<div><dt>WHMCS client ID</dt><dd class="font-semibold text-ink">{{ $client->legacy_whmcs_client_id }}</dd></div>@endif
                @if ($client->legacy_password)<div><dt>Password</dt><dd class="font-semibold text-ink">Imported from WHMCS, upgrades at first login</dd></div>@endif
                <div><dt>Joined</dt><dd class="font-semibold text-ink">{{ $client->created_at->format('j M Y') }}</dd></div>
            </dl>
        </section>
        <section id="wallet" class="card scroll-mt-24 p-6" aria-labelledby="h-wallet">
            <h2 id="h-wallet" class="flex items-center gap-2 text-xl font-bold"><x-lucide name="wallet" class="size-5 text-cobalt" />Wallet</h2>
            <p class="price mt-3 font-display text-3xl font-bold text-ink"><x-money :amount="$client->wallet_balance" :currency="$walletCurrency" /></p>
            @if ($walletLines->isNotEmpty())
                <ul class="mt-3 divide-y divide-line-sky text-sm">
                    @foreach ($walletLines as $t)
                        <li class="flex items-start justify-between gap-3 py-2">
                            <span class="min-w-0"><span class="block font-semibold text-ink">{{ $t->label() }}</span><span class="block break-all">{{ $t->reference ?: $t->note }}</span><span class="block">{{ $t->created_at->format('j M Y') }}</span></span>
                            <span @class(['shrink-0 font-semibold', 'text-emerald-strong' => $t->type === 'credit', 'text-ink' => $t->type === 'debit'])>{{ $t->type === 'credit' ? '+' : '−' }}<x-money :amount="$t->amount" :currency="$t->currency" /></span>
                        </li>
                    @endforeach
                </ul>
                <a href="{{ route('admin.wallet', ['q' => $client->email]) }}" class="mt-2 inline-block text-sm font-semibold text-cobalt hover:underline">All wallet activity</a>
            @endif
            @if (auth()->user()->hasPermission('wallet.topup'))
                <form method="POST" action="{{ route('admin.clients.wallet', $client) }}" class="mt-5 border-t border-line-sky pt-5" novalidate>
                    @csrf
                    <fieldset>
                        <legend class="field-label">Action</legend>
                        <div class="mt-1 grid grid-cols-1 gap-2">
                            @foreach (['topup' => 'Add funds (payment received)', 'credit' => 'Credit adjustment', 'debit' => 'Deduct from wallet'] as $value => $label)
                                <label class="flex items-center gap-2 text-sm text-ink"><input type="radio" name="action" value="{{ $value }}" class="size-4 accent-cobalt" @checked(old('action', 'topup') === $value)>{{ $label }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    @error('action')<p class="field-error">{{ $message }}</p>@enderror
                    <div class="mt-4 grid grid-cols-[minmax(0,1fr)_6rem] gap-3">
                        <div><label for="w-amount" class="field-label">Amount</label><input id="w-amount" name="amount" type="number" step="0.01" min="0.01" inputmode="decimal" value="{{ old('amount') }}" class="field py-2.5" required></div>
                        <div><label for="w-currency" class="field-label">Currency</label><select id="w-currency" name="currency" class="field py-2.5">@foreach (array_keys(app(\App\Services\Pricing\PricingService::class)->currencies()) as $c)<option @selected(old('currency', $walletCurrency) === $c)>{{ $c }}</option>@endforeach</select></div>
                    </div>
                    @error('amount')<p class="field-error">{{ $message }}</p>@enderror
                    <label for="w-method" class="field-label mt-4">Paid by</label>
                    <select id="w-method" name="method" class="field py-2.5"><option value="">Choose</option>@foreach (\App\Models\WalletTransaction::METHODS as $value => $label)<option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>@endforeach</select>
                    @error('method')<p class="field-error">{{ $message }}</p>@enderror
                    <label for="w-ref" class="field-label mt-4">Transaction ID <span class="font-normal">(required to add funds)</span></label>
                    <input id="w-ref" name="reference" value="{{ old('reference') }}" maxlength="120" class="field py-2.5 font-mono" autocomplete="off" placeholder="UTR / UPI ref. no.">
                    @error('reference')<p class="field-error">{{ $message }}</p>@enderror
                    <label for="w-note" class="field-label mt-4">Note <span class="font-normal">(required for adjustments)</span></label>
                    <input id="w-note" name="note" value="{{ old('note') }}" maxlength="255" class="field py-2.5">
                    @error('note')<p class="field-error">{{ $message }}</p>@enderror
                    <p class="mt-3 text-sm">No GST on wallet funds: GST is charged on the invoice the wallet pays.</p>
                    <button class="btn-primary mt-4 w-full">Save to wallet</button>
                </form>
            @endif
        </section>
        @if (auth()->user()->hasPermission('clients.edit'))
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
