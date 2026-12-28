These renewal invoices reached their due date unpaid today.

@foreach ($rows as $r)
{{ $r['number'] }}: {{ $r['client'] }} ({{ $r['email'] }}), {{ $r['total'] }}, due {{ $r['due'] }}
@foreach ($r['suspended'] as $s)
- Suspended: {{ $s }}
@endforeach
@foreach ($r['failed'] as $s)
- Could not suspend, check the server: {{ $s }}
@endforeach
@foreach ($r['waiting'] ?? [] as $s)
- Service renewal unpaid: {{ $s }} (not suspended, follow up with the client)
@endforeach
@foreach ($r['domains'] as $d)
- Domain renewal unpaid: {{ $d }} (not suspended, follow up with the client)
@endforeach
@if ($r['link'])
  {{ $r['link'] }}
@endif

@endforeach
{{ config('ambition.brand') }} billing automation
