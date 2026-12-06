@props(['status'])
@php [$label, $class] = \App\Support\Status::pill((string) $status); @endphp
<span {{ $attributes->class($class) }}><span class="pill-dot" aria-hidden="true"></span>{{ $label }}</span>
