{{-- Long-form text pages (legal, about). Set $title, $intro, $updated and fill section('document'). --}}
@extends('layouts.app')

@section('content')
<x-page-hero :title="$title" :intro="$intro ?? null">
    @isset($updated)<p class="mt-6 text-sm">Last updated {{ $updated }}</p>@endisset
</x-page-hero>
<article class="mx-auto max-w-3xl px-4 py-16 text-[1.0625rem] leading-relaxed text-ink-soft
                [&_h2]:mt-12 [&_h2]:text-2xl [&_h2]:font-bold [&_h2]:text-ink
                [&_p]:mt-4 [&_ul]:mt-4 [&_ul]:list-disc [&_ul]:space-y-2 [&_ul]:pl-6
                [&_a]:font-semibold [&_a]:text-cobalt [&_a]:underline-offset-2 hover:[&_a]:underline [&_strong]:text-ink">
    @yield('document')
</article>
@endsection
