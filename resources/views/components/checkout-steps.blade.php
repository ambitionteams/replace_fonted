@props(['current'])
@php $steps = ['cart' => 'Cart', 'address' => 'Billing address', 'review' => 'Review and pay']; $reached = true; @endphp
<ol class="flex flex-wrap items-center gap-2 text-sm" aria-label="Checkout steps">
    @foreach ($steps as $key => $label)
        @php $isCurrent = $key === $current; @endphp
        <li class="flex items-center gap-2">
            <span @if ($isCurrent) aria-current="step" @endif class="inline-flex items-center gap-2 rounded-full px-3 py-1 font-semibold {{ $isCurrent ? 'bg-cobalt text-paper' : ($reached ? 'bg-cobalt-tint text-cobalt' : 'bg-paper text-ink-soft') }}">
                @if ($reached && ! $isCurrent)<x-lucide name="check" class="size-3.5" />@endif{{ $label }}
            </span>
            @if (! $loop->last)<x-lucide name="chevron-right" class="size-4 text-ink-soft" />@endif
        </li>
        @php if ($isCurrent) { $reached = false; } @endphp
    @endforeach
</ol>
