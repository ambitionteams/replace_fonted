@php
    $money = app(\App\Services\Pricing\PricingService::class)->format((float) ($domain->first_payment_amount ?? $domain->recurring_amount), $domain->currency, 2).' '.$domain->currency;
@endphp
Dear {{ $domain->user->name }}{{ $domain->user->company ? ' ('.$domain->user->company.')' : '' }},

@if ($action === 'transfer')
This message is to confirm that your domain transfer has been successful. The details are below:
@else
This message is to confirm that your domain purchase has been successful. The details of the domain purchase are below:
@endif

{{ $action === 'transfer' ? 'Transfer date' : 'Registration date' }}: {{ $action === 'transfer' ? now()->format('l, j F Y') : ($domain->registered_at ?? now())->format('l, j F Y') }}
Domain: {{ $domain->name }}
{{ $action === 'transfer' ? 'Period added' : 'Registration period' }}: {{ $years }} {{ \Illuminate\Support\Str::plural('year', $years) }}
Amount: {{ $money }}
@if ($domain->expires_at)
Next due date: {{ $domain->expires_at->format('l, j F Y') }}
@endif
Status: Active

To change the nameservers or DNS records, log in to your client area and open My domains.

{{ config('ambition.brand') }}
