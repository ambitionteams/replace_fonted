@extends('layouts.admin', ['title' => $coupon->exists ? $coupon->code : 'New coupon'])

@php $selected = old('applies_to', $coupon->applies_to ?? []); @endphp

@section('admin')
<x-ui.page-header icon="ticket-percent" tone="rose" :title="$coupon->exists ? 'Edit '.$coupon->code : 'New coupon'" description="A code takes money off the first invoice only, before GST."
    :breadcrumb="[['Coupons', route('admin.coupons')], [$coupon->exists ? $coupon->code : 'New']]">
    @if ($coupon->exists)
        <x-slot:actions>
            <x-ui.button type="button" variant="destructive-outline" icon="trash-2" data-dialog-open="del-coupon">{{ $coupon->used_count > 0 ? 'Switch off this coupon' : 'Delete this coupon' }}</x-ui.button>
        </x-slot:actions>
    @endif
</x-ui.page-header>

<form method="POST" action="{{ $coupon->exists ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}" class="grid max-w-5xl gap-6" novalidate>
    @csrf
    @if ($coupon->exists) @method('PUT') @endif
    <x-ui.card title="Discount" description="What the code is called and how much it takes off.">
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <x-form.field name="code" label="Code" :value="$coupon->code" placeholder="DIWALI20" autocomplete="off" required hint="Letters, numbers, dashes. Clients type it in any case." />
            <x-form.field name="description" label="Description (optional)" :value="$coupon->description" placeholder="Diwali offer" />
            <x-ui.field name="type" id="f-type" label="Discount type" type="select" :options="\App\Models\PromoCode::TYPES" :value="$coupon->type" />
            <x-form.field name="value" label="Value" type="number" step="0.01" min="0" :value="$coupon->value" required hint="Percent (e.g. 20) or an amount in the currency below." />
            <x-ui.field name="currency" id="f-currency" label="Currency" type="select" :options="['' => 'Any currency (percent codes only)'] + array_combine($currencies, $currencies)" :value="$coupon->currency" />
            <x-form.field name="min_subtotal" label="Minimum cart subtotal (optional)" type="number" step="0.01" min="0" :value="$coupon->min_subtotal" hint="Before GST, in the currency above." />
        </div>
    </x-ui.card>

    <x-ui.card title="Limits" description="How often and when it can be used.">
        <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
            <x-form.field name="max_uses" label="Total uses allowed (optional)" type="number" min="1" :value="$coupon->max_uses" :hint="$coupon->exists ? 'Used '.$coupon->used_count.' times so far.' : 'Leave empty for unlimited.'" />
            <x-form.field name="starts_at" label="Starts (optional)" type="date" :value="$coupon->starts_at?->timezone('Asia/Kolkata')->format('Y-m-d')" />
            <x-form.field name="expires_at" label="Expires (optional)" type="date" :value="$coupon->expires_at?->timezone('Asia/Kolkata')->format('Y-m-d')" />
        </div>
        <div class="mt-6 grid gap-4 border-t border-line-sky pt-5 sm:grid-cols-2">
            <x-ui.switch name="once_per_client" value="1" id="f-once" label="Once per client" description="A client can use the code on one order only." :checked="old('once_per_client', $coupon->once_per_client)" />
            <x-ui.switch name="is_active" value="1" id="f-active" label="Active" description="Clients can apply the code in the cart." :checked="old('is_active', $coupon->is_active)" />
        </div>
    </x-ui.card>

    <x-ui.card role="group" aria-labelledby="h-applies" :padding="false">
        <x-ui.card.header>
            <x-ui.card.title id="h-applies">Applies to</x-ui.card.title>
            <x-ui.card.description>Leave all unticked for the whole cart.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content>
            @error('applies_to.*')<p class="mb-3 text-sm font-medium text-danger">{{ $message }}</p>@enderror
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($groups as $key => $label)
                    <x-ui.checkbox name="applies_to[]" :value="$key" :id="'ap-'.$key" :label="$label" :checked="in_array($key, $selected, true)" />
                @endforeach
            </div>
        </x-ui.card.content>
    </x-ui.card>

    <div class="flex flex-wrap items-center gap-3">
        <x-ui.button variant="primary" icon="check">{{ $coupon->exists ? 'Save coupon' : 'Create coupon' }}</x-ui.button>
        <x-ui.button variant="outline" :href="route('admin.coupons')">Cancel</x-ui.button>
    </div>
</form>

@if ($coupon->exists)
    <x-ui.dialog.confirm id="del-coupon" :title="($coupon->used_count > 0 ? 'Switch off ' : 'Delete ').$coupon->code.'?'" :action="route('admin.coupons.destroy', $coupon)" method="DELETE" :confirm="$coupon->used_count > 0 ? 'Switch off' : 'Delete coupon'">
        Clients can no longer use {{ $coupon->code }}. Orders that used it keep their discount.
    </x-ui.dialog.confirm>
@endif
@endsection
