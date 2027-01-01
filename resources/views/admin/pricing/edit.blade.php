@extends('layouts.admin', ['title' => $plan->name.' · Products'])

@php
    $fmt = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $canEdit = auth()->user()->can('pricing.manage');
    $canServers = auth()->user()->can('servers.manage');
    $defaultCode = $currencies->firstWhere('is_default', true)?->code ?? 'INR';
    $unit = $perYear ? 'year' : 'month';
    $siteUrl = app(\App\Services\Pricing\PricingService::class)->groupUrl($plan->group);

    // Set-up: old() first so a failed save keeps what was picked.
    $module = old('server_module', $plan->server_module);
    $setup = old('setup', $plan->server_module ? 'auto' : 'manual');
    $serverId = (int) old('server_id', $plan->server_id);
    $package = old('server_package', $plan->server_package);
    $panelModules = array_intersect_key($modules, \App\Models\Server::MODULES);
    $isPanel = $kind === 'hosting' || isset($panelModules[$module]);
    // Package names per server, for the package list that follows the chosen server (resources/js/ui.js initPlanSetup).
    $packagesByServer = $servers->mapWithKeys(fn ($s) => [$s->id => ['module' => $s->module, 'packages' => array_values($s->packages ?? [])]]);
    $moduleNow = $module ?: array_key_first($modules);
    $listFor = function ($moduleKey, $sid) use ($servers) {
        $pool = $sid ? $servers->where('id', $sid) : $servers->where('module', $moduleKey);

        return $pool->flatMap(fn ($s) => $s->packages ?? [])->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    };
    $packageList = $listFor($moduleNow, $serverId);
@endphp

@section('admin')
<x-ui.page-header icon="package" tone="rose" :title="$plan->name" :breadcrumb="[['Products & pricing', route('admin.pricing')], [$group['name'], route('admin.pricing').'#group-'.$plan->group], [$plan->name]]"
    :description="$group['name'].' · '.$plan->slug">
    <x-slot:actions>
        @if ($siteUrl)<x-ui.button variant="outline" icon="external-link" :href="$siteUrl" target="_blank" rel="noopener">See on website</x-ui.button>@endif
    </x-slot:actions>
</x-ui.page-header>

@include('admin.pricing.nav')

@if ($siblings->count() > 1)
    <nav aria-label="Other plans in {{ $group['name'] }}" class="mb-5">
        <ul class="flex flex-wrap gap-1.5">
            @foreach ($siblings as $sibling)
                <li><a href="{{ route('admin.pricing.plan', $sibling) }}" @if ($sibling->is($plan)) aria-current="page" @endif
                       @class(['inline-flex h-8 items-center rounded-full px-3 text-sm font-semibold ring-1 ring-inset transition-colors',
                               'bg-cobalt text-paper ring-cobalt' => $sibling->is($plan),
                               'bg-paper text-ink-strong ring-line-sky hover:text-cobalt hover:ring-cobalt/40' => ! $sibling->is($plan)])>{{ $sibling->name }}</a></li>
            @endforeach
        </ul>
    </nav>
@endif

@if ($errors->any())
    <x-ui.alert variant="destructive" icon="circle-alert" title="Please check the plan" class="mb-4">{{ $errors->first() }}</x-ui.alert>
@endif

{{-- Package lists are reloaded from a server with a separate form (Servers > Load packages), so it is outside the plan form. --}}
@foreach ($servers as $server)
    <form id="load-pkgs-{{ $server->id }}" method="POST" action="{{ route('admin.servers.packages', $server) }}" class="hidden">@csrf</form>
@endforeach

