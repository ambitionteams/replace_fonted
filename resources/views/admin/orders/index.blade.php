@extends('layouts.admin', ['title' => 'Orders'])

@section('admin')
<x-ui.page-header title="Orders" description="Every order from the cart and from staff, with its payment and activation status.">
    @if (auth()->user()->hasPermission('orders.manage'))
        <x-slot:actions><x-ui.button variant="primary" icon="plus" :href="route('admin.orders.create')">Add new order</x-ui.button></x-slot:actions>
    @endif
</x-ui.page-header>

@include('admin.partials.search', ['placeholder' => 'Order number, client name or email, domain', 'filters' => [
    'status' => ['Status', ['' => 'All', 'pending' => 'Pending', 'active' => 'Active', 'fraud' => 'Fraud', 'cancelled' => 'Cancelled']],
]])

<x-ui.table label="Orders" :empty="$orders->isEmpty()" empty-title="No orders match" empty-icon="shopping-cart">
    <x-slot:head><th scope="col">Order</th><th scope="col">Date</th><th scope="col">Client</th><th scope="col">Items</th><th scope="col" class="num">Total</th><th scope="col">Payment</th><th scope="col">Status</th></x-slot:head>
    @foreach ($orders as $order)
        @php
            $invoice = $order->firstInvoice();
            $items = $invoice?->items->reject(fn ($i) => $i->kind === 'discount' || ($i->meta['setup'] ?? false))->pluck('description') ?? collect();
        @endphp
        <tr>
            <td class="whitespace-nowrap"><a href="{{ route('admin.orders.show', $order) }}" class="font-semibold text-cobalt hover:underline">{{ $order->number }}</a>@if ($order->placed_by_id)<span class="mt-0.5 block text-xs">Placed by staff</span>@endif</td>
            <td class="whitespace-nowrap">{{ $order->created_at->format('j M Y, H:i') }}</td>
            <td class="min-w-48"><span class="block font-semibold text-ink">{{ $order->user->name }}</span><span class="block break-all text-xs">{{ $order->user->email }}</span></td>
            <td class="min-w-56 max-w-[22rem] text-sm">{{ \Illuminate\Support\Str::limit($items->implode('; '), 140) ?: '–' }}</td>
            <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$invoice?->total ?? $order->total" :currency="$order->currency" /></td>
            <td><x-status :status="$order->paymentStatus()" /></td>
            <td><x-status :status="$order->orderStatus()" /></td>
        </tr>
    @endforeach
</x-ui.table>
<div class="mt-4">{{ $orders->links('admin.partials.pager') }}</div>
@endsection
