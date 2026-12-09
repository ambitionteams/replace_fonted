@extends('layouts.admin', ['title' => 'Pricing & TLDs'])

@php
    $fmt = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $defaultCurrency = $currencies->firstWhere('is_default', true)?->code ?? 'INR';
@endphp

@section('admin')
<h1 class="text-3xl font-bold">Pricing & TLDs</h1>
<p class="mt-1 max-w-3xl">Every price on the site, the cart and invoices comes from here. Enter amounts per month (per year for yearly products) before tax.
    Leave a {{ $currencies->where('is_default', false)->pluck('code')->implode('/') }} price empty to convert it from {{ $defaultCurrency }} with the exchange rate.</p>

<nav aria-label="Jump to" class="mt-6 flex flex-wrap gap-2">
    @foreach ($groups as $key => $group)
        <a href="#group-{{ $key }}" class="btn-soft px-3 py-1.5 text-sm">{{ $groupNames[$key]['name'] ?? ucfirst($key) }}</a>
    @endforeach
    <a href="#tlds" class="btn-soft px-3 py-1.5 text-sm">Domains</a>
    <a href="#currencies" class="btn-soft px-3 py-1.5 text-sm">Exchange rates</a>
</nav>

@foreach ($groups as $key => $_)
    @php
        $perYear = ($groupNames[$key]['per'] ?? 'month') === 'year';
        $groupPlans = $plans[$key];
        $used = $groupPlans->flatMap(fn ($p) => $p->prices->map(fn ($r) => $r->billing_cycle->value))->unique()->all();
        $wanted = $perYear ? ['annually', 'biennially', 'triennially'] : ['monthly', 'annually', 'triennially'];
        $groupCycles = array_values(array_filter($cycles, fn ($c) => in_array($c->value, array_merge($used, $wanted), true)));
    @endphp
    <form method="POST" action="{{ route('admin.pricing.plans', $key) }}" id="group-{{ $key }}" class="card mt-8 scroll-mt-28 p-6" novalidate>
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-2xl font-bold">{{ $groupNames[$key]['name'] ?? ucfirst($key) }}</h2>
            <button class="btn-primary">Save {{ $groupNames[$key]['name'] ?? $key }}</button>
        </div>

        <div class="mt-4 space-y-6">
            @foreach ($groupPlans as $plan)
                @php $p = "plans[{$plan->id}]"; @endphp
                <fieldset class="rounded-xl border border-line-sky p-4 sm:p-5">
                    <legend class="px-1 font-mono text-sm text-ink-soft">{{ $plan->slug }}</legend>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_8rem_10rem_minmax(0,1fr)]">
                        <x-form.field :name="$p.'[name]'" :id="'n-'.$plan->id" label="Plan name" :value="$plan->name" required />
                        <x-form.field :name="$p.'[tagline]'" :id="'t-'.$plan->id" label="Tagline" :value="$plan->tagline" />
                        <x-form.field :name="$p.'[free_domain]'" :id="'fd-'.$plan->id" label="Free domain" :value="$plan->free_domain" placeholder="in" />
                        <div>
                            <label for="m-{{ $plan->id }}" class="field-label">Provisioning</label>
                            <select id="m-{{ $plan->id }}" name="{{ $p }}[server_module]" class="field py-2.5">
                                <option value="">Manual</option>
                                @foreach ($modules as $module => $info)<option value="{{ $module }}" @selected($plan->server_module === $module)>{{ $info['label'] }}</option>@endforeach
                            </select>
                        </div>
                        @php $known = $serverPackages[$plan->server_module] ?? []; @endphp
                        @if ($known)
                            {{-- Packages loaded from this panel's servers (Servers > Load packages). Change the panel above, save, then pick. --}}
                            @php $current = old("plans.{$plan->id}.server_package", $plan->server_package); $listed = in_array($current, array_merge(...array_values($known)), true); @endphp
                            <div>
                                <label for="pk-{{ $plan->id }}" class="field-label">Server package</label>
                                <select id="pk-{{ $plan->id }}" name="{{ $p }}[server_package]" class="field py-2.5" aria-describedby="pk-{{ $plan->id }}-hint">
                                    <option value="">Choose a package</option>
                                    @if (filled($current) && ! $listed)<option value="{{ $current }}" selected>{{ $current }} (not on a server)</option>@endif
                                    @foreach ($known as $serverName => $names)
                                        <optgroup label="{{ $serverName }}">
                                            @foreach ($names as $name)<option value="{{ $name }}" @selected($current === $name)>{{ $name }}</option>@endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                                <p id="pk-{{ $plan->id }}-hint" class="field-hint">{{ $modules[$plan->server_module]['label'] ?? $plan->server_module }} package this plan creates.</p>
                            </div>
                        @else
                            <x-form.field :name="$p.'[server_package]'" :id="'pk-'.$plan->id" label="Server package" :value="$plan->server_package" placeholder="ah_business" hint="Hosting: WHM or DirectAdmin package (Servers > Load packages turns this into a list). VPS: panel plan id, or per panel: virtualizor=3; solusvm=KVM-2G; proxmox=9000" />
                        @endif
                    </div>

                    <div class="mt-4 flex flex-wrap gap-6 text-sm">
                        <label class="flex items-center gap-2"><input type="checkbox" name="{{ $p }}[is_active]" value="1" class="size-4 accent-cobalt" @checked($plan->is_active)> Active (on sale)</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="{{ $p }}[is_featured]" value="1" class="size-4 accent-cobalt" @checked($plan->is_featured)> Most popular</label>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        <table class="data-table w-full min-w-[40rem]">
                            <caption class="sr-only">{{ $plan->name }} prices per {{ $perYear ? 'year' : 'month' }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Currency</th>
                                    @foreach ($groupCycles as $cycle)<th scope="col">{{ ucfirst($cycle->value) }} <span class="font-normal">first / renewal, per {{ $perYear ? 'yr' : 'mo' }}</span></th>@endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($currencies as $currency)
                                    <tr>
                                        <th scope="row" class="font-semibold text-ink">{{ $currency->code }}</th>
                                        @foreach ($groupCycles as $cycle)
                                            @php
                                                $row = $plan->prices->first(fn ($r) => $r->currency_code === $currency->code && $r->billing_cycle === $cycle);
                                                $units = $cycle->months() / ($perYear ? 12 : 1);
                                                $name = "{$p}[prices][{$currency->code}][{$cycle->value}]";
                                            @endphp
                                            <td>
                                                <div class="flex gap-1.5">
                                                    <input name="{{ $name }}[price]" value="{{ $row ? $fmt($row->price / $units) : '' }}" inputmode="decimal" class="field w-24 px-2 py-1.5 text-sm" aria-label="{{ $plan->name }} {{ $currency->code }} {{ $cycle->value }} first term">
                                                    <input name="{{ $name }}[renewal]" value="{{ $row ? $fmt($row->renewal_price / $units) : '' }}" inputmode="decimal" class="field w-24 px-2 py-1.5 text-sm" aria-label="{{ $plan->name }} {{ $currency->code }} {{ $cycle->value }} renewal">
                                                </div>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <details class="mt-4">
                        <summary class="cursor-pointer text-sm font-semibold text-cobalt">Server specs ({{ count($plan->resources ?? []) }})</summary>
                        <label for="r-{{ $plan->id }}" class="field-label mt-3">One per line, <code>key: value</code> (cpu, ram, storage, io, iops, ep, nproc, php_workers, inodes, backups, security…)</label>
                        <textarea id="r-{{ $plan->id }}" name="{{ $p }}[resources]" rows="6" class="field font-mono text-sm">{{ collect($plan->resources ?? [])->map(fn ($v, $k) => "{$k}: {$v}")->implode("\n") }}</textarea>
                    </details>
                </fieldset>
            @endforeach
        </div>
    </form>
@endforeach

<form method="POST" action="{{ route('admin.pricing.tlds') }}" id="tlds" class="card mt-8 scroll-mt-28 p-6" novalidate>
    @csrf
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-2xl font-bold">Domain extensions</h2>
        <button class="btn-primary">Save domain prices</button>
    </div>
    <p class="mt-1 text-sm">Per year, before tax. Transfer includes one year. Empty renew or transfer copies the register price.</p>
    <p class="mt-1 text-sm"><strong>Auto-purchase:</strong> when on, a paid registration or renewal of that extension is placed straight away through the registrar API (charged to your registrar account) and goes live without staff. Transfers always wait for staff. If the registrar refuses, the order waits in Domains for staff as usual.</p>
    <div class="mt-4 overflow-x-auto">
        <table class="data-table w-full min-w-[56rem]">
            <caption class="sr-only">Domain prices</caption>
            <thead>
                <tr>
                    <th scope="col">TLD</th><th scope="col">Active</th><th scope="col">Featured</th><th scope="col"><abbr title="Register and renew through the registrar API as soon as it is paid" class="no-underline">Auto-purchase</abbr></th>
                    @foreach ($currencies as $currency)<th scope="col">{{ $currency->code }} register / renew / transfer</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($tlds as $tld)
                    <tr>
                        <th scope="row" class="font-semibold text-ink">.{{ $tld->tld }}</th>
                        <td><input type="checkbox" name="tlds[{{ $tld->id }}][is_active]" value="1" class="size-4 accent-cobalt" @checked($tld->is_active) aria-label=".{{ $tld->tld }} active"></td>
                        <td><input type="checkbox" name="tlds[{{ $tld->id }}][is_featured]" value="1" class="size-4 accent-cobalt" @checked($tld->is_featured) aria-label=".{{ $tld->tld }} featured"></td>
                        <td><input type="checkbox" name="tlds[{{ $tld->id }}][auto_purchase]" value="1" class="size-4 accent-cobalt" @checked($tld->auto_purchase) aria-label=".{{ $tld->tld }} auto-purchase through the registrar API"></td>
                        @foreach ($currencies as $currency)
                            @php $row = $tld->prices->firstWhere('currency_code', $currency->code); $n = "tlds[{$tld->id}][prices][{$currency->code}]"; @endphp
                            <td>
                                <div class="flex gap-1.5">
                                    @foreach (['register', 'renew', 'transfer'] as $action)
                                        <input name="{{ $n }}[{{ $action }}]" value="{{ $row ? $fmt($row->{$action}) : '' }}" inputmode="decimal" class="field w-20 px-2 py-1.5 text-sm" aria-label=".{{ $tld->tld }} {{ $currency->code }} {{ $action }}">
                                    @endforeach
                                </div>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</form>

<div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
    <form method="POST" action="{{ route('admin.pricing.tlds.add') }}" class="card p-6" novalidate>
        @csrf
        <h2 class="text-xl font-bold">Add an extension</h2>
        <div class="mt-4 flex flex-wrap items-end gap-3">
            <x-form.field class="w-40" name="tld" label="Extension" placeholder=".store" bag="tld" required />
            <div>
                <label for="tld-cat" class="field-label">Category</label>
                <select id="tld-cat" name="category" class="field py-2.5">
                    @foreach (['popular' => 'Popular', 'india' => 'India', 'tech' => 'Tech', 'new' => 'New'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <button class="btn-outline">Add</button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.pricing.currencies') }}" id="currencies" class="card scroll-mt-28 p-6" novalidate>
        @csrf
        <h2 class="text-xl font-bold">Exchange rates</h2>
        <p class="mt-1 text-sm">Used only where a price is left empty. 1 {{ $defaultCurrency }} equals:</p>
        <div class="mt-4 flex flex-wrap items-end gap-3">
            @foreach ($currencies->where('is_default', false) as $currency)
                <x-form.field class="w-40" :name="'rates['.$currency->code.']'" :id="'rate-'.$currency->code" :label="$currency->code" :value="rtrim(rtrim((string) $currency->exchange_rate, '0'), '.')" inputmode="decimal" required />
            @endforeach
            <button class="btn-outline">Save rates</button>
        </div>
    </form>
</div>
@endsection
