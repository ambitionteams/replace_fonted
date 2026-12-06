@extends('layouts.admin', ['title' => $coupon->exists ? $coupon->code : 'New coupon'])

@php $selected = old('applies_to', $coupon->applies_to ?? []); @endphp

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.coupons') }}" class="font-semibold text-cobalt hover:underline">Coupons</a> <span aria-hidden="true">/</span> {{ $coupon->exists ? $coupon->code : 'New' }}</nav>
<h1 class="mt-3 text-3xl font-bold">{{ $coupon->exists ? 'Edit '.$coupon->code : 'New coupon' }}</h1>

<form method="POST" action="{{ $coupon->exists ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}" class="card mt-8 p-6 sm:p-8" novalidate>
    @csrf
    @if ($coupon->exists) @method('PUT') @endif
    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
        <x-form.field name="code" label="Code" :value="$coupon->code" placeholder="DIWALI20" autocomplete="off" required hint="Letters, numbers, dashes. Clients type it in any case." />
        <x-form.field name="description" label="Description (optional)" :value="$coupon->description" placeholder="Diwali offer" />
        <div>
            <label for="f-type" class="field-label">Discount type</label>
            <select id="f-type" name="type" class="field py-2.5">
                @foreach (\App\Models\PromoCode::TYPES as $key => $label)<option value="{{ $key }}" @selected(old('type', $coupon->type) === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <x-form.field name="value" label="Value" type="number" step="0.01" min="0" :value="$coupon->value" required hint="Percent (e.g. 20) or an amount in the currency below." />
        <div>
            <label for="f-currency" class="field-label">Currency</label>
            <select id="f-currency" name="currency" class="field py-2.5" @error('currency') aria-invalid="true" @enderror>
                <option value="">Any currency (percent codes only)</option>
                @foreach ($currencies as $code)<option value="{{ $code }}" @selected(old('currency', $coupon->currency) === $code)>{{ $code }}</option>@endforeach
            </select>
            @error('currency')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <x-form.field name="min_subtotal" label="Minimum cart subtotal (optional)" type="number" step="0.01" min="0" :value="$coupon->min_subtotal" hint="Before GST, in the currency above." />
        <x-form.field name="max_uses" label="Total uses allowed (optional)" type="number" min="1" :value="$coupon->max_uses" :hint="$coupon->exists ? 'Used '.$coupon->used_count.' times so far.' : 'Leave empty for unlimited.'" />
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <x-form.field name="starts_at" label="Starts (optional)" type="date" :value="$coupon->starts_at?->format('Y-m-d')" />
            <x-form.field name="expires_at" label="Expires (optional)" type="date" :value="$coupon->expires_at?->format('Y-m-d')" />
        </div>
    </div>

    <fieldset class="mt-8">
        <legend class="font-display text-lg font-semibold text-ink">Applies to</legend>
        <p class="mt-1 text-sm">Leave all unticked for the whole cart.</p>
        @error('applies_to.*')<p class="field-error">{{ $message }}</p>@enderror
        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($groups as $key => $label)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="applies_to[]" value="{{ $key }}" class="size-4 accent-cobalt" @checked(in_array($key, $selected, true))> {{ $label }}</label>
            @endforeach
        </div>
    </fieldset>

    <div class="mt-6 flex flex-wrap gap-6 text-sm">
        <label class="flex items-center gap-2"><input type="checkbox" name="once_per_client" value="1" class="size-4 accent-cobalt" @checked(old('once_per_client', $coupon->once_per_client))> Once per client</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="size-4 accent-cobalt" @checked(old('is_active', $coupon->is_active))> Active</label>
    </div>
    <div class="mt-8 flex flex-wrap items-center gap-3">
        <button class="btn-primary">{{ $coupon->exists ? 'Save coupon' : 'Create coupon' }}</button>
        <a href="{{ route('admin.coupons') }}" class="btn-outline">Cancel</a>
    </div>
</form>

@if ($coupon->exists)
    <form method="POST" action="{{ route('admin.coupons.destroy', $coupon) }}" class="mt-6" data-confirm="Delete {{ $coupon->code }}?">
        @csrf @method('DELETE')
        <button class="text-sm font-semibold text-danger hover:underline">{{ $coupon->used_count > 0 ? 'Switch off this coupon' : 'Delete this coupon' }}</button>
    </form>
@endif
@endsection
