{{-- Inner-page hero on the light canvas (hero-light + hero-grid). title, intro, optional badge (sentence-case pill
     above the title, e.g. "New"), optional aside slot (illustration, form, mock-up). Slot = actions under the intro. --}}
@props(['title', 'intro' => null, 'aside' => null, 'badge' => null, 'badgeIcon' => null, 'center' => false, 'top' => false]) {{-- top: text column starts level with the top of a tall aside --}} {{-- center: centred column (search pages) --}}
<section class="hero-light relative overflow-hidden border-b border-line-sky">
    <div aria-hidden="true" class="aurora"><span></span><span></span><span></span><span></span></div>
    <div aria-hidden="true" class="hero-grid pointer-events-none absolute inset-0"></div>
    <div @class(['relative mx-auto px-4 py-14', 'max-w-7xl' => ! $center, 'max-w-5xl text-center' => $center, 'grid gap-12 lg:grid-cols-[1.1fr_1fr] [&>*]:min-w-0' => $aside && ! $center, 'items-center' => $aside && ! $center && ! $top, 'items-start' => $aside && ! $center && $top, 'md:py-16' => $top, 'md:py-20' => ! $top])>
        <div @class(['lg:pt-14' => $top && $aside])>
            @if ($badge)
                <x-ui.badge variant="outline" :icon="$badgeIcon" class="mb-5 bg-paper/80 px-3 py-1 text-sm shadow-xs backdrop-blur [&_svg]:size-4 [&_svg]:text-cobalt">{{ $badge }}</x-ui.badge>
            @endif
            <h1 @class(['text-balance text-4xl font-bold leading-[1.05] tracking-tight sm:text-5xl md:text-[3.5rem]', 'max-w-3xl' => ! $center, 'mx-auto max-w-4xl' => $center])>{{ $title }}</h1>
            @if ($intro)
                <p @class(['mt-5 max-w-2xl text-pretty text-lg leading-relaxed text-ink-soft', 'mx-auto' => $center])>{{ $intro }}</p>
            @endif
            {{ $slot }}
        </div>
        @if ($aside)
            <div class="w-full">{{ $aside }}</div>
        @endif
    </div>
</section>
