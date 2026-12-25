@extends('layouts.admin', ['title' => 'Map '.$domain->name])

@php $ns = array_values(array_pad((array) old('ns', $domain->nameservers ?: $defaultNameservers), 4, '')); @endphp

@section('admin')
<x-ui.page-header icon="link-2" tone="cobalt" :title="$domain->name" :breadcrumb="[['Domains', route('admin.domains')], ['Domain mapping', route('admin.domains.mapping')], [$domain->name]]">
    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        @if ($mapped)<x-ui.badge variant="success" dot>Mapped</x-ui.badge>@else<x-ui.badge variant="warning" dot>Not mapped</x-ui.badge>@endif
        <x-status :status="$domain->status" />
        <span>Registrar: <strong class="text-ink">{{ $domain->registrar?->accountLabel() ?? 'Not set' }}</strong></span>
        @if ($domain->expires_at)<span>· Expires {{ $domain->expires_at->format('j M Y') }}</span>@endif
    </div>
    <x-slot:actions>
        <x-ui.button variant="outline" icon="globe" :href="route('admin.domains.show', $domain)">Domain page</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
    <x-ui.card as="section" :padding="false" aria-labelledby="h-map">
        <x-ui.card.header border>
            <x-ui.card.title id="h-map" class="flex items-center gap-2"><x-lucide name="link-2" class="size-5 text-cobalt" />{{ $mapped ? 'Mapping' : 'Map this domain' }}</x-ui.card.title>
            <x-ui.card.description>1. Choose the client who owns it. 2. Choose the registrar account that holds it. 3. Map: the registrar must confirm the domain, then its expiry and nameservers are read from there.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content class="grid gap-5 pt-6">
            <div class="rounded-xl border border-line-sky bg-ice/60 p-4">
                <p class="text-sm text-ink-soft">Client</p>
                @if ($client)
                    <p class="font-semibold text-ink">{{ $client->name }}@if ($client->client_number) <span class="font-normal text-ink-soft">· #{{ $client->client_number }}</span>@endif</p>
                    <p class="text-sm">{{ $client->email }}</p>
                    @if ($clientChanged)<p class="mt-1 text-sm font-semibold text-amber-strong">Changes the owner from {{ $domain->user?->email ?? 'nobody' }} when you map.</p>@endif
                @else
                    <p class="font-semibold text-ink">No client yet: find one below.</p>
                @endif
            </div>

            @can('domains.manage')
            <details class="rounded-xl border border-line-sky px-4 py-3" @if ($find !== '') open @endif>
                <summary class="cursor-pointer text-sm font-semibold text-ink">Wrong client? Choose another</summary>
                <form method="GET" action="{{ route('admin.domains.mapping.show', $domain) }}" class="mt-3 flex flex-wrap items-end gap-3" role="search">
                    <div class="grid min-w-0 flex-1 basis-56 gap-1.5">
                        <x-ui.label for="mp-find">Find the client</x-ui.label>
                        <x-ui.input id="mp-find" name="find" type="search" icon="search" :value="$find" placeholder="Email, name, client # or support PIN" />
                    </div>
                    <x-ui.button variant="outline" icon="search">Find</x-ui.button>
                </form>
                @if ($find !== '')
                    @if ($matches->isEmpty())
                        <p class="mt-3 text-sm">No client found for “{{ $find }}”.</p>
                    @else
                        <ul class="mt-3 divide-y divide-line-sky rounded-xl border border-line-sky">
                            @foreach ($matches as $m)
                                <li class="flex flex-wrap items-center justify-between gap-3 p-3">
                                    <div class="min-w-0"><p class="font-semibold text-ink">{{ $m->name }}@if ($m->client_number) <span class="font-normal text-ink-soft">· #{{ $m->client_number }}</span>@endif</p><p class="truncate text-sm">{{ $m->email }}</p></div>
                                    <x-ui.button size="sm" variant="soft" icon="check" :href="route('admin.domains.mapping.show', [$domain, 'client' => $m->id])">Choose</x-ui.button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </details>

            @if ($client)
                @php $selectedReg = (string) old('registrar_id', $preselect ?: ($apiRegistrars->contains('id', $domain->registrar_id) ? $domain->registrar_id : '')); @endphp
                <form method="POST" action="{{ route('admin.domains.mapping.map', $domain) }}" class="grid gap-4" novalidate>
                    @csrf
                    <input type="hidden" name="user_id" value="{{ $client->id }}">
                    <x-ui.field name="registrar_id" id="mp-registrar" label="Registrar account (API)" type="select" required data-reg-select
                        :options="['' => 'Choose'] + $apiRegistrars->mapWithKeys(fn ($r) => [$r->id => $r->accountLabel().($r->sandbox ? ' (sandbox)' : '')])->all()"
                        :value="$selectedReg"
                        hint="The account that holds this domain. Its API details open just below: check them, Test, then Map domain." />
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button variant="primary" icon="link-2" :disabled="$apiRegistrars->isEmpty()">{{ $mapped ? 'Map again (check with registrar)' : 'Map domain' }}</x-ui.button>
                    </div>
                </form>

                @can('registrars.manage')
                <div id="reg-details" class="scroll-mt-24">
                    @foreach ($apiRegistrars as $r)
                        @php $isOpen = $selectedReg === (string) $r->id; $oldMine = $isOpen && old('intent'); @endphp
                        <form method="POST" action="{{ route('admin.domains.mapping.account-update', [$domain, $r]) }}" data-reg-panel="{{ $r->id }}" @if (! $isOpen) hidden @endif
                              class="grid gap-3 rounded-xl border border-line-sky bg-cloud/50 p-4 sm:grid-cols-2" novalidate autocomplete="off">
                            @csrf @method('PUT')
                            @if (request('client'))<input type="hidden" name="client" value="{{ request('client') }}">@endif
                            <div class="flex items-center gap-2 sm:col-span-2">
                                <x-lucide name="key-round" class="size-4 text-cobalt" />
                                <p class="font-semibold text-ink">API details: {{ $r->accountLabel() }}</p>
                            </div>
                            <x-ui.field name="account_name" :id="'re-'.$r->id.'-name'" label="Account name (your label)" bag="regedit" :value="$oldMine ? old('account_name') : $r->name" class="sm:col-span-2" />
                            @foreach ($apiModules[$r->module]['fields'] ?? [] as $key => [$label, $secret])
                                @if ($secret)
                                    <x-ui.field :name="'credentials['.$key.']'" :id="'re-'.$r->id.'-'.$key" :label="$label" type="password" bag="regedit" autocomplete="new-password"
                                        :placeholder="$r->credential($key) ? 'Saved: leave blank to keep' : 'Not set yet'" />
                                @else
                                    <x-ui.field :name="'credentials['.$key.']'" :id="'re-'.$r->id.'-'.$key" :label="$label" bag="regedit" autocomplete="off"
                                        :value="$oldMine ? old('credentials.'.$key) : $r->credential($key)" />
                                @endif
                            @endforeach
                            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="sandbox" value="1" class="ui-checkbox" @checked($oldMine ? old('sandbox') : $r->sandbox)> Sandbox / test account</label>
                            @if ($isOpen && $errors->regedit->any())<p class="text-sm font-semibold text-danger sm:col-span-2">{{ $errors->regedit->first() }}</p>@endif
                            <div class="flex flex-wrap gap-2 sm:col-span-2">
                                <x-ui.button variant="outline" icon="plug-zap" name="intent" value="test">Test connection</x-ui.button>
                                <x-ui.button variant="soft" icon="save" name="intent" value="save">Save details</x-ui.button>
                            </div>
                            <p class="text-xs sm:col-span-2">Test checks what is typed here without saving. Keys are stored encrypted and never shown again.</p>
                        </form>
                    @endforeach
                </div>
                @endcan
            @endif
            @can('registrars.manage')
            <details id="add-account" class="scroll-mt-24 rounded-xl border border-line-sky px-4 py-3" @if ($newModule || $apiRegistrars->isEmpty() || $errors->account->any()) open @endif>
                <summary class="cursor-pointer text-sm font-semibold text-ink"><x-lucide name="circle-plus" class="mr-1 inline size-4 text-cobalt" />Add a registrar account</summary>
                <p class="mt-2 text-sm">For each Namecheap (or other) account that holds client domains. The API is tested before it is saved; the key is stored encrypted and never shown again.</p>
                <form method="GET" action="{{ route('admin.domains.mapping.show', $domain) }}#add-account" class="mt-3 flex flex-wrap items-end gap-3">
                    @if (request('client'))<input type="hidden" name="client" value="{{ request('client') }}">@endif
                    <div class="grid min-w-0 flex-1 basis-48 gap-1.5">
                        <x-ui.label for="na-module">Registrar</x-ui.label>
                        <x-ui.select id="na-module" name="new_account" :options="['' => 'Choose'] + collect($apiModules)->map(fn ($m) => $m['label'])->all()" :selected="$newModule ?? ''" />
                    </div>
                    <x-ui.button variant="outline" icon="arrow-right">Next</x-ui.button>
                </form>
                @if ($newModule)
                    <form method="POST" action="{{ route('admin.domains.mapping.account', $domain) }}" class="mt-4 grid gap-3 border-t border-line-sky pt-4 sm:grid-cols-2" novalidate autocomplete="off">
                        @csrf
                        <input type="hidden" name="module" value="{{ $newModule }}">
                        <x-ui.field name="account_name" id="na-name" label="Account name (your label)" bag="account" :value="old('account_name')" placeholder="e.g. Namecheap reseller 2" required class="sm:col-span-2" />
                        @foreach ($apiModules[$newModule]['fields'] as $key => [$label, $secret])
                            <x-ui.field :name="'credentials['.$key.']'" :id="'na-'.$key" :label="$label" :type="$secret ? 'password' : 'text'" bag="account" :required="$secret" autocomplete="off" />
                        @endforeach
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sandbox" value="1" class="ui-checkbox"> Sandbox / test account</label>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="save_anyway" value="1" class="ui-checkbox"> Save anyway if the test fails</label>
                        @if ($errors->account->any())<p class="text-sm font-semibold text-danger sm:col-span-2">{{ $errors->account->first() }}</p>@endif
                        <div class="sm:col-span-2"><x-ui.button variant="primary" icon="plug-zap">Test and save account</x-ui.button></div>
                    </form>
                @endif
            </details>
            @endcan
            @if ($mapped)
                <form method="POST" action="{{ route('admin.domains.mapping.unmap', $domain) }}" data-confirm="Unmap {{ $domain->name }}? The client can no longer change its nameservers.">
                    @csrf @method('DELETE')
                    <x-ui.button variant="ghost" size="sm" icon="unlink">Unmap</x-ui.button>
                    <span class="text-xs">Mapped {{ $domain->mapped_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</span>
                </form>
            @endif
            @endcan
        </x-ui.card.content>
    </x-ui.card>

    <x-ui.card as="section" :padding="false" aria-labelledby="h-ns">
        <x-ui.card.header border>
            <x-ui.card.title id="h-ns" class="flex items-center gap-2"><x-lucide name="server-cog" class="size-5 text-cobalt" />Nameservers</x-ui.card.title>
            <x-ui.card.description>{{ $mapped ? 'Saved straight at '.$domain->registrar?->accountLabel().' through its API.' : 'Map the domain first: then nameservers are changed at the registrar from here and by the client.' }}</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content class="grid gap-4 pt-6">
            <div class="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-line-sky bg-ice/60 p-4">
                <div class="min-w-0 text-sm"><p class="mb-1 font-semibold text-ink">Live on public DNS</p><x-domains.ns-status :domain="$domain" />@if ($domain->ns_checked_at)<span class="mt-1 block text-xs">Checked {{ $domain->ns_checked_at->diffForHumans() }}</span>@endif</div>
                <form method="POST" action="{{ route('admin.domains.mapping.check', $domain) }}">
                    @csrf
                    <x-ui.button size="sm" variant="outline" icon="refresh-cw">Check live nameservers</x-ui.button>
                </form>
            </div>
            @if ($domain->sync_error)<x-ui.alert variant="destructive" icon="circle-alert" title="Last registrar answer">{{ $domain->sync_error }}</x-ui.alert>@endif
            @can('domains.manage')
            <form method="POST" action="{{ route('admin.domains.mapping.nameservers', $domain) }}" class="grid gap-3" novalidate>
                @csrf @method('PUT')
                <fieldset class="grid gap-3 sm:grid-cols-2" @disabled(! $mapped)>
                    <legend class="sr-only">Nameservers</legend>
                    @foreach ($ns as $i => $value)
                        <x-ui.field :name="'ns['.$i.']'" :id="'mp-ns'.$i" :label="'Nameserver '.($i + 1)" :value="$value" bag="ns" :required="$i < 2" placeholder="ns{{ $i + 1 }}.example.com" />
                    @endforeach
                </fieldset>
                @if ($errors->ns->any())<p class="text-sm font-semibold text-danger">{{ $errors->ns->first() }}</p>@endif
                <div><x-ui.button variant="primary" icon="check" :disabled="! $mapped">Update at registrar</x-ui.button></div>
            </form>
            @endcan
        </x-ui.card.content>
    </x-ui.card>
</div>
@endsection
