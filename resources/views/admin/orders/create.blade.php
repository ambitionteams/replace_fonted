@extends('layouts.admin', ['title' => 'Add new order'])

@php
    use App\Enums\BillingCycle;
    $cycles = collect(BillingCycle::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()]);
    $productRows = 3;
    $domainRows = 3;
    $err = fn (string $key) => $errors->first($key);
@endphp

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.orders') }}" class="font-semibold text-cobalt hover:underline">Orders</a> <span aria-hidden="true">/</span> Add new order</nav>
<h1 class="mt-3 text-3xl font-bold">Add new order</h1>
<p class="mt-1 max-w-3xl">Place an order for a client, like WHMCS "Add New Order". Prices, promo codes and GST are worked out exactly as at checkout; the currency follows the client's billing country.</p>

<section class="card mt-6 p-6" aria-labelledby="h-client">
    <h2 id="h-client" class="text-xl font-bold">1. Client</h2>
    @if ($client)
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius-control)] border border-line-sky bg-cloud px-4 py-3">
            <p class="min-w-0"><span class="font-semibold text-ink">{{ $client->name }}</span> · #{{ $client->id }} · <span class="break-all">{{ $client->email }}</span>{{ $client->company ? ' · '.$client->company : '' }}
                <span class="block text-sm">Billed in {{ $currency }}{{ $client->country ? ' ('.$client->country.')' : '' }} · wallet <x-money :amount="$client->wallet_balance ?? 0" :currency="$client->wallet_currency ?? $currency" /></span></p>
            <a href="{{ route('admin.orders.create') }}" class="btn-outline px-3 py-1.5 text-sm">Change client</a>
        </div>
    @else
        <form method="GET" action="{{ route('admin.orders.create') }}" class="mt-4 flex flex-wrap items-end gap-3" role="search">
            <div class="min-w-0 flex-1 sm:max-w-md">
                <label for="find" class="field-label">Find a client</label>
                <input id="find" name="find" type="search" value="{{ $find }}" class="field py-2.5" placeholder="Name, email, client ID{{ $hasPin ? ' or support PIN' : '' }}" autofocus>
            </div>
            <button class="btn-outline"><x-lucide name="search" class="size-4" />Search</button>
        </form>
        @if ($find !== '')
            <ul class="mt-4 divide-y divide-line-sky rounded-[var(--radius-control)] border border-line-sky" aria-label="Matching clients">
                @forelse ($matches as $m)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <span class="min-w-0"><span class="font-semibold text-ink">{{ $m->name }}</span> · #{{ $m->id }} · <span class="break-all">{{ $m->email }}</span>{{ $m->company ? ' · '.$m->company : '' }}</span>
                        <a href="{{ route('admin.orders.create', ['client' => $m->id]) }}" class="btn-soft px-3 py-1.5 text-sm">Order for this client</a>
                    </li>
                @empty
                    <li class="px-4 py-3">No client matches "{{ $find }}".</li>
                @endforelse
            </ul>
        @endif
    @endif
</section>