<form method="POST" action="{{ route('admin.pricing.plan.update', $plan) }}" novalidate data-plan-setup data-packages='@json($packagesByServer)'>
    @csrf @method('PUT')
    <fieldset @disabled(! $canEdit) class="min-w-0">
    <x-ui.tabs id="plan" hash label="Plan sections" :tabs="['details' => ['Details', 'file-text'], 'pricing' => ['Pricing', 'indian-rupee'], 'setup' => ['Set-up', 'server-cog'], 'specs' => ['Specs', 'cpu']]">

        <x-ui.tabs.panel name="details">
            <x-ui.card :padding="false">
                <x-ui.card.header border>
                    <x-ui.card.title>Details</x-ui.card.title>
                    <x-ui.card.description>What the plan is called on the website, the cart and invoices.</x-ui.card.description>
                </x-ui.card.header>
                <div class="grid gap-5 p-6 md:grid-cols-2">
                    <x-form.field name="name" id="p-name" label="Plan name" :value="$plan->name" required />
                    <x-form.field name="free_domain" id="p-free" label="Free domain with this plan" :value="$plan->free_domain" placeholder=".in" hint="An extension such as .in or .com, given with 12 months only. Empty = no free domain. Never for WordPress plans." />
                    <x-form.field class="md:col-span-2" name="tagline" id="p-tagline" label="Tagline" :value="$plan->tagline" hint="One short line under the plan name." />
                    <div class="flex flex-wrap gap-x-8 gap-y-3 md:col-span-2">
                        <label class="flex cursor-pointer items-center gap-2.5 text-sm font-semibold text-ink"><input type="checkbox" role="switch" name="is_active" value="1" class="ui-switch" @checked(old('is_active', $plan->is_active))> On sale (shown and can be ordered)</label>
                        <label class="flex cursor-pointer items-center gap-2.5 text-sm font-semibold text-ink"><input type="checkbox" role="switch" name="is_featured" value="1" class="ui-switch" @checked(old('is_featured', $plan->is_featured))> Most popular badge</label>
                    </div>
                </div>
            </x-ui.card>
        </x-ui.tabs.panel>

        <x-ui.tabs.panel name="pricing">
            <x-ui.card :padding="false">
                <x-ui.card.header border>
                    <x-ui.card.title>Pricing</x-ui.card.title>
                    <x-ui.card.description>Per {{ $unit }}, before tax. First = the first term, Renewal = every later term (empty renewal = same as first). Type only {{ $defaultCode }}: the grey {{ $currencies->where('is_default', false)->pluck('code')->implode(' / ') }} figures fill in by themselves with the <a href="{{ route('admin.pricing.domains') }}#currencies" class="font-semibold text-cobalt hover:underline">exchange rate</a> (type in a grey box only to fix a different price). {{ $autoCycles ? 'Only the monthly price is typed: longer terms cost the monthly price x months.' : 'Leave a whole cycle empty not to sell it.' }}</x-ui.card.description>
                    @if ($currencies->count() > 1)<div class="mt-3"><x-ui.button type="button" size="sm" variant="outline" icon="refresh-cw" data-auto-clear>Make all {{ $currencies->where('is_default', false)->pluck('code')->implode(' / ') }} automatic</x-ui.button></div>@endif
                </x-ui.card.header>
                <div class="overflow-x-auto p-6">
                    <table class="ui-table min-w-[36rem]">
                        <caption class="sr-only">{{ $plan->name }} prices per {{ $unit }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">Billing cycle</th>
                                @foreach ($currencies as $currency)<th scope="col">{{ $currency->code }} <span class="font-normal">first / renewal</span></th>@endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($cycles as $cycle)
                                @php $units = $cycle->months() / ($perYear ? 12 : 1); @endphp
                                <tr>
                                    <th scope="row" class="bg-transparent text-sm font-semibold text-ink">{{ ucfirst($cycle->value) }}<span class="block text-xs font-normal text-ink-soft">billed every {{ $cycle->label() }}</span></th>
                                                                        @foreach ($currencies as $currency)
                                        @php
                                            $row = $plan->prices->first(fn ($r) => $r->currency_code === $currency->code && $r->billing_cycle === $cycle);
                                            $name = "prices[{$currency->code}][{$cycle->value}]";
                                        @endphp
                                        <td>
                                            <div class="flex gap-1.5">
                                                @php $main = "price-{$defaultCode}-{$cycle->value}"; @endphp
                                                @if ($currency->is_default)
                                                    <input id="{{ $main }}-price" name="{{ $name }}[price]" value="{{ old("prices.{$currency->code}.{$cycle->value}.price", $row ? $fmt($row->price / $units) : '') }}" inputmode="decimal" placeholder="—" class="h-9 w-24 rounded-md border border-input bg-paper px-2 text-right text-sm tabular-nums text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:text-ink-soft/60 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-label="{{ $cycle->value }} {{ $currency->code }} first term per {{ $unit }}">
                                                    <input id="{{ $main }}-renewal" name="{{ $name }}[renewal]" value="{{ old("prices.{$currency->code}.{$cycle->value}.renewal", $row ? $fmt($row->renewal_price / $units) : '') }}" inputmode="decimal" placeholder="same" class="h-9 w-24 rounded-md border border-input bg-paper px-2 text-right text-sm tabular-nums text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:text-ink-soft/60 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-label="{{ $cycle->value }} {{ $currency->code }} renewal per {{ $unit }}">
                                                @else
                                                    <input name="{{ $name }}[price]" value="{{ old("prices.{$currency->code}.{$cycle->value}.price", $row ? $fmt($row->price / $units) : '') }}" inputmode="decimal" data-auto-from="{{ $main }}-price" data-rate="{{ (float) $currency->exchange_rate }}" class="h-9 w-24 rounded-md border border-input bg-ice/70 px-2 text-right text-sm tabular-nums text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:italic placeholder:text-ink-soft focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-label="{{ $cycle->value }} {{ $currency->code }} first term per {{ $unit }} (empty = converted from {{ $defaultCode }})">
                                                    <input name="{{ $name }}[renewal]" value="{{ old("prices.{$currency->code}.{$cycle->value}.renewal", $row ? $fmt($row->renewal_price / $units) : '') }}" inputmode="decimal" data-auto-from="{{ $main }}-renewal" data-auto-fallback="{{ $main }}-price" data-rate="{{ (float) $currency->exchange_rate }}" class="h-9 w-24 rounded-md border border-input bg-ice/70 px-2 text-right text-sm tabular-nums text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:italic placeholder:text-ink-soft focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-label="{{ $cycle->value }} {{ $currency->code }} renewal per {{ $unit }} (empty = converted from {{ $defaultCode }})">
                                                @endif
                                            </div>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @php $first = $plan->prices->first(fn ($r) => $r->currency_code === $defaultCode && $r->billing_cycle->value === 'monthly'); @endphp
                    @if ($autoCycles && $first)
                        <p class="mt-4 text-sm" data-term-prices>On the site now:
                            @foreach ($autoCycles as $term)<span class="font-semibold text-ink">{{ $term->label() }}</span> <x-money :amount="$first->price * $term->months()" :currency="$defaultCode" />{{ $loop->last ? '.' : ', ' }}@endforeach
                        </p>
                    @endif
                </div>
            </x-ui.card>
        </x-ui.tabs.panel>

        <x-ui.tabs.panel name="setup">
            <x-ui.card :padding="false">
                <x-ui.card.header border>
                    <x-ui.card.title>Set-up after payment</x-ui.card.title>
                    <x-ui.card.description>What happens when a client pays for this plan.</x-ui.card.description>
                </x-ui.card.header>
                <div class="grid gap-6 p-6">
                    @if (in_array($kind, ['addon', 'manual'], true) && ! $modules)
                        <input type="hidden" name="setup" value="manual">
                        <x-ui.alert variant="info" icon="hand">{{ $kind === 'addon' ? 'This is an add-on to a server the client already has, so your team always sets it up by hand.' : 'Your team builds this server by hand and enters its login details on the service page.' }} Paid orders appear under Orders.</x-ui.alert>
                    @else
                        <fieldset>
                            <legend class="mb-3 text-sm font-semibold text-ink">How is a paid order set up?</legend>
                            <div class="grid gap-3 md:grid-cols-2">
                                <label class="flex cursor-pointer gap-3 rounded-xl border border-line-sky bg-paper p-4 transition-colors has-checked:border-cobalt has-checked:bg-cobalt-tint/40">
                                    <input type="radio" name="setup" value="manual" class="ui-radio mt-0.5" data-setup-mode @checked($setup === 'manual')>
                                    <span><span class="block font-semibold text-ink">Manual</span><span class="block text-sm">Your team creates the account by hand. The order waits under Orders and the team gets an alert.</span></span>
                                </label>
                                <label class="flex cursor-pointer gap-3 rounded-xl border border-line-sky bg-paper p-4 transition-colors has-checked:border-cobalt has-checked:bg-cobalt-tint/40">
                                    <input type="radio" name="setup" value="auto" class="ui-radio mt-0.5" data-setup-mode @checked($setup === 'auto')>
                                    <span><span class="block font-semibold text-ink">Automatic</span><span class="block text-sm">As soon as the client pays, the account is created and switched on, and the client gets the login.</span></span>
                                </label>
                            </div>
                        </fieldset>

                        <div class="grid gap-5 rounded-xl border border-line-sky bg-ice/40 p-5" data-setup-auto @if ($setup !== 'auto') hidden @endif>
                            @if (count($modules) > 1)
                                <div class="grid gap-2 md:max-w-md">
                                    <x-ui.label for="p-module">Panel</x-ui.label>
                                    <select id="p-module" name="server_module" data-setup-module class="h-9.5 w-full cursor-pointer rounded-lg border border-input bg-paper px-2.5 text-sm text-ink shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25">
                                        @foreach ($modules as $key => $info)<option value="{{ $key }}" @selected($moduleNow === $key)>{{ $info['label'] }}</option>@endforeach
                                    </select>
                                </div>
                            @else
                                <input type="hidden" name="server_module" value="{{ $moduleNow }}" data-setup-module>
                                <p class="text-sm text-ink-strong">Set up through: <span class="font-semibold text-ink">{{ $modules[$moduleNow]['label'] ?? $moduleNow }}</span></p>
                            @endif

                            @if ($isPanel)
                                <div class="grid gap-5 md:grid-cols-2">
                                    <div class="grid content-start gap-2">
                                        <x-ui.label for="p-server">1. Server</x-ui.label>
                                        <select id="p-server" name="server_id" data-setup-server aria-describedby="p-server-hint" class="h-9.5 w-full cursor-pointer rounded-lg border border-input bg-paper px-2.5 text-sm text-ink shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25">
                                            <option value="">Any server with free space</option>
                                            @foreach ($servers->whereIn('module', array_keys($panelModules)) as $server)
                                                <option value="{{ $server->id }}" data-module="{{ $server->module }}" @selected($serverId === $server->id) @if ($server->module !== $moduleNow) hidden disabled @endif>{{ $server->name }} ({{ $server->hostname }}){{ $server->is_active ? '' : ' · off' }}</option>
                                            @endforeach
                                        </select>
                                        <p id="p-server-hint" class="text-sm">New accounts of this plan are created on this server.@if ($servers->whereIn('module', array_keys($panelModules))->isEmpty()) <a href="{{ route('admin.servers.create') }}" class="font-semibold text-cobalt hover:underline">Add a server</a> first.@endif</p>
                                    </div>
                                    <div class="grid content-start gap-2">
                                        <x-ui.label for="p-package">2. Package</x-ui.label>
                                        <select id="p-package" name="server_package" data-setup-package data-current="{{ $package }}" aria-describedby="p-package-hint" @error('server_package') aria-invalid="true" @enderror class="h-9.5 w-full cursor-pointer rounded-lg border border-input bg-paper px-2.5 text-sm text-ink shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25 aria-invalid:border-danger">
                                            <option value="">Choose a package</option>
                                            @if (filled($package) && ! in_array($package, $packageList, true))<option value="{{ $package }}" selected>{{ $package }} (not found on the server)</option>@endif
                                            @foreach ($packageList as $name)<option value="{{ $name }}" @selected($package === $name)>{{ $name }}</option>@endforeach
                                        </select>
                                        <p id="p-package-hint" class="text-sm" data-setup-package-hint>The WHM / DirectAdmin package each new account gets (disk, bandwidth, limits).</p>
                                        @if ($canServers)
                                            <div class="flex flex-wrap gap-2" data-setup-load>
                                                @foreach ($servers->whereIn('module', array_keys($panelModules)) as $server)
                                                    <button type="submit" form="load-pkgs-{{ $server->id }}" data-module="{{ $server->module }}" data-server="{{ $server->id }}" class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-line-strong bg-paper px-2.5 text-xs font-semibold text-ink-strong hover:border-cobalt/60 hover:text-cobalt [&>svg]:size-3.5" @if ($server->module !== $moduleNow || ($serverId && $serverId !== $server->id)) hidden @endif>
                                                        <x-lucide name="refresh-cw" />Reload packages from {{ $server->name }}
                                                    </button>
                                                @endforeach
                                            </div>
                                            <p class="text-xs">Reloading leaves this page: save your changes first.</p>
                                        @endif
                                    </div>
                                </div>
                            @else
                                <div class="grid gap-2 md:max-w-md">
                                    <x-form.field name="server_package" id="p-package-id" :label="$kind === 'email' ? 'ResellerClub plan ID' : 'Panel plan ID'" :value="$package"
                                        :hint="$kind === 'email' ? 'The plan ID from your ResellerClub account (for example 1758).' : 'The plan id on the VPS panel, or per panel: virtualizor=3; solusvm=KVM-2G; proxmox=9000.'" />
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </x-ui.card>
        </x-ui.tabs.panel>

        <x-ui.tabs.panel name="specs">
            <x-ui.card :padding="false">
                <x-ui.card.header border>
                    <x-ui.card.title>Server specs</x-ui.card.title>
                    <x-ui.card.description>Shown in "See full server specs" on the website. One per line, <code>key: value</code> (cpu, ram, storage, io, iops, ep, nproc, php_workers, inodes, backups, security…).</x-ui.card.description>
                </x-ui.card.header>
                <div class="p-6">
                    <label for="p-resources" class="sr-only">Server specs</label>
                    <textarea id="p-resources" name="resources" rows="10" class="w-full rounded-lg border border-input bg-paper px-3 py-2 font-mono text-sm text-ink shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25">{{ old('resources', collect($plan->resources ?? [])->map(fn ($v, $k) => "{$k}: {$v}")->implode("\n")) }}</textarea>
                </div>
            </x-ui.card>
        </x-ui.tabs.panel>
    </x-ui.tabs>
    </fieldset>

    @if ($canEdit)
        <div class="sticky bottom-0 z-10 -mx-4 mt-6 flex flex-wrap items-center justify-end gap-3 border-t border-line-sky bg-paper/90 px-4 py-3 backdrop-blur lg:-mx-8 lg:px-8">
            <p class="mr-auto hidden text-sm sm:block">Saving updates every tab and the website at once.</p>
            <x-ui.button variant="outline" :href="route('admin.pricing').'#group-'.$plan->group">Back to products</x-ui.button>
            <x-ui.button variant="primary" icon="check">Save {{ $plan->name }}</x-ui.button>
        </div>
    @endif
</form>
@endsection
