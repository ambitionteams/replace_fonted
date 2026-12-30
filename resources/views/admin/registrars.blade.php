@extends('layouts.admin', ['title' => 'Registrars'])

@section('admin')
<x-ui.page-header icon="globe-lock" tone="emerald-strong" title="Registrars" description="Choose how each domain extension is bought, then connect the registrar accounts below. API keys are stored encrypted and never shown again; leave a key empty to keep it." />

{{-- ============================== HOW EACH EXTENSION IS BOUGHT ============================== --}}
@php
    $canManage = auth()->user()->hasPermission('registrars.manage');
    $resolve = function ($tld) use ($active, $default) {
        return ($tld->registrar_id ? $active->firstWhere('id', $tld->registrar_id) : null)
            ?? $active->first(fn ($r) => in_array($tld->tld, (array) $r->tlds, true))
            ?? $default;
    };
    $autoCount = $tlds->where('auto_purchase', true)->count();
@endphp
<x-ui.card as="section" id="buying" class="mb-6 min-w-0 scroll-mt-24" aria-labelledby="h-buying" :padding="false">
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-sky px-6 py-5">
        <div class="flex min-w-0 items-center gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-emerald-tint text-emerald-strong"><x-lucide name="shopping-cart" class="size-5" /></span>
            <div class="min-w-0">
                <h2 id="h-buying" class="font-display text-lg font-semibold text-ink">How each extension is bought</h2>
                <p class="text-sm">{{ $autoCount }} automatic, {{ $tlds->count() - $autoCount }} manual</p>
            </div>
        </div>
    </div>
    <div class="grid gap-3 px-6 pt-5 text-sm sm:grid-cols-2">
        <div class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3">
            <p class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="hand" class="size-4 text-cobalt" />Manual (default)</p>
            <p class="mt-1">A paid order waits in <a href="{{ route('admin.domains', ['status' => 'pending']) }}" class="font-semibold text-cobalt hover:underline">Domains</a>. Your team accepts the order, buys it at the registrar, then presses Mark active or Mark renewed.</p>
        </div>
        <div class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3">
            <p class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="zap" class="size-4 text-emerald-strong" />Automatic</p>
            <p class="mt-1">A registration goes to the registrar's API when you accept the paid order, a renewal as soon as it is paid (charged to your registrar account). If the registrar refuses, the order waits for your team. Transfers always stay manual.</p>
        </div>
    </div>

    @if ($tlds->isEmpty())
        <p class="px-6 py-5 text-sm">No extensions yet. Add them under Products &amp; pricing > Domain pricing.</p>
    @else
        <form method="POST" action="{{ route('admin.registrars.buying') }}" novalidate>
            @csrf
            <div class="m-6 mb-0 max-h-[32rem] overflow-auto rounded-lg border border-line-sky" role="region" aria-label="Buying mode per extension" tabindex="0">
                <table class="ui-table min-w-[44rem]" data-sticky>
                    <caption class="sr-only">Buying mode and registrar per extension</caption>
                    <thead><tr><th scope="col">Extension</th><th scope="col">Buying</th><th scope="col">Registrar</th><th scope="col">What happens</th></tr></thead>
                    <tbody>
                        @foreach ($tlds as $tld)
                            @php $goesTo = $resolve($tld); $api = $goesTo && ! $goesTo->isManual(); @endphp
                            <tr>
                                <th scope="row" class="text-sm font-semibold text-ink">.{{ $tld->tld }} @unless ($tld->is_active)<x-ui.badge variant="muted">Not on sale</x-ui.badge>@endunless</th>
                                <td>
                                    <x-ui.select name="tlds[{{ $tld->id }}][mode]" aria-label=".{{ $tld->tld }} buying" :disabled="! $canManage" class="w-36">
                                        <option value="manual" @selected(! $tld->auto_purchase)>Manual</option>
                                        <option value="auto" @selected($tld->auto_purchase)>Automatic</option>
                                    </x-ui.select>
                                </td>
                                <td>
                                    <x-ui.select name="tlds[{{ $tld->id }}][registrar_id]" aria-label=".{{ $tld->tld }} registrar" :disabled="! $canManage" class="w-52">
                                        <option value="">Default{{ $default ? ' ('.$default->label().')' : '' }}</option>
                                        @foreach ($active as $registrar)<option value="{{ $registrar->id }}" @selected($tld->registrar_id === $registrar->id)>{{ $registrar->accountLabel() }}</option>@endforeach
                                    </x-ui.select>
                                </td>
                                <td class="text-sm">
                                    @if (! $tld->auto_purchase)
                                        <x-ui.badge variant="muted" icon="hand">Waits for your team</x-ui.badge>
                                    @elseif ($api)
                                        <x-ui.badge variant="success" icon="zap">Bought at {{ $goesTo->label() }}</x-ui.badge>
                                    @else
                                        <x-ui.badge variant="warning" icon="triangle-alert">{{ $goesTo ? $goesTo->label().' has no API' : 'No active registrar' }}: waits for your team</x-ui.badge>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($canManage)
                <x-ui.card.footer class="mt-6"><x-ui.button variant="primary" icon="check">Save buying modes</x-ui.button></x-ui.card.footer>
            @else
                <div class="h-6"></div>
            @endif
        </form>
    @endif
