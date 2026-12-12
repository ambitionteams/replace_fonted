{{-- Long-form text pages (legal, about). Set $title, $intro, $updated (and $cta = a key of ambition.cta) and fill section('document'). --}}
@extends('layouts.app')

@php
    $legal = [
        'legal.terms' => ['Terms of service', 'file-text'],
        'legal.privacy' => ['Privacy policy', 'shield-check'],
        'legal.refund' => ['Refund policy', 'rotate-ccw'],
        'legal.aup' => ['Acceptable use', 'scale'],
    ];
    $isLegal = request()->routeIs('legal.*');
@endphp

@section('content')
<x-page-hero :title="$title" :intro="$intro ?? null" :top="isset($art)" :badge="$isLegal ? 'Legal' : null" :badge-icon="$isLegal ? 'scale' : null">
    @isset($art)
        <x-slot:aside><x-art.legal-doc :title="$art['title'] ?? $title" :icon="$art['icon'] ?? 'file-text'" :tone="$art['tone'] ?? 'var(--color-cobalt)'" :points="$art['points'] ?? []"
            :stamp="$art['stamp'] ?? null" :stamp-icon="$art['stampIcon'] ?? 'badge-check'" :note="$art['note'] ?? null" :note-icon="$art['noteIcon'] ?? 'languages'" /></x-slot:aside>
    @endisset
    @isset($updated)
        <p class="mt-6"><x-ui.badge variant="outline" icon="calendar" class="bg-paper/80 px-3 py-1 text-sm [&_svg]:size-4 [&_svg]:text-cobalt">Last updated {{ $updated }}</x-ui.badge></p>
    @endisset
    @if ($isLegal)
        <nav aria-label="Other legal documents" class="mt-8">
            <p class="text-sm font-semibold text-ink">Our policies</p>
            <ul class="mt-3 flex flex-wrap gap-2.5">
                @foreach ($legal as $route => [$label, $icon])
                    @php $on = request()->routeIs($route); @endphp
                    <li><a href="{{ route($route) }}" @if ($on) aria-current="page" @endif @class([
                        'inline-flex items-center gap-2 rounded-full border px-3.5 py-2 text-sm font-semibold shadow-xs transition-colors',
                        'border-cobalt bg-cobalt-tint text-cobalt' => $on,
                        'border-line-sky bg-paper/90 text-ink-strong hover:border-cobalt/50 hover:text-cobalt' => ! $on,
                    ])><x-lucide :name="$icon" class="size-4" />{{ $label }}</a></li>
                @endforeach
            </ul>
            <p class="mt-6 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm"><x-lucide name="message-circle" class="size-4 text-cobalt" />Questions about a policy? <a href="{{ route('contact') }}" class="font-semibold text-cobalt hover:underline">Talk to our team</a></p>
        </nav>
    @endif
</x-page-hero>

<div class="bg-cloud py-14 md:py-20">
    <div class="mx-auto grid max-w-6xl gap-8 px-4 lg:grid-cols-[minmax(0,1fr)_17rem] lg:items-start">
        <article class="rounded-xl border border-line-sky bg-paper px-6 py-8 text-[1.0625rem] leading-relaxed text-ink-soft shadow-[var(--shadow-card)] sm:px-10 sm:py-10
                        [&_h2]:mt-10 [&_h2]:scroll-mt-24 [&_h2]:border-t [&_h2]:border-line-sky [&_h2]:pt-8 [&_h2]:text-2xl [&_h2]:font-bold [&_h2]:tracking-tight [&_h2]:text-ink [&_h2:first-child]:mt-0 [&_h2:first-child]:border-0 [&_h2:first-child]:pt-0
                        [&_h3]:mt-8 [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:text-ink
                        [&_p]:mt-4 [&_ul]:mt-4 [&_ul]:list-disc [&_ul]:space-y-2 [&_ul]:pl-6 [&_ol]:mt-4 [&_ol]:list-decimal [&_ol]:space-y-2 [&_ol]:pl-6 [&_li]:marker:text-cobalt [&_li]:break-inside-avoid
                        [&_a]:font-semibold [&_a]:text-cobalt [&_a]:underline-offset-2 hover:[&_a]:underline [&_strong]:text-ink">
            @yield('document')
        </article>

        <aside class="grid gap-4 lg:sticky lg:top-24" aria-label="{{ $isLegal ? 'Legal documents' : 'More about us' }}">
            @if ($isLegal)
                <nav aria-label="Legal documents" class="rounded-xl border border-line-sky bg-paper p-2 shadow-[var(--shadow-card)]">
                    <p class="px-3 pb-1 pt-2 text-xs font-semibold text-ink-soft">Legal</p>
                    <ul class="grid gap-0.5">
                        @foreach ($legal as $route => [$label, $icon])
                            @php $on = request()->routeIs($route); @endphp
                            <li><a href="{{ route($route) }}" @if ($on) aria-current="page" @endif @class([
                                'flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-semibold transition-colors',
                                'bg-cobalt-tint text-cobalt' => $on,
                                'text-ink-strong hover:bg-cloud hover:text-cobalt' => ! $on,
                            ])><x-lucide :name="$icon" class="size-4" />{{ $label }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif
            <div class="rounded-xl border border-line-sky bg-paper p-5 shadow-[var(--shadow-card)]">
                <span class="grid size-10 place-items-center rounded-lg bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10" aria-hidden="true"><x-lucide name="message-circle" class="size-5" /></span>
                <p class="mt-4 font-display font-semibold text-ink">Questions about this page?</p>
                <p class="mt-1 text-sm">Our team answers in plain language, in English or Hindi.</p>
                <x-ui.button :href="route('contact')" variant="outline" size="sm" class="mt-4 w-full">Contact us</x-ui.button>
            </div>
        </aside>
    </div>
</div>

@isset($cta)
    <x-cta-band :copy="$cta" :primary-href="route('home').'#plans'" :secondary-href="route('contact')" />
@endisset
@endsection
