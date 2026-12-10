{{-- Checkout progress: Cart → Billing address → Review and pay. A real sequence, so the steps are numbered. --}}
@props(['current'])
@php $steps = ['cart' => 'Cart', 'address' => 'Billing address', 'review' => 'Review and pay']; $reached = true; @endphp
<ol {{ $attributes->class('flex flex-wrap items-center gap-x-2 gap-y-2 text-sm') }} aria-label="Checkout steps">
    @foreach ($steps as $key => $label)
        @php $isCurrent = $key === $current; $done = $reached && ! $isCurrent; @endphp
        <li class="flex items-center gap-2">
            <span @if ($isCurrent) aria-current="step" @endif @class([
                'inline-flex h-8 items-center gap-2 rounded-full pl-1 pr-3 font-semibold',
                'bg-paper text-ink shadow-xs ring-1 ring-cobalt' => $isCurrent,
                'bg-paper/70 text-cobalt ring-1 ring-line-sky' => $done,
                'text-ink-soft' => ! $isCurrent && ! $done,
            ])>
                <span @class([
                    'grid size-6 place-items-center rounded-full text-xs font-bold',
                    'bg-linear-to-r from-cobalt to-indigo text-paper' => $isCurrent,
                    'bg-cobalt-tint text-cobalt' => $done,
                    'bg-paper text-ink-soft ring-1 ring-line-strong' => ! $isCurrent && ! $done,
                ])>@if ($done)<x-lucide name="check" class="size-3.5" /><span class="sr-only">Done: </span>@else{{ $loop->iteration }}@endif</span>
                {{ $label }}
            </span>
            @if (! $loop->last)<span @class(['h-px w-6 sm:w-10', 'bg-cobalt/40' => $done, 'bg-line-strong' => ! $done]) aria-hidden="true"></span>@endif
        </li>
        @php if ($isCurrent) { $reached = false; } @endphp
    @endforeach
</ol>
