{{-- Card title (h2 by default; `as` changes the heading level). --}}
@props(['as' => 'h2'])
<{{ $as }} data-slot="card-title" {{ $attributes->class('font-display text-lg font-semibold leading-tight text-ink') }}>{{ $slot }}</{{ $as }}>
