@if ($kind === 'paid')
Order {{ $summary['number'] }} has been paid. Please activate it.
@else
A new order {{ $summary['number'] }} has come in. It is not paid yet.
@endif

Client: {{ $summary['client'] }}{{ $summary['company'] ? ' ('.$summary['company'].')' : '' }}, {{ $summary['email'] }}
Status: {{ $summary['paid'] ? 'Paid' : 'Unpaid' }}
@if (! empty($summary['placed_by']))
Placed by staff: {{ $summary['placed_by'] }}
@endif

@foreach ($summary['items'] as $item)
- {{ $item }}
@endforeach
@if ($summary['discount'])
- {{ $summary['discount'] }}
@endif

Total: {{ $summary['total'] }}
@if (! empty($summary['risk']))
Fraud check: {{ ucfirst($summary['risk']['level']) }} risk ({{ $summary['risk']['score'] }}/100){{ $summary['risk']['reasons'] ? ': '.implode('; ', $summary['risk']['reasons']) : '' }}
@endif
@if ($summary['domains'])

Domains for the domain team:
@foreach ($summary['domains'] as $domain)
- {{ $domain['name'] }}: {{ $domain['action'] }}, {{ $domain['years'] }} {{ \Illuminate\Support\Str::plural('year', $domain['years']) }}
@endforeach
@if ($audience === 'domains')

Registration is done by hand: register or start the transfer at the registrar, then press "Mark active" on the domain in the admin area.
@endif
@endif
@if ($summary['link'])

Open in admin: {{ $summary['link'] }}
@endif

{{ config('ambition.brand') }} order alerts
