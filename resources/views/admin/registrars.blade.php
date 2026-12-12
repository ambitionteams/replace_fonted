@extends('layouts.admin', ['title' => 'Registrars'])

@section('admin')
<x-ui.page-header icon="globe-lock" tone="emerald-strong" title="Registrars" description="Domains go to the registrar whose TLD list includes them, otherwise to the default. API keys are stored encrypted and never shown again; leave a key empty to keep it." />

<x-ui.alert variant="info" class="mb-6">
    Buying (register, transfer, renew) is always done by hand: staff place the order at the registrar and press Mark active in <a href="{{ route('admin.domains') }}">Domains</a>.
    Nameservers, DNS, lock and EPP codes go through the API; a registrar without an API raises a task for staff instead.
</x-ui.alert>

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
