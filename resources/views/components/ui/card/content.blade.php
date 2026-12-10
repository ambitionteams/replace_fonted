{{-- Card body. flush=true removes the side padding (tables). --}}
@props(['flush' => false])
<div data-slot="card-content" {{ $attributes->class(['min-w-0', 'px-6 pb-6' => ! $flush, 'pb-2' => $flush]) }}>{{ $slot }}</div>
