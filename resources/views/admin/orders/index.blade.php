@extends('layouts.admin', ['title' => 'Orders'])

@php $canManage = auth()->user()->hasPermission('orders.manage'); @endphp

@section('admin')
<x-ui.page-header icon="shopping-cart" tone="cobalt" title="Orders" description="Every order from the cart and from staff, with its payment and activation status.">
    <x-slot:actions>
        <form method="GET" action="{{ route('admin.orders.export') }}" class="inline-flex">
            @foreach (request()->only(['q', 'status', 'risk']) as $k => $v)
                @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <x-ui.button type="submit" variant="outline" icon="download">Export CSV</x-ui.button>
        </form>
        @if (auth()->user()->hasAnyPermission('orders.create', 'orders.manage'))
            <x-ui.button variant="primary" icon="plus" :href="route('admin.orders.create')">Add new order</x-ui.button>
        @endif
    </x-slot:actions>
</x-ui.page-header>

@include('admin.partials.search', [
    'placeholder' => 'Order number, client name or email, domain',
    'selected' => ['per_page' => (string) $perPage],
    'filters' => [
        'status' => ['Status', ['' => 'All', 'pending' => 'Pending', 'active' => 'Active', 'fraud' => 'Fraud', 'cancelled' => 'Cancelled']],
        'risk' => ['Fraud check', ['' => 'Any', 'high' => 'High risk', 'medium' => 'Medium or high']],
        'per_page' => ['Rows', $perPageOptions],
    ],
])

@if ($canManage)
    @include('admin.partials.bulk-bar', [
        'formId' => 'orders-bulk-form',
        'action' => route('admin.orders.bulk'),
        'options' => [
            'accept' => 'Accept paid orders',
            'cancel' => 'Cancel orders',
            'fraud' => 'Mark as fraud',
        ],
        'ask' => [
            'cancel' => 'Cancel the ticked orders? Their active services are cancelled too and the accounts are suspended on the server (files kept).',
            'fraud' => 'Mark the ticked orders as fraud? Their active services are cancelled too and the accounts are suspended on the server (files kept).',
        ],
        'paginator' => $orders,
        'noun' => 'orders',
        'selectAllId' => 'orders-select-all',
        'rowClass' => 'order-row-check',
    ])
@endif

<x-ui.table label="Orders" :empty="$orders->isEmpty()" empty-title="No orders match" empty-icon="shopping-cart">
    <x-slot:head>
        @if ($canManage)
            <th scope="col" class="w-10"><input type="checkbox" id="orders-select-all" aria-label="Select all orders on this page" class="size-4 rounded border-line-strong text-cobalt focus:ring-cobalt"></th>
        @endif
        <th scope="col">Order</th>
        <th scope="col">Date</th>
        <th scope="col">Client</th>
        <th scope="col">Items</th>
        <th scope="col" class="num">Total</th>
        <th scope="col">Payment</th>
        <th scope="col">Status</th>
        <th scope="col">Risk</th>
    </x-slot:head>
    @foreach ($orders as $order)
        @php
            $invoice = $order->firstInvoice();
            $items = $invoice?->billedItems()->reject(fn ($i) => $i->kind === 'discount' || ($i->meta['setup'] ?? false))->map(fn ($i) => $i->publicDescription()) ?? collect();
        @endphp
        <tr>
            @if ($canManage)
                <td>
                    <input type="checkbox" name="ids[]" value="{{ $order->id }}" form="orders-bulk-form"
                           aria-label="Select order {{ $order->number }}" class="order-row-check size-4 rounded border-line-strong text-cobalt focus:ring-cobalt">
                </td>
            @endif
            <td class="whitespace-nowrap"><a href="{{ route('admin.orders.show', $order) }}" class="font-semibold text-cobalt hover:underline">{{ $order->number }}</a>@if ($order->placed_by_id)<span class="mt-0.5 block text-xs">Placed by staff</span>@endif</td>
            <td class="whitespace-nowrap">{{ $order->created_at->timezone('Asia/Kolkata')->format('j M Y') }}<span class="block text-xs">{{ $order->created_at->timezone('Asia/Kolkata')->format('H:i') }}</span></td>
            <td class="max-w-[14rem]"><span class="block truncate font-semibold text-ink">{{ $order->user->name }}</span><span class="block truncate text-xs" title="{{ $order->user->email }}">{{ $order->user->email }}</span></td>
            <td class="min-w-48 max-w-[20rem] text-sm"><span class="line-clamp-2" title="{{ $items->implode('; ') }}">{{ \Illuminate\Support\Str::limit($items->implode('; '), 140) ?: '–' }}</span></td>
            <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$invoice?->total ?? $order->total" :currency="$order->currency" /></td>
            <td><x-status :status="$order->paymentStatus()" /></td>
            <td><x-status :status="$order->orderStatus()" /></td>
            <td><x-risk-badge :order="$order" /></td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">
        Showing <span class="font-semibold text-ink">{{ $orders->firstItem() ?? 0 }}–{{ $orders->lastItem() ?? 0 }}</span>
        of <span class="font-semibold text-ink">{{ number_format($orders->total()) }}</span> orders
    </p>
    <div>{{ $orders->links('admin.partials.pager') }}</div>
</div>
@endsection
