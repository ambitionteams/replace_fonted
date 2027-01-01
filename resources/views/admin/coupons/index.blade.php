@extends('layouts.admin', ['title' => 'Coupons'])

@section('admin')
<x-ui.page-header icon="ticket-percent" tone="rose" title="Coupons" description="Promo codes clients enter in the cart. A code takes money off the first invoice only, before GST; renewals bill at the normal rate.">
    <x-slot:actions>@can('coupons.manage')<x-ui.button variant="primary" icon="plus" :href="route('admin.coupons.create')">New coupon</x-ui.button>@endcan</x-slot:actions>
</x-ui.page-header>

<x-ui.table label="Coupons" :empty="$coupons->isEmpty()" empty-title="No coupons yet" empty-text="Create a code for a sale or a partner." empty-icon="ticket-percent">
    <x-slot:emptyState>
        <x-ui.empty-state icon="ticket-percent" title="Start your first promotion" description="No coupons yet. Create a code for a sale or a partner." class="border-0 shadow-none">
            @can('coupons.manage')<x-ui.button variant="primary" icon="plus" :href="route('admin.coupons.create')">New coupon</x-ui.button>@endcan
        </x-ui.empty-state>
    </x-slot:emptyState>
    <x-slot:head><th scope="col">Code</th><th scope="col">Discount</th><th scope="col">Applies to</th><th scope="col" class="num">Used</th><th scope="col">Expires</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    @foreach ($coupons as $coupon)
        @php
            $status = ! $coupon->is_active ? 'inactive'
                : ($coupon->expires_at?->isPast() ? 'expired'
                : ($coupon->max_uses !== null && $coupon->used_count >= $coupon->max_uses ? 'closed' : 'active'));
        @endphp
        <tr>
            <td><x-ui.badge variant="outline" class="font-mono text-sm">{{ $coupon->code }}</x-ui.badge>@if ($coupon->description)<span class="mt-1 block text-xs">{{ $coupon->description }}</span>@endif</td>
            <td><span class="font-semibold text-ink">{{ $coupon->label() }}</span>@if ($coupon->min_subtotal)<span class="block text-xs">Min. <x-money :amount="$coupon->min_subtotal" :currency="$coupon->currency" /></span>@endif</td>
            <td class="text-sm">{{ $coupon->applies_to ? implode(', ', $coupon->applies_to) : 'Whole cart' }}</td>
            <td class="num">{{ $coupon->used_count }}{{ $coupon->max_uses !== null ? ' / '.$coupon->max_uses : '' }}</td>
            <td class="whitespace-nowrap">{{ $coupon->expires_at?->timezone('Asia/Kolkata')->format('j M Y') ?? 'Never' }}</td>
            <td><x-status :status="$status" /></td>
            <td class="text-right">@can('coupons.manage')<x-ui.button variant="outline" size="sm" icon="pencil" :href="route('admin.coupons.edit', $coupon)">Edit<span class="sr-only"> {{ $coupon->code }}</span></x-ui.button>@endcan</td>
        </tr>
    @endforeach
</x-ui.table>
@endsection
