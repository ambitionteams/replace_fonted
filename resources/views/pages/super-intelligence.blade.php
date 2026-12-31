{{-- Coming soon page of the header item "Super Intelligence" (owner 2026-12-31). The dotted horizon is drawn by resources/js/horizon.js. --}}
@php $brand = config('ambition.brand'); @endphp
@extends('layouts.app', ['title' => 'Super Intelligence: Coming Soon', 'description' => 'Super Intelligence is coming soon to '.$brand.'. We are building it now, and this page is where it will open.'])

@section('content')
<section class="hero-light relative isolate flex min-h-[max(40rem,calc(100svh-7.5rem))] flex-col overflow-hidden border-b border-line-sky" aria-labelledby="si-title">
    <div aria-hidden="true" class="horizon-glow"></div>
    <div class="mx-auto w-full max-w-5xl px-4 pt-14 text-center md:pt-16">
        <h1 id="si-title" class="font-display text-balance text-5xl font-bold leading-[1.02] tracking-tight text-ink sm:text-6xl md:text-7xl">Super Intelligence is coming soon</h1>
        <p class="mx-auto mt-6 max-w-xl text-pretty text-lg leading-relaxed text-ink-soft md:text-xl">We are building something new at {{ $brand }}. It is not ready yet. When it is, it opens right here.</p>
        <div class="mt-8">
            <x-ui.button :href="route('hosting.agent')" variant="primary" size="lg" icon="bot">See AI VPS plans</x-ui.button>
            <p class="mt-3 text-sm text-ink-soft">Run your own AI agents today while you wait.</p>
        </div>
    </div>

    <div class="relative mt-6 min-h-64 flex-1" aria-hidden="true"><canvas data-horizon class="absolute inset-0 size-full"></canvas></div>
</section>
@endsection
