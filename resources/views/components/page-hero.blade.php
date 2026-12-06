@props(['title', 'intro' => null])
<section class="on-dark relative overflow-hidden bg-midnight">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 [background-image:linear-gradient(to_right,#1e293b_1px,transparent_1px),linear-gradient(to_bottom,#1e293b_1px,transparent_1px)] [background-size:56px_56px] [mask-image:radial-gradient(ellipse_at_top,black_30%,transparent_75%)] opacity-50"></div>
    <div class="relative mx-auto max-w-7xl px-4 py-16 md:py-20">
        <h1 class="max-w-3xl text-4xl font-bold leading-[1.05] md:text-6xl">{{ $title }}</h1>
        @if ($intro)
            <p class="mt-5 max-w-2xl text-lg leading-relaxed">{{ $intro }}</p>
        @endif
        {{ $slot }}
    </div>
</section>
