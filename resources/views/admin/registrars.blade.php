@extends('layouts.admin', ['title' => 'Registrars'])

@section('admin')
<h1 class="text-3xl font-bold">Registrars</h1>
<p class="mt-1 max-w-3xl">Domains go to the registrar whose TLD list includes them, otherwise to the default. Buying (register, transfer, renew) is always done by hand:
    staff place the order at the registrar and press Mark active in <a href="{{ route('admin.domains') }}" class="font-semibold text-cobalt hover:underline">Domains</a>.
    Nameservers, DNS, lock and EPP codes go through the API; a registrar without an API raises a task for staff instead.
    API keys are stored encrypted and never shown again; leave a key empty to keep it.</p>

<div class="mt-8 space-y-6">
    @foreach ($registrars as $module => $registrar)
        @php $info = \App\Models\Registrar::modules()[$module]; $fields = $info['fields'] ?? []; $manual = (bool) ($info['manual'] ?? false); @endphp
        <section id="reg-{{ $module }}" class="card scroll-mt-28 p-6" aria-labelledby="h-{{ $module }}">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="h-{{ $module }}" class="text-2xl font-bold">{{ $registrar->label() }}</h2>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($manual)<span class="pill-muted"><span class="pill-dot" aria-hidden="true"></span>Manual (no API)</span>@endif
                    @if ($info['experimental'] ?? false)<span class="pill-warn"><span class="pill-dot" aria-hidden="true"></span>Experimental — test with a live account first</span>@endif
                    @if ($registrar->is_default)<span class="pill-info"><span class="pill-dot" aria-hidden="true"></span>Default</span>@endif
                    <x-status :status="$registrar->is_active ? 'active' : 'inactive'" />
                    @if ($registrar->exists)<span class="text-sm">{{ $registrar->domains_count }} domains</span>@endif
                </div>
            </div>
            <p class="mt-2 text-sm">
                @if ($manual) No API: nameserver, DNS and lock changes are saved here and listed in Domains as tasks to apply in the registrar panel. @endif
                @if (! empty($info['docs']))<a href="{{ $info['docs'] }}" class="font-semibold text-cobalt hover:underline" target="_blank" rel="noopener noreferrer">{{ $manual ? 'Registrar website' : 'API documentation' }}</a>@endif
            </p>

            <form method="POST" action="{{ route('admin.registrars.update', $module) }}" class="mt-5" novalidate>
                @csrf @method('PUT')
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    @foreach ($fields as $key => [$label, $secret])
                        <x-form.field :name="'credentials['.$key.']'" :id="$module.'-'.$key" :label="$label" :type="$secret ? 'password' : 'text'" autocomplete="off"
                            :value="$secret ? null : $registrar->credential($key)"
                            :hint="$secret ? ($registrar->credential($key) ? 'Saved. Leave empty to keep it.' : 'Not set.') : null" />
                    @endforeach
                    <x-form.field class="md:col-span-2" name="tlds" :id="$module.'-tlds'" label="TLDs routed here (optional)" :value="implode(', ', $registrar->tlds ?? [])" placeholder="in, co.in, com" />
                </div>
                <div class="mt-5 flex flex-wrap gap-6 text-sm">
                    <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="size-4 accent-cobalt" @checked($registrar->is_active)> Active</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="is_default" value="1" class="size-4 accent-cobalt" @checked($registrar->is_default)> Default registrar</label>
                    @unless ($manual)<label class="flex items-center gap-2"><input type="checkbox" name="sandbox" value="1" class="size-4 accent-cobalt" @checked($registrar->sandbox)> Sandbox / test mode</label>@endunless
                </div>
                <div class="mt-6 flex flex-wrap gap-3">
                    <button class="btn-primary">Save {{ $registrar->label() }}</button>
                </div>
            </form>
            @if ($registrar->exists && ! $manual)
                <form method="POST" action="{{ route('admin.registrars.test', $module) }}" class="mt-3">@csrf<button class="btn-soft">Test connection</button></form>
            @endif
        </section>
    @endforeach
</div>
@endsection
