@extends('layouts.app', ['title' => 'Help docs', 'description' => 'Guides for '.config('ambition.brand').' clients: your account, billing and invoices, domains, cPanel hosting, business email, VPS and support.'])

@php
    $docs = config('docs');
    $brand = config('ambition.brand');
    $byCategory = collect($docs['articles'])->groupBy('category', preserveKeys: true);
@endphp

@section('content')
<x-page-hero title="Help docs" :intro="'Step-by-step guides for everything you can do in your '.$brand.' account: billing, domains, hosting, email and servers.'" badge="Help centre" badge-icon="book-open" />

<section class="border-t border-line-sky bg-cloud py-14 md:py-16" aria-label="Guides by topic">
    <div class="mx-auto grid max-w-7xl gap-6 px-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($docs['categories'] as $key => [$name, $icon, $colour])
            @continue(! $byCategory->has($key))
            <article class="tile p-6" style="--tile: {{ $colour }}" aria-labelledby="cat-{{ $key }}">
                <div class="flex items-center gap-3">
                    <span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                    <h2 id="cat-{{ $key }}" class="font-display text-lg font-semibold text-ink">{{ $name }}</h2>
                </div>
                <ul class="mt-4 grid gap-1">
                    @foreach ($byCategory[$key] as $slug => $article)
                        <li>
                            <a href="{{ route('docs.show', $slug) }}" class="group block rounded-lg px-2 py-2 hover:bg-paper">
                                <span class="flex items-center gap-1.5 font-semibold text-cobalt group-hover:underline">{{ str_replace(':brand', $brand, $article['title']) }}<x-lucide name="arrow-right" class="size-3.5 shrink-0" /></span>
                                <span class="mt-0.5 block text-sm">{{ str_replace(':brand', $brand, $article['summary']) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </article>
        @endforeach
    </div>
</section>

<section class="bg-paper py-14" aria-labelledby="docs-help">
    <div class="mx-auto flex max-w-4xl flex-col items-start gap-4 px-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 id="docs-help" class="font-display text-xl font-semibold text-ink">Didn't find your answer?</h2>
            <p class="mt-1">Our team answers support tickets around the clock.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <x-ui.button :href="route('dashboard.tickets.create')" variant="primary" icon="ticket">Open a ticket</x-ui.button>
            <x-ui.button :href="route('contact')" variant="outline" icon="headset">Contact us</x-ui.button>
        </div>
    </div>
</section>
@endsection
