@extends('layouts.admin', ['title' => 'Brand & theme'])

@section('admin')
<h1 class="text-3xl font-bold">Brand & theme</h1>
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
                    <label for="s-theme" class="field-label">{{ $label }}</label>
                    <select id="s-theme" name="theme" class="field py-2.5">
                        @foreach ($themes as $value => $name)<option value="{{ $value }}" @selected(old('theme', $values['theme']) === $value)>{{ $name }}</option>@endforeach
                    </select>
                    <p class="field-hint">Themes live in resources/themes/&lt;name&gt;/views and override any page; billing and APIs are unaffected.</p>
                </div>
            @else
                <x-form.field :name="$key" :id="'s-'.$key" :label="$label" :type="$type" :value="$values[$key]" :required="$key === 'brand_name'" />
            @endif
        @endforeach
    </div>
    <button class="btn-primary mt-8">Save settings</button>
</form>
@endsection
