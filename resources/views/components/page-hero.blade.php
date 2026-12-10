{{-- Inner-page hero on the light canvas (hero-light + hero-grid). title, intro, optional badge (sentence-case pill
     above the title, e.g. "New"), optional aside slot (illustration, form, mock-up). Slot = actions under the intro. --}}
@props(['title', 'intro' => null, 'aside' => null, 'badge' => null, 'badgeIcon' => null])
<section class="hero-light relative overflow-hidden border-b border-line-sky">
    <div aria-hidden="true" class="hero-grid pointer-events-none absolute inset-0"></div>
    @if ($aside)
        <div aria-hidden="true" class="pointer-events-none absolute -right-40 -top-40 size-[34rem] rounded-full bg-indigo/10 blur-[120px]"></div>
    @endif
    <div @class(['relative mx-auto max-w-7xl px-4 py-14 md:py-20', 'grid items-center gap-12 lg:grid-cols-[1.1fr_1fr] [&>*]:min-w-0' => $aside])>
        <div>
            @if ($badge)
                <x-ui.badge variant="outline" :icon="$badgeIcon" class="mb-5 bg-paper/80 px-3 py-1 text-sm shadow-xs backdrop-blur [&_svg]:size-4 [&_svg]:text-cobalt">{{ $badge }}</x-ui.badge>
            @endif
            <h1 class="max-w-3xl text-balance text-4xl font-bold leading-[1.05] tracking-tight sm:text-5xl md:text-[3.5rem]">{{ $title }}</h1>
            @if ($intro)
                <p class="mt-5 max-w-2xl text-pretty text-lg leading-relaxed text-ink-soft">{{ $intro }}</p>
            @endif
            {{ $slot }}
        </div>
        @if ($aside)
            <div class="w-full">{{ $aside }}</div>
        @endif
    </div>
</section>
