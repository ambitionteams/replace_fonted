@props(['items', 'title'])
@if ($items)
<section {{ $attributes->class('border-t border-line-sky bg-cloud py-20') }}>
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.6fr]">
        <div>
            <h2 class="text-3xl font-bold md:text-4xl">{{ $title }}</h2>
            <p class="mt-4 text-lg">Still unsure? Our team answers in plain language.</p>
            <a href="{{ route('contact') }}" class="btn-outline mt-6">Ask a question</a>
        </div>
        <x-faq :items="$items" />
    </div>
</section>
@push('schema')
<script type="application/ld+json">{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'FAQPage',
    'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $items),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush
@endif