@if ($client)
<form method="POST" action="{{ route('admin.orders.store') }}" class="mt-6 space-y-6" novalidate>
    @csrf
    <input type="hidden" name="user_id" value="{{ $client->id }}">
    @if ($errors->any())
        <div class="rounded-[var(--radius-control)] border border-danger/30 bg-danger-tint px-4 py-3 text-sm font-medium text-danger" role="alert">
            <p>Please check the order:</p>
            <ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <section class="card p-6" aria-labelledby="h-products">
        <h2 id="h-products" class="text-xl font-bold">2. Hosting, VPS and other plans</h2>
        <p class="mt-1 text-sm">Leave a row empty to skip it. The override replaces the first payment for that line (setup included); the renewal stays at the catalogue price and is audited with the original price.</p>
        @for ($i = 0; $i < $productRows; $i++)
            <fieldset class="mt-4 grid grid-cols-1 gap-3 border-t border-line-sky pt-4 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1.5fr)_minmax(0,1fr)]">
                <legend class="sr-only">Plan {{ $i + 1 }}</legend>
                <div>
                    <label for="p{{ $i }}-slug" class="field-label">Plan {{ $i + 1 }}</label>
                    <select id="p{{ $i }}-slug" name="products[{{ $i }}][slug]" class="field py-2.5" @if ($err("products.$i.slug")) aria-invalid="true" @endif>
                        <option value="">No plan</option>
                        @foreach ($groups as $group)
                            <optgroup label="{{ $group['name'] }}">
                                @foreach ($group['plans'] as $plan)<option value="{{ $plan['slug'] }}" @selected(old("products.$i.slug") === $plan['slug'])>{{ $plan['name'] }}</option>@endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @if ($err("products.$i.slug"))<p class="field-error">{{ $err("products.$i.slug") }}</p>@endif
                </div>
                <div>
                    <label for="p{{ $i }}-cycle" class="field-label">Billing cycle</label>
                    <select id="p{{ $i }}-cycle" name="products[{{ $i }}][cycle]" class="field py-2.5" @if ($err("products.$i.cycle")) aria-invalid="true" @endif>
                        <option value="">Plan default</option>
                        @foreach ($cycles as $value => $label)<option value="{{ $value }}" @selected(old("products.$i.cycle") === $value)>{{ $label }}</option>@endforeach
                    </select>
                    @if ($err("products.$i.cycle"))<p class="field-error">{{ $err("products.$i.cycle") }}</p>@endif
                </div>
                <x-form.field name="products[{{ $i }}][domain]" id="p{{ $i }}-domain" label="Domain / hostname" placeholder="clientsite.in" />
                <x-form.field name="products[{{ $i }}][override]" id="p{{ $i }}-override" label="Price override ({{ $currency }})" type="number" step="0.01" min="0" inputmode="decimal" hint="Optional" />
            </fieldset>
        @endfor
    </section>

    <section class="card p-6" aria-labelledby="h-domains">
        <h2 id="h-domains" class="text-xl font-bold">3. Domains</h2>
        <p class="mt-1 text-sm">Register a new name, transfer one in (EPP code needed, stored encrypted and never shown again) or renew one of the client's domains. Buying at the registrar stays with the domain team unless the TLD has auto-purchase on.</p>
        @for ($i = 0; $i < $domainRows; $i++)
            <fieldset class="mt-4 grid grid-cols-1 gap-3 border-t border-line-sky pt-4 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)_minmax(0,1.6fr)_6rem_minmax(0,1.2fr)_minmax(0,1fr)]">
                <legend class="sr-only">Domain {{ $i + 1 }}</legend>
                <div>
                    <label for="d{{ $i }}-action" class="field-label">Domain {{ $i + 1 }}</label>
                    <select id="d{{ $i }}-action" name="domains[{{ $i }}][action]" class="field py-2.5">
                        <option value="">None</option>
                        @foreach (['register' => 'Register', 'transfer' => 'Transfer in', 'renew' => 'Renew existing'] as $value => $label)<option value="{{ $value }}" @selected(old("domains.$i.action") === $value)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <x-form.field name="domains[{{ $i }}][name]" id="d{{ $i }}-name" label="New domain name" placeholder="example.in" hint="Register / transfer" />
                <div>
                    <label for="d{{ $i }}-domain" class="field-label">Client's domain</label>
                    <select id="d{{ $i }}-domain" name="domains[{{ $i }}][domain_id]" class="field py-2.5" @if ($err("domains.$i.domain_id")) aria-invalid="true" @endif>
                        <option value="">Renew only</option>
                        @foreach ($clientDomains as $d)<option value="{{ $d->id }}" @selected((string) old("domains.$i.domain_id") === (string) $d->id)>{{ $d->name }}{{ $d->expires_at ? ' (expires '.$d->expires_at->format('j M Y').')' : '' }}</option>@endforeach
                    </select>
                    @if ($err("domains.$i.domain_id"))<p class="field-error">{{ $err("domains.$i.domain_id") }}</p>@endif
                </div>
                <x-form.field name="domains[{{ $i }}][years]" id="d{{ $i }}-years" label="Years" type="number" min="1" max="10" value="1" />
                <x-form.field name="domains[{{ $i }}][epp]" id="d{{ $i }}-epp" label="EPP code" type="password" autocomplete="off" hint="Transfers only" />
                <x-form.field name="domains[{{ $i }}][override]" id="d{{ $i }}-override" label="Price override ({{ $currency }})" type="number" step="0.01" min="0" inputmode="decimal" hint="Optional" />
            </fieldset>
        @endfor
    </section>

    <section class="card p-6" aria-labelledby="h-payment">
        <h2 id="h-payment" class="text-xl font-bold">4. Promo code and payment</h2>
        <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <x-form.field name="promo_code" label="Promo code" hint="Optional, checked like at checkout" />
            @if (count($currencies) > 1 && ! $client->isIndian())
                <div>
                    <label for="f-currency" class="field-label">Currency</label>
                    <select id="f-currency" name="currency" class="field py-2.5">
                        @foreach ($currencies as $code)<option value="{{ $code }}" @selected(old('currency', $currency) === $code)>{{ $code }}</option>@endforeach
                    </select>
                    <p class="field-hint">Indian clients are always billed in INR.</p>
                </div>
            @endif
        </div>

        <fieldset class="mt-5">
            <legend class="field-label">Payment</legend>
            <div class="mt-2 space-y-2">
                <label class="flex items-start gap-2"><input type="radio" name="payment" value="invoice" class="mt-1 size-4 accent-cobalt" @checked(old('payment', 'invoice') === 'invoice')> <span><span class="font-semibold text-ink">Generate invoice</span> · the client pays online or from their wallet</span></label>
                <label class="flex items-start gap-2"><input type="radio" name="payment" value="wallet" class="mt-1 size-4 accent-cobalt" @checked(old('payment') === 'wallet')> <span><span class="font-semibold text-ink">Pay from the client's wallet</span> · full amount incl. tax, same currency only</span></label>
                @if ($canMarkPaid)
                    <label class="flex items-start gap-2"><input type="radio" name="payment" value="paid" class="mt-1 size-4 accent-cobalt" @checked(old('payment') === 'paid')> <span><span class="font-semibold text-ink">Mark as paid</span> · payment already received by the sales team (transaction ID required)</span></label>
                @endif
            </div>
            @error('payment')<p class="field-error">{{ $message }}</p>@enderror
        </fieldset>
        @if ($canMarkPaid)
            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <div>
                    <label for="f-method" class="field-label">Payment method (mark as paid)</label>
                    <select id="f-method" name="method" class="field py-2.5">@foreach (['bank' => 'Bank transfer (NEFT/RTGS/IMPS)', 'upi' => 'UPI (direct)', 'cheque' => 'Cheque', 'cash' => 'Cash'] as $v => $l)<option value="{{ $v }}" @selected(old('method') === $v)>{{ $l }}</option>@endforeach</select>
                </div>
                <x-form.field name="reference" label="Transaction ID (UTR / cheque no.)" hint="Required for Mark as paid" />
            </div>
        @endif

        <div class="mt-5 space-y-2">
            <input type="hidden" name="send_email" value="0">
            <label class="flex items-center gap-2"><input type="checkbox" name="send_email" value="1" class="size-4 accent-cobalt" @checked(old('send_email', '1') === '1')> Send the order confirmation email to the client</label>
            <input type="hidden" name="run_automation" value="0">
            <label class="flex items-center gap-2"><input type="checkbox" name="run_automation" value="1" class="size-4 accent-cobalt" @checked(old('run_automation', '1') === '1')> Accept the order and run the automation now (when paid)</label>
        </div>
    </section>

    <div class="flex flex-wrap gap-3">
        <button class="btn-primary"><x-lucide name="shopping-cart" class="size-4" />Place order</button>
        <a href="{{ route('admin.orders') }}" class="btn-outline">Cancel</a>
    </div>
</form>
@endif
@endsection
