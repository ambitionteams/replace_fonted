@php
    $docs = config('docs');
    $brand = config('ambition.brand');
    $t = fn (string $text) => str_replace(':brand', $brand, $text);
    [$categoryName, $categoryIcon, $colour] = $docs['categories'][$article['category']];
    $slugs = array_keys($docs['articles']);
    $at = array_search($slug, $slugs, true);
    $prev = $at > 0 ? $slugs[$at - 1] : null;
    $next = $slugs[$at + 1] ?? null;
    $byCategory = collect($docs['articles'])->groupBy('category', preserveKeys: true);
@endphp
@extends('layouts.app', ['title' => $t($article['title']).' · Help docs', 'description' => $t($article['summary'])])

@section('content')
<x-page-hero :title="$t($article['title'])" :intro="$t($article['summary'])" :badge="$categoryName" :badge-icon="$categoryIcon">
    <nav aria-label="Breadcrumb" class="mt-6 text-sm"><a href="{{ route('docs') }}" class="font-semibold text-cobalt hover:underline">Help docs</a> <span aria-hidden="true">/</span> {{ $categoryName }}</nav>
</x-page-hero>

<div class="border-t border-line-sky bg-paper py-12">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 lg:grid-cols-[16rem_minmax(0,1fr)]">
        <nav aria-label="All guides" class="order-2 lg:order-1">
            <div class="lg:sticky lg:top-24 grid gap-5 text-sm">
                @foreach ($docs['categories'] as $key => [$name])
                    @continue(! $byCategory->has($key))
                    <div>
                        <p class="font-semibold text-ink">{{ $name }}</p>
                        <ul class="mt-2 grid gap-0.5 border-l border-line-sky">
                            @foreach ($byCategory[$key] as $s => $a)
                                <li><a href="{{ route('docs.show', $s) }}" @if ($s === $slug) aria-current="page" @endif
                                       @class(['-ml-px block border-l-2 py-1 pl-3', 'border-cobalt font-semibold text-cobalt' => $s === $slug, 'border-transparent hover:border-line-strong hover:text-ink' => $s !== $slug])>{{ $t($a['title']) }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </nav>

        <article class="order-1 min-w-0 max-w-3xl lg:order-2">
            <div class="grid gap-5 text-[0.9375rem] leading-relaxed">
                @foreach ($article['body'] as [$type, $content])
                    @switch($type)
                        @case('h')
                            <h2 class="mt-4 font-display text-xl font-semibold text-ink">{{ $t($content) }}</h2>
                            @break
                        @case('ul')
                            <ul class="grid gap-2">
                                @foreach ($content as $item)<li class="flex gap-2.5"><x-lucide name="circle-check" class="mt-1 size-4 shrink-0 text-emerald" />{{ $t($item) }}</li>@endforeach
                            </ul>
                            @break
                        @case('steps')
                            <ol class="grid gap-3">
                                @foreach ($content as $item)
                                    <li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-cobalt-tint text-sm font-semibold text-cobalt">{{ $loop->iteration }}</span><span class="pt-0.5">{{ $t($item) }}</span></li>
                                @endforeach
                            </ol>
                            @break
                        @case('note')
                            <x-ui.alert variant="info" icon="info">{{ $t($content) }}</x-ui.alert>
                            @break
                        @case('code')
                            <div class="flex min-w-0 items-start justify-between gap-3 rounded-xl border border-line bg-ice p-4">
                                <code class="min-w-0 pt-1 font-mono text-sm break-words text-ink select-all">{{ $content }}</code>
                                <x-copy-button :value="$content" name="command" />
                            </div>
                            @break
                        @case('warn')
                            <x-ui.alert variant="warning" icon="triangle-alert">{{ $t($content) }}</x-ui.alert>
                            @break
                        @default
                            <p>{{ $t($content) }}</p>
                    @endswitch
                @endforeach
            </div>

            @if (! empty($article['links']))
                <div class="mt-8 flex flex-wrap gap-2">
                    @foreach ($article['links'] as [$label, $route])
                        @if (Route::has($route))<x-ui.button :href="route($route)" variant="outline" size="sm" icon="arrow-right">{{ $label }}</x-ui.button>@endif
                    @endforeach
                </div>
            @endif

            <nav aria-label="More guides" class="mt-10 grid gap-3 border-t border-line-sky pt-6 sm:grid-cols-2">
                @if ($prev)<a href="{{ route('docs.show', $prev) }}" class="rounded-xl border border-line-sky p-4 hover:border-cobalt/50"><span class="text-xs">Previous</span><span class="mt-1 block font-semibold text-cobalt">{{ $t($docs['articles'][$prev]['title']) }}</span></a>@else<span></span>@endif
                @if ($next)<a href="{{ route('docs.show', $next) }}" class="rounded-xl border border-line-sky p-4 text-right hover:border-cobalt/50"><span class="text-xs">Next</span><span class="mt-1 block font-semibold text-cobalt">{{ $t($docs['articles'][$next]['title']) }}</span></a>@endif
            </nav>

            <x-ui.alert variant="default" icon="life-buoy" title="Still need help?" class="mt-8">
                Open a support ticket from your client area, or reach us from the <a href="{{ route('contact') }}" class="font-semibold text-cobalt hover:underline">Contact page</a>.
            </x-ui.alert>
        </article>
    </div>
</div>
@endsection
