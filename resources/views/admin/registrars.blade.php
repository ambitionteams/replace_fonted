@extends('layouts.admin', ['title' => 'Registrars'])

@section('admin')
<h1 class="text-3xl font-bold">Registrars</h1>
<p class="mt-1 max-w-3xl">Domains go to the registrar whose TLD list includes them, otherwise to the default. With no active registrar, orders are recorded and staff register them by hand.
    API keys are stored encrypted and never shown again; leave a key empty to keep it.</p>

<div class="mt-8 space-y-6">
    @foreach ($registrars as $module => $registrar)
        @php $fields = \App\Models\Registrar::MODULES[$module]['fields']; @endphp
        <section id="reg-{{ $module }}" class="card scroll-mt-28 p-6" aria-labelledby="h-{{ $module }}">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="h-{{ $module }}" class="text-2xl font-bold">{{ $registrar->label() }}</h2>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($registrar->is_default)<span class="pill-info"><span class="pill-dot" aria-hidden="true"></span>Default</span>@endif
                    <x-status :status="$registrar->is_active ? 'active' : 'inactive'" />
                    @if ($registrar->exists)<span class="text-sm">{{ $registrar->domains_count }} domains</span>@endif
                </div>
            </div>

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
                    <label class="flex items-center gap-2"><input type="checkbox" name="sandbox" value="1" class="size-4 accent-cobalt" @checked($registrar->sandbox)> Sandbox / test mode</label>
                </div>
                <div class="mt-6 flex flex-wrap gap-3">
                    <button class="btn-primary">Save {{ $registrar->label() }}</button>
                </div>
            </form>
            @if ($registrar->exists)
                <form method="POST" action="{{ route('admin.registrars.test', $module) }}" class="mt-3">@csrf<button class="btn-soft">Test connection</button></form>
            @endif
        </section>
    @endforeach
</div>
@endsection
