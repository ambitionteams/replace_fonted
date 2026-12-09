{{ $headline }}

@foreach ($lines as $line)
{{ $line }}
@endforeach
@if ($link)

Open in admin: {{ $link }}
@endif

{{ config('ambition.brand') }} domain team alerts
