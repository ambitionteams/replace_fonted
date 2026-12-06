@extends('layouts.admin', ['title' => 'Coupons'])

@section('admin')
<div class="flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">Coupons</h1>
        <p class="mt-1 max-w-3xl">Promo codes clients enter in the cart. A code takes money off the first invoice only, before GST; renewals bill at the normal rate.</p>
    </div>
    <a href="{{ route('admin.coupons.create') }}" class="btn-primary"><x-lucide name="plus" class="size-4" />New coupon</a>
</div>

<div class="card relative mt-8 overflow-x-auto p-2">
    <table class="data-table w-full min-w-[48rem]">
        <caption class="sr-only">Coupons</caption>
        <thead><tr><th scope="col">Code</th><th scope="col">Discount</th><th scope="col">Applies to</th><th scope="col">Used</th><th scope="col">Expires</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
            @forelse ($coupons as $coupon)
                @php
                    $status = ! $coupon->is_active ? 'inactive'
                        : ($coupon->expires_at?->isPast() ? 'expired'
                        : ($coupon->max_uses !== null && $coupon->used_count >= $coupon->max_uses ? 'closed' : 'active'));
                @endphp
                <tr>
                    <td><span class="font-mono font-semibold text-ink">{{ $coupon->code }}</span>@if ($coupon->description)<span class="block text-sm">{{ $coupon->description }}</span>@endif</td>
                    <td>{{ $coupon->label() }}@if ($coupon->min_subtotal)<span class="block text-sm">Min. <x-money :amount="$coupon->min_subtotal" :currency="$coupon->currency" /></span>@endif</td>
                    <td>{{ $coupon->applies_to ? implode(', ', $coupon->applies_to) : 'Whole cart' }}</td>
                    <td>{{ $coupon->used_count }}{{ $coupon->max_uses !== null ? ' / '.$coupon->max_uses : '' }}</td>
                    <td>{{ $coupon->expires_at?->format('j M Y') ?? 'Never' }}</td>
                    <td><x-status :status="$status" /></td>
                    <td><div class="flex justify-end"><a href="{{ route('admin.coupons.edit', $coupon) }}" class="btn-outline px-3 py-1.5 text-sm">Edit<span class="sr-only"> {{ $coupon->code }}</span></a></div></td>
                </tr>
            @empty
                <tr><td colspan="7">No coupons yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