</x-ui.card>

<x-ui.alert variant="info" class="mb-6">
    Nameservers, DNS, lock and EPP codes always go through the registrar's API. A registrar without an API raises a task for your team instead.
    An inactive registrar is skipped: turn it on and press Test connection first.
</x-ui.alert>

@if ($extraAccounts->isNotEmpty())
<x-ui.card as="section" class="mb-6" :padding="false" aria-labelledby="h-extra-accounts">
    <x-ui.card.header border>
        <x-ui.card.title id="h-extra-accounts">More registrar accounts</x-ui.card.title>
        <x-ui.card.description>Added from <a href="{{ route('admin.domains.mapping') }}" class="font-semibold text-cobalt hover:underline">Domain mapping</a> (one per account that holds client domains). The cards below edit the first account of each registrar.</x-ui.card.description>
    </x-ui.card.header>
    <x-ui.table label="More registrar accounts">
        <x-slot:head><th scope="col">Account</th><th scope="col">Status</th><th scope="col" class="num">Domains</th></x-slot:head>
        @foreach ($extraAccounts as $account)
            <tr>
                <td class="font-semibold text-ink">{{ $account->accountLabel() }}@if ($account->sandbox) <x-ui.badge variant="muted">Sandbox</x-ui.badge>@endif</td>
                <td>@if ($account->is_active)<x-ui.badge variant="success" dot>On</x-ui.badge>@else<x-ui.badge variant="muted">Off</x-ui.badge>@endif</td>
                <td class="num">{{ number_format($account->domains_count) }}</td>
            </tr>
        @endforeach
    </x-ui.table>
</x-ui.card>
@endif

<nav aria-label="Registrars" class="mb-6 flex flex-wrap gap-2">
    @foreach ($registrars as $module => $registrar)
        <a href="#reg-{{ $module }}" class="inline-flex h-8 items-center gap-2 rounded-full border border-line-strong bg-paper px-3 text-sm font-semibold text-ink-strong transition-colors hover:border-cobalt hover:text-cobalt">
            <span @class(['size-2 rounded-full', 'bg-emerald-bright' => $registrar->is_active, 'bg-line-strong' => ! $registrar->is_active]) aria-hidden="true"></span>{{ $registrar->label() }}
        </a>
    @endforeach
</nav>

