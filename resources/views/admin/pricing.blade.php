@extends('layouts.admin', ['title' => 'Pricing & TLDs'])

@php
    $fmt = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $defaultCurrency = $currencies->firstWhere('is_default', true)?->code ?? 'INR';
@endphp

@section('admin')
<x-ui.page-header icon="tags" tone="rose" title="Pricing & TLDs" :description="'Every price on the site, the cart and invoices comes from here. Enter amounts per month (per year for yearly products) before tax. Leave a '.$currencies->where('is_default', false)->pluck('code')->implode('/').' price empty to convert it from '.$defaultCurrency.' with the exchange rate.'" />

@if ($hiddenRetired)
    <x-ui.alert variant="info" icon="archive" class="mb-4">{{ $hiddenRetired }} old {{ \Illuminate\Support\Str::plural('plan', $hiddenRetired) }} no longer sold {{ $hiddenRetired === 1 ? 'is' : 'are' }} hidden here: existing client services still renew on {{ $hiddenRetired === 1 ? 'it' : 'them' }} at their own recurring amount.</x-ui.alert>
@endif

{{-- Jump bar: stays under the top bar while scrolling the long catalogue. --}}
<nav aria-label="Jump to" class="sticky top-16 z-20 -mx-4 mb-2 border-b border-line-sky bg-cloud/90 px-4 py-2 backdrop-blur lg:-mx-8 lg:px-8">
    <ul class="flex gap-1 overflow-x-auto">
        @foreach ($groups as $key => $group)
            <li><a href="#group-{{ $key }}" class="inline-flex h-8 items-center whitespace-nowrap rounded-lg px-3 text-sm font-semibold text-ink-strong transition-colors hover:bg-paper hover:text-cobalt">{{ $groupNames[$key]['name'] ?? ucfirst($key) }}</a></li>
        @endforeach
        <li><a href="#tlds" class="inline-flex h-8 items-center whitespace-nowrap rounded-lg px-3 text-sm font-semibold text-ink-strong transition-colors hover:bg-paper hover:text-cobalt">Domains</a></li>
        <li><a href="#currencies" class="inline-flex h-8 items-center whitespace-nowrap rounded-lg px-3 text-sm font-semibold text-ink-strong transition-colors hover:bg-paper hover:text-cobalt">Exchange rates</a></li>
    </ul>
</nav>

