@extends('layouts.admin', ['title' => 'Brand'])

@section('admin')
<h1 class="text-3xl font-bold">Brand</h1>
<p class="mt-1 max-w-3xl">Your company details for the whole site, outgoing email and GST invoices. Saving applies them immediately; new invoices print the new legal name, address and GSTIN, issued invoices keep theirs.</p>

@can('settings.brand')
<form method="POST" action="{{ route('admin.settings.update') }}" class="card mt-8 p-6 sm:p-8" novalidate>
    @csrf @method('PUT')
    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
        @foreach ($fields as $key => [$path, $label, $type])
            @continue(in_array($type, ['admin_path', 'list'], true))
            @if ($type === 'textarea')
                <div class="md:col-span-2">
                    <label for="s-{{ $key }}" class="field-label">{{ $label }}</label>
                    <textarea id="s-{{ $key }}" name="{{ $key }}" rows="3" class="field">{{ old($key, $values[$key]) }}</textarea>
                    @error($key)<p class="field-error">{{ $message }}</p>@enderror
                </div>
            @elseif ($type === 'theme')
                <div>
                    <p class="field-label">{{ $label }}</p>
                    <p class="mt-1.5 flex flex-wrap items-center gap-3 rounded-[var(--radius-control)] border border-line-sky bg-cloud px-4 py-3 text-ink">
                        <span class="font-semibold">{{ $themes[$activeTheme] ?? $activeTheme }}</span>
                        <a href="{{ route('admin.themes') }}" class="font-semibold text-cobalt hover:underline">Change in Themes</a>
                    </p>
                    <p class="field-hint">Preview, activate or upload themes in the theme gallery; billing and APIs are unaffected.</p>
                </div>
            @else
                <x-form.field :name="$key" :id="'s-'.$key" :label="$label" :type="$type" :value="$values[$key]" :required="$key === 'brand_name'" />
            @endif
        @endforeach
    </div>
    <button class="btn-primary mt-8">Save settings</button>
</form>
@endcan

@can('settings.admin_path')
<form method="POST" action="{{ route('admin.settings.admin-path') }}" class="card mt-8 p-6 sm:p-8" novalidate>
    @csrf @method('PUT')
    <h2 class="text-xl font-bold">Admin URL</h2>
    <p class="mt-1 max-w-3xl text-sm">The admin area and its staff login live under this path. Pick one that is hard to guess; after saving, the old address stops working (404) and you are taken to the new one. Bookmark it.</p>
    <label for="s-admin-path" class="field-label mt-5">Admin URL path</label>
    <div class="flex max-w-xl items-stretch">
        <span class="flex items-center rounded-l-[var(--radius-control)] border border-r-0 border-line-strong bg-ice px-3 text-sm text-ink-strong">{{ rtrim(url('/'), '/') }}/</span>
        <input id="s-admin-path" name="admin_path" value="{{ old('admin_path', $values['admin_path']) }}" class="field rounded-l-none font-mono" autocomplete="off" spellcheck="false" required
               @error('admin_path') aria-invalid="true" aria-describedby="s-admin-path-error" @else aria-describedby="s-admin-path-hint" @enderror>
    </div>
    @error('admin_path')<p id="s-admin-path-error" class="field-error">{{ $message }}</p>@else<p id="s-admin-path-hint" class="field-hint">3 to 40 lowercase letters, numbers and dashes. Staff login: {{ rtrim(url('/'), '/') }}/{{ $values['admin_path'] }}/login</p>@enderror
    <button class="btn-outline mt-6">Change admin URL</button>
</form>
@endcan

@if (isset($alerts) && auth()->user()->can('settings.notifications'))
    @include('admin.partials.order-alerts')
@endif
@endsection
