@props(['title', 'intro' => null, 'aside' => null])
<section class="on-dark relative overflow-hidden bg-midnight">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 [background-image:linear-gradient(to_right,#1e293b_1px,transparent_1px),linear-gradient(to_bottom,#1e293b_1px,transparent_1px)] [background-size:56px_56px] [mask-image:radial-gradient(ellipse_at_30%_0%,black_25%,transparent_72%)] opacity-50"></div>
    @if ($aside)
        <div aria-hidden="true" class="pointer-events-none absolute -right-40 -top-40 size-[34rem] rounded-full bg-cobalt/20 blur-[120px]"></div>
    @endif
    <div @class(['relative mx-auto max-w-7xl px-4 py-16 md:py-20', 'grid items-center gap-12 lg:grid-cols-[1.1fr_1fr] [&>*]:min-w-0' => $aside])>
        <div>
            <h1 class="max-w-3xl text-4xl font-bold leading-[1.04] md:text-[3.6rem]">{{ $title }}</h1>
            @if ($intro)
                <p class="mt-5 max-w-2xl text-lg leading-relaxed">{{ $intro }}</p>
            @endif
            {{ $slot }}
        </div>
        @if ($aside)
            <div class="w-full">{{ $aside }}</div>
        @endif
    </div>
</section>
