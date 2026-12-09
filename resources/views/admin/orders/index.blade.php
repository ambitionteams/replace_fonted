@extends('layouts.admin', ['title' => 'Orders'])

@section('admin')
<div class="flex flex-wrap items-center justify-between gap-4">
    <h1 class="text-3xl font-bold">Orders</h1>
    @if (auth()->user()->hasPermission('orders.manage'))
        <a href="{{ route('admin.orders.create') }}" class="btn-primary"><x-lucide name="plus" class="size-4" />Add new order</a>
    @endif
</div>
@include('admin.partials.search', ['placeholder' => 'Order number, client name or email, domain', 'filters' => [
    'status' => ['Status', ['' => 'All', 'pending' => 'Pending', 'active' => 'Active', 'fraud' => 'Fraud', 'cancelled' => 'Cancelled']],
]])

<div class="card mt-6 overflow-x-auto p-2">
    <table class="data-table w-full min-w-[56rem]">
        <caption class="sr-only">Orders</caption>
        <thead><tr><th scope="col">Order</th><th scope="col">Date</th><th scope="col">Client</th><th scope="col">Items</th><th scope="col">Total</th><th scope="col">Payment</th><th scope="col">Status</th></tr></thead>
        <tbody>
            @forelse ($orders as $order)
                @php
                    $invoice = $order->firstInvoice();
                    $items = $invoice?->items->reject(fn ($i) => $i->kind === 'discount' || ($i->meta['setup'] ?? false))->pluck('description') ?? collect();
                @endphp
                <tr>
                    <td><a href="{{ route('admin.orders.show', $order) }}" class="font-semibold text-cobalt hover:underline">{{ $order->number }}</a>@if ($order->placed_by_id)<span class="mt-0.5 block text-xs">Placed by staff</span>@endif</td>
                    <td class="whitespace-nowrap">{{ $order->created_at->format('j M Y, H:i') }}</td>
                    <td class="min-w-0"><span class="block font-semibold text-ink">{{ $order->user->name }}</span><span class="block break-all text-sm">{{ $order->user->email }}</span></td>
                    <td class="max-w-[22rem] text-sm">{{ \Illuminate\Support\Str::limit($items->implode('; '), 140) ?: '–' }}</td>
                    <td><x-money :amount="$invoice?->total ?? $order->total" :currency="$order->currency" /></td>
                    <td><x-status :status="$order->paymentStatus()" /></td>
                    <td><x-status :status="$order->orderStatus()" /></td>
                </tr>
            @empty
                <tr><td colspan="7">No orders match.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $orders->links('admin.partials.pager') }}
@endsection
