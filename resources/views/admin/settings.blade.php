@extends('layouts.admin', ['title' => 'Brand'])

@section('admin')
<h1 class="text-3xl font-bold">Brand</h1>
<p class="mt-1 max-w-3xl">Your company details for the whole site, outgoing email and GST invoices. Saving applies them immediately; new invoices print the new legal name, address and GSTIN, issued invoices keep theirs.</p>

<form method="POST" action="{{ route('admin.settings.update') }}" class="card mt-8 p-6 sm:p-8" novalidate>
    @csrf @method('PUT')
    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
        @foreach ($fields as $key => [$path, $label, $type])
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
@endsection