@foreach ($groups as $key => $_)
    @php
        $perYear = ($groupNames[$key]['per'] ?? 'month') === 'year';
        $groupPlans = $plans[$key];
        $used = $groupPlans->flatMap(fn ($p) => $p->prices->map(fn ($r) => $r->billing_cycle->value))->unique()->all();
        $wanted = $perYear ? ['annually', 'biennially', 'triennially'] : ['monthly', 'annually', 'triennially'];
        $groupCycles = array_values(array_filter($cycles, fn ($c) => in_array($c->value, array_merge($used, $wanted), true)));
    @endphp
    <form method="POST" action="{{ route('admin.pricing.plans', $key) }}" id="group-{{ $key }}" class="card mt-6 scroll-mt-32 overflow-hidden" novalidate>
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-sky px-6 py-4">
            <div>
                <h2 class="font-display text-lg font-semibold text-ink">{{ $groupNames[$key]['name'] ?? ucfirst($key) }}</h2>
                <p class="text-sm">{{ $groupPlans->count() }} {{ \Illuminate\Support\Str::plural('plan', $groupPlans->count()) }} · prices per {{ $perYear ? 'year' : 'month' }}, first term / renewal</p>
            </div>
            <x-ui.button variant="primary" icon="check">Save {{ $groupNames[$key]['name'] ?? $key }}</x-ui.button>
        </div>

        <div class="grid gap-5 p-6">
            @foreach ($groupPlans as $plan)
                @php $p = "plans[{$plan->id}]"; @endphp
                <fieldset class="min-w-0 rounded-xl border border-line-sky bg-paper p-4 sm:p-5">
                    <legend class="flex items-center gap-2 px-1.5"><x-ui.badge variant="outline" class="font-mono">{{ $plan->slug }}</x-ui.badge>@unless ($plan->is_active)<x-ui.badge variant="muted">Off sale</x-ui.badge>@endunless @if ($plan->is_featured)<x-ui.badge variant="popular">Most popular</x-ui.badge>@endif</legend>
                    <div class="grid grid-cols-1 items-start gap-4 md:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)_7rem_10rem_minmax(0,1fr)_minmax(0,1fr)]">
                        <x-form.field :name="$p.'[name]'" :id="'n-'.$plan->id" label="Plan name" :value="$plan->name" required />
                        <x-form.field :name="$p.'[tagline]'" :id="'t-'.$plan->id" label="Tagline" :value="$plan->tagline" />
                        <x-form.field :name="$p.'[free_domain]'" :id="'fd-'.$plan->id" label="Free domain" :value="$plan->free_domain" placeholder="in" />
                        <div>
                            <label for="m-{{ $plan->id }}" class="mb-2 block text-sm font-semibold text-ink">Provisioning</label>
                            <select id="m-{{ $plan->id }}" name="{{ $p }}[server_module]" class="h-9.5 w-full min-w-0 cursor-pointer rounded-lg border border-input bg-paper px-2.5 text-sm text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25">
                                <option value="">Manual</option>
                                @foreach ($modules as $module => $info)<option value="{{ $module }}" @selected($plan->server_module === $module)>{{ $info['label'] }}</option>@endforeach
                            </select>
                        </div>
                        @php $panelServers = $servers[$plan->server_module] ?? collect(); @endphp
                        @if (isset(\App\Models\Server::MODULES[$plan->server_module]))
                            <div>
                                <label for="sv-{{ $plan->id }}" class="mb-2 block text-sm font-semibold text-ink">Server</label>
                                <select id="sv-{{ $plan->id }}" name="{{ $p }}[server_id]" class="h-9.5 w-full min-w-0 cursor-pointer rounded-lg border border-input bg-paper px-2.5 text-sm text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-describedby="sv-{{ $plan->id }}-hint">
                                    <option value="">Any server</option>
                                    @foreach ($panelServers as $server)<option value="{{ $server->id }}" @selected($plan->server_id === $server->id)>{{ $server->name }}{{ $server->is_active ? '' : ' (off)' }}</option>@endforeach
                                </select>
                                <p id="sv-{{ $plan->id }}-hint" class="mt-2 text-sm">@if ($panelServers->isEmpty())<a href="{{ route('admin.servers') }}" class="font-semibold text-cobalt hover:underline">Add a server</a> first.@else New accounts go here. Any = least full.@endif</p>
                            </div>
                        @else
                            <div class="hidden xl:block" aria-hidden="true"></div>
                        @endif
                        @php $known = $serverPackages[$plan->server_module] ?? []; @endphp
                        @if ($known)
                            {{-- Packages loaded from this panel's servers (Servers > Load packages). Change the panel above, save, then pick. --}}
                            @php $current = old("plans.{$plan->id}.server_package", $plan->server_package); $listed = in_array($current, array_merge(...array_values($known)), true); @endphp
                            <div>
                                <label for="pk-{{ $plan->id }}" class="mb-2 block text-sm font-semibold text-ink">Server package</label>
                                <select id="pk-{{ $plan->id }}" name="{{ $p }}[server_package]" class="h-9.5 w-full min-w-0 cursor-pointer rounded-lg border border-input bg-paper px-2.5 text-sm text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-describedby="pk-{{ $plan->id }}-hint">
                                    <option value="">Choose a package</option>
                                    @if (filled($current) && ! $listed)<option value="{{ $current }}" selected>{{ $current }} (not on a server)</option>@endif
                                    @foreach ($known as $serverName => $names)
                                        <optgroup label="{{ $serverName }}">
                                            @foreach ($names as $name)<option value="{{ $name }}" @selected($current === $name)>{{ $name }}</option>@endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                                <p id="pk-{{ $plan->id }}-hint" class="mt-2 text-sm">{{ $modules[$plan->server_module]['label'] ?? $plan->server_module }} package this plan creates.</p>
                            </div>
                        @else
                            <x-form.field :name="$p.'[server_package]'" :id="'pk-'.$plan->id" label="Server package" :value="$plan->server_package" placeholder="ah_business" hint="Hosting: WHM or DirectAdmin package (Servers > Load packages turns this into a list). VPS: panel plan id, or per panel: virtualizor=3; solusvm=KVM-2G; proxmox=9000. Titan / Google Workspace: the ResellerClub plan ID (for example 1758)" />
                        @endif
                    </div>

                    <div class="mt-4 flex flex-wrap gap-x-8 gap-y-3">
                        <label class="flex cursor-pointer items-center gap-2.5 text-sm font-semibold text-ink"><input type="checkbox" role="switch" name="{{ $p }}[is_active]" value="1" class="ui-switch" @checked($plan->is_active)> Active (on sale)</label>
                        <label class="flex cursor-pointer items-center gap-2.5 text-sm font-semibold text-ink"><input type="checkbox" role="switch" name="{{ $p }}[is_featured]" value="1" class="ui-switch" @checked($plan->is_featured)> Most popular</label>
                    </div>

                    <div class="mt-4 overflow-x-auto rounded-lg border border-line-sky">
                        <table class="ui-table min-w-[40rem]">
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
                                        <th scope="row" class="bg-transparent text-sm font-semibold text-ink">{{ $currency->code }}</th>
                                        @foreach ($groupCycles as $cycle)
                                            @php
                                                $row = $plan->prices->first(fn ($r) => $r->currency_code === $currency->code && $r->billing_cycle === $cycle);
                                                $units = $cycle->months() / ($perYear ? 12 : 1);
                                                $name = "{$p}[prices][{$currency->code}][{$cycle->value}]";
                                            @endphp
                                            <td>
                                                <div class="flex gap-1.5">
                                                    <input name="{{ $name }}[price]" value="{{ $row ? $fmt($row->price / $units) : '' }}" inputmode="decimal" class="h-8 w-24 rounded-md border border-input bg-paper px-2 text-right text-sm tabular-nums text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:text-ink-soft/60 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-label="{{ $plan->name }} {{ $currency->code }} {{ $cycle->value }} first term">
                                                    <input name="{{ $name }}[renewal]" value="{{ $row ? $fmt($row->renewal_price / $units) : '' }}" inputmode="decimal" class="h-8 w-24 rounded-md border border-input bg-paper px-2 text-right text-sm tabular-nums text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:text-ink-soft/60 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25 bg-ice/60" aria-label="{{ $plan->name }} {{ $currency->code }} {{ $cycle->value }} renewal">
                                                </div>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <details class="mt-4">
                        <summary class="inline-flex cursor-pointer items-center gap-1.5 text-sm font-semibold text-cobalt"><x-lucide name="cpu" class="size-4" />Server specs ({{ count($plan->resources ?? []) }})</summary>
                        <label for="r-{{ $plan->id }}" class="mb-2 mt-3 block text-sm font-semibold text-ink">One per line, <code>key: value</code> (cpu, ram, storage, io, iops, ep, nproc, php_workers, inodes, backups, security…)</label>
                        <textarea id="r-{{ $plan->id }}" name="{{ $p }}[resources]" rows="6" class="w-full rounded-lg border border-input bg-paper px-3 py-2 font-mono text-sm text-ink shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25">{{ collect($plan->resources ?? [])->map(fn ($v, $k) => "{$k}: {$v}")->implode("\n") }}</textarea>
                    </details>
                </fieldset>
            @endforeach
        </div>
    </form>
@endforeach

<form method="POST" action="{{ route('admin.pricing.tlds') }}" id="tlds" class="card mt-6 scroll-mt-32 overflow-hidden" novalidate>
    @csrf
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-sky px-6 py-4">
        <div>
            <h2 class="font-display text-lg font-semibold text-ink">Domain extensions</h2>
            <p class="text-sm">Per year, before tax. Transfer includes one year. Empty renew or transfer copies the register price.</p>
        </div>
        <x-ui.button variant="primary" icon="check">Save domain prices</x-ui.button>
    </div>
    <p class="px-6 pt-4 text-sm">Manual or automatic buying and the registrar of each extension are set under <a href="{{ route('admin.registrars') }}#buying" class="font-semibold text-cobalt hover:underline">Registrars: How each extension is bought</a>.</p>
    <div class="m-6 mt-4 max-h-[36rem] overflow-auto rounded-lg border border-line-sky" role="region" aria-label="Domain prices" tabindex="0">
        <table class="ui-table min-w-[56rem]" data-sticky>
            <caption class="sr-only">Domain prices</caption>
            <thead>
                <tr>
                    <th scope="col">TLD</th><th scope="col">Active</th><th scope="col">Featured</th>
                    @foreach ($currencies as $currency)<th scope="col">{{ $currency->code }} register / renew / transfer</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($tlds as $tld)
                    <tr>
                        <th scope="row" class="sticky left-0 z-[5] bg-paper text-sm font-semibold text-ink">.{{ $tld->tld }}</th>
                        <td><input type="checkbox" name="tlds[{{ $tld->id }}][is_active]" value="1" class="ui-checkbox" @checked($tld->is_active) aria-label=".{{ $tld->tld }} active"></td>
                        <td><input type="checkbox" name="tlds[{{ $tld->id }}][is_featured]" value="1" class="ui-checkbox" @checked($tld->is_featured) aria-label=".{{ $tld->tld }} featured"></td>
                        @foreach ($currencies as $currency)
                            @php $row = $tld->prices->firstWhere('currency_code', $currency->code); $n = "tlds[{$tld->id}][prices][{$currency->code}]"; @endphp
                            <td>
                                <div class="flex gap-1.5">
                                    @foreach (['register', 'renew', 'transfer'] as $action)
                                        <input name="{{ $n }}[{{ $action }}]" value="{{ $row ? $fmt($row->{$action}) : '' }}" inputmode="decimal" class="h-8 w-20 rounded-md border border-input bg-paper px-2 text-right text-sm tabular-nums text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:text-ink-soft/60 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-label=".{{ $tld->tld }} {{ $currency->code }} {{ $action }}">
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
    <form method="POST" action="{{ route('admin.pricing.tlds.add') }}" class="card min-w-0 p-6" novalidate>
        @csrf
        <h2 class="font-display text-lg font-semibold text-ink">Add an extension</h2>
        <div class="mt-4 flex flex-wrap items-end gap-3">
            <x-form.field class="w-40" name="tld" label="Extension" placeholder=".store" bag="tld" required />
            <div>
                <label for="tld-cat" class="mb-2 block text-sm font-semibold text-ink">Category</label>
                <select id="tld-cat" name="category" class="h-9.5 w-full min-w-0 cursor-pointer rounded-lg border border-input bg-paper px-2.5 text-sm text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25">
                    @foreach (['popular' => 'Popular', 'india' => 'India', 'tech' => 'Tech', 'new' => 'New'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <x-ui.button variant="outline" icon="plus">Add</x-ui.button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.pricing.currencies') }}" id="currencies" class="card min-w-0 scroll-mt-32 p-6" novalidate>
        @csrf
        <h2 class="font-display text-lg font-semibold text-ink">Exchange rates</h2>
        <p class="mt-1 text-sm">Used only where a price is left empty. 1 {{ $defaultCurrency }} equals:</p>
        <div class="mt-4 flex flex-wrap items-end gap-3">
            @foreach ($currencies->where('is_default', false) as $currency)
                <x-form.field class="w-40" :name="'rates['.$currency->code.']'" :id="'rate-'.$currency->code" :label="$currency->code" :value="rtrim(rtrim((string) $currency->exchange_rate, '0'), '.')" inputmode="decimal" required />
            @endforeach
            <x-ui.button variant="outline" icon="check">Save rates</x-ui.button>
        </div>
    </form>
</div>
@endsection
