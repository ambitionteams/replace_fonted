{{--
    The one saturated band per page (CLAUDE.md §6): cobalt → indigo gradient, white text, two actions.
    Copy comes from config('ambition.cta.{copy}') = [title, text, primary label, secondary label]; any of them can be
    overridden with props (title, primary, secondary) or the slot (text that carries an <x-price>).
    <x-cta-band copy="shared" primary-href="#plans" :secondary-href="route('sales')" />
--}}
@props(['copy' => null, 'title' => null, 'primary' => null, 'primaryHref', 'primaryIcon' => 'arrow-right', 'secondary' => null, 'secondaryHref' => null, 'secondaryIcon' => 'message-circle', 'animated' => true])
@php
    [$cTitle, $cText, $cPrimary, $cSecondary] = array_pad($copy ? (array) config("ambition.cta.$copy", []) : [], 4, null);
    $title ??= $cTitle;
    $primary ??= $cPrimary;
    $secondary ??= $cSecondary;
    $headingId = 'cta-'.substr(md5((string) $title), 0, 6);
@endphp
<section {{ $attributes->class(['relative overflow-hidden print:hidden', 'bg-linear-to-r from-cobalt to-indigo' => ! $animated, 'grad-move' => $animated]) }} aria-labelledby="{{ $headingId }}">
    <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-32 size-96 rounded-full bg-paper/10 blur-3xl"></div>
    <div class="relative mx-auto flex max-w-7xl flex-col items-start justify-between gap-8 px-4 py-16 md:flex-row md:items-center">
        <div class="max-w-2xl">
            <h2 id="{{ $headingId }}" class="text-balance text-3xl font-bold tracking-tight text-paper md:text-4xl">{{ $title }}</h2>
            @if ($slot->isNotEmpty())
                <p class="mt-3 text-lg text-paper/90 [&_.price]:font-bold [&_.price]:text-paper">{{ $slot }}</p>
            @elseif ($cText)
                <p class="mt-3 text-lg text-paper/90">{{ $cText }}</p>
            @endif
        </div>
        <div class="flex w-full flex-wrap gap-3 sm:w-auto">
            <a href="{{ $primaryHref }}" class="inline-flex h-11 flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-paper px-6 font-semibold text-cobalt shadow-sm transition-colors hover:bg-cobalt-tint sm:flex-none">
                {{ $primary }}@if ($primaryIcon)<x-lucide :name="$primaryIcon" class="size-4.5" />@endif
            </a>
            @if ($secondary && $secondaryHref)
                <a href="{{ $secondaryHref }}" class="inline-flex h-11 flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-lg border border-paper/50 px-6 font-semibold text-paper transition-colors hover:bg-paper/10 sm:flex-none">
                    @if ($secondaryIcon)<x-lucide :name="$secondaryIcon" class="size-4.5" />@endif{{ $secondary }}
                </a>
            @endif
        </div>
    </div>
</section>