<div class="grid grid-cols-1 gap-6 2xl:grid-cols-2">
    @foreach ($registrars as $module => $registrar)
        @php $info = \App\Models\Registrar::modules()[$module]; $fields = $info['fields'] ?? []; $manual = (bool) ($info['manual'] ?? false); @endphp
        <x-ui.card as="section" id="reg-{{ $module }}" class="min-w-0 scroll-mt-24" aria-labelledby="h-{{ $module }}" :padding="false">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-sky px-6 py-5">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$manual ? 'clipboard-list' : 'globe-lock'" class="size-5" /></span>
                    <div class="min-w-0">
                        <h2 id="h-{{ $module }}" class="font-display text-lg font-semibold text-ink">{{ $registrar->label() }}</h2>
                        <p class="text-sm">
                            @if ($registrar->exists){{ $registrar->domains_count }} {{ \Illuminate\Support\Str::plural('domain', $registrar->domains_count) }}@else Not set up yet @endif
                            @if (! empty($info['docs']))· <a href="{{ $info['docs'] }}" class="font-semibold text-cobalt hover:underline" target="_blank" rel="noopener noreferrer">{{ $manual ? 'Registrar website' : 'API documentation' }}</a>@endif
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    @if ($manual)<x-ui.badge variant="muted" dot>Manual (no API)</x-ui.badge>@endif
                    @if ($info['experimental'] ?? false)<x-ui.badge variant="warning" dot>Experimental — test with a live account first</x-ui.badge>@endif
                    @if ($registrar->is_default)<x-ui.badge variant="info" dot>Default</x-ui.badge>@endif
                    <x-status :status="$registrar->is_active ? 'active' : 'inactive'" />
                </div>
            </div>
            @if ($manual)
                <p class="px-6 pt-4 text-sm">No API: nameserver, DNS and lock changes are saved here and listed in Domains as tasks to apply in the registrar panel.</p>
            @endif

            <form method="POST" action="{{ route('admin.registrars.update', $module) }}" novalidate>
                @csrf @method('PUT')
                <div class="grid grid-cols-1 gap-5 p-6 md:grid-cols-2">
                    @foreach ($fields as $key => [$label, $secret])
                        <x-form.field :name="'credentials['.$key.']'" :id="$module.'-'.$key" :label="$label" :type="$secret ? 'password' : 'text'" autocomplete="off"
                            :value="$secret ? null : $registrar->credential($key)"
                            :hint="$secret ? ($registrar->credential($key) ? 'Saved. Leave empty to keep it.' : 'Not set.') : null" />
                    @endforeach
                    <x-form.field class="md:col-span-2" name="tlds" :id="$module.'-tlds'" label="TLDs routed here (optional)" :value="implode(', ', $registrar->tlds ?? [])" placeholder="in, co.in, com" />
                </div>
                <div class="grid gap-4 border-t border-line-sky px-6 py-5 sm:grid-cols-3">
                    <x-ui.switch :id="$module.'-active'" name="is_active" value="1" label="Active" :checked="$registrar->is_active" />
                    <x-ui.switch :id="$module.'-default'" name="is_default" value="1" label="Default registrar" :checked="$registrar->is_default" />
                    @unless ($manual)<x-ui.switch :id="$module.'-sandbox'" name="sandbox" value="1" label="Sandbox / test mode" :checked="$registrar->sandbox" />@endunless
                </div>
                <x-ui.card.footer>
                    <x-ui.button variant="primary" icon="check">Save {{ $registrar->label() }}</x-ui.button>
                    @if ($registrar->exists && ! $manual)
                        <x-ui.button variant="outline" icon="plug-zap" form="reg-test-{{ $module }}">Test connection</x-ui.button>
                    @endif
                </x-ui.card.footer>
            </form>
            @if ($registrar->exists && ! $manual)
                <form id="reg-test-{{ $module }}" method="POST" action="{{ route('admin.registrars.test', $module) }}" class="hidden">@csrf</form>
            @endif
        </x-ui.card>
    @endforeach
</div>
@endsection
