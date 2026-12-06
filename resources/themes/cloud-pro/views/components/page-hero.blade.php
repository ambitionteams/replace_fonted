{{-- Cloud Pro inner-page hero: title and intro in a framed panel, aside beside it. Same props as the default page-hero. --}}
@props(['title', 'intro' => null, 'aside' => null])
<section class="hero-light relative overflow-hidden border-b border-line-sky" data-theme="cloud-pro">
    <div aria-hidden="true" class="hero-grid pointer-events-none absolute inset-0"></div>
    <div @class(['relative mx-auto max-w-7xl px-4 py-12 md:py-16', 'grid items-center gap-10 lg:grid-cols-[1fr_1fr] [&>*]:min-w-0' => $aside])>
        <div @class(['rounded-[var(--radius-panel)] border border-line-sky bg-paper/80 p-6 shadow-[var(--shadow-card)] backdrop-blur sm:p-9', 'mx-auto max-w-4xl text-center' => ! $aside])>
            <h1 class="text-4xl font-bold leading-[1.06] md:text-5xl">{{ $title }}</h1>
            @if ($intro)
                <p @class(['mt-4 text-lg leading-relaxed text-ink-soft', 'mx-auto max-w-2xl' => ! $aside])>{{ $intro }}</p>
            @endif
            {{ $slot }}
        </div>
        @if ($aside)
            <div class="w-full">{{ $aside }}</div>
        @endif
    </div>
</section>
