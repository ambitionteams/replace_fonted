{{-- Fraud check result of an order (App\Services\Orders\FraudCheck): low / medium / high with the score; nothing when not checked. --}}
@props(['order'])
@php $level = $order->riskLevel(); @endphp
@if ($level !== 'none')
    <x-ui.badge :variant="['high' => 'danger', 'medium' => 'warning', 'low' => 'success'][$level]" dot
        :title="$order->risk_reasons ? implode('; ', $order->risk_reasons) : 'No warning signs'" {{ $attributes }}>{{ ucfirst($level) }} {{ $order->risk_score }}</x-ui.badge>
@else
    <span class="text-xs">–</span>
@endif
