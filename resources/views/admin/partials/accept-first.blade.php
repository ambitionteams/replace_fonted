{{-- "Please accept the order first" with a button to that order (owner 2026-12-30). $item: a Service or Domain that is not active yet. --}}
@php
    $why = $item->status === 'active' ? null : \App\Services\Orders\OrderGate::reason($item);
    $gateOrder = $why && $item->order_id ? \App\Models\Order::find($item->order_id) : null;
@endphp
@if ($why && in_array($item->status, ['pending', 'pending_transfer'], true))
    <x-ui.alert variant="warning" class="mb-6" title="The order comes first">
        <p>{{ $why }}</p>
        @if ($gateOrder && auth()->user()->hasPermission('orders.view'))
            <x-ui.button size="sm" variant="primary" icon="shopping-cart" class="mt-3 no-underline!" :href="route('admin.orders.show', $gateOrder)">Open order {{ $gateOrder->number }}</x-ui.button>
        @endif
    </x-ui.alert>
@endif
