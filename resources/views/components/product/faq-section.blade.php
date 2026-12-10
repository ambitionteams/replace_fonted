{{-- FAQ band: heading + contact prompt on the left, accordion on the right, plus FAQPage JSON-LD. --}}
@props(['items', 'title', 'surface' => 'bg-cloud'])
@if ($items)
@php $faqId = 'faq-'.substr(md5($title), 0, 6); @endphp
<section {{ $attributes->class(['border-t border-line-sky py-20 md:py-24', $surface]) }} aria-labelledby="{{ $faqId }}">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 lg:grid-cols-[1fr_1.6fr] lg:gap-14 [&>*]:min-w-0">
        <div class="lg:sticky lg:top-28 lg:self-start">
            <x-section-heading :id="$faqId" :title="$title" intro="Still unsure? Our team answers in plain language." />
            <x-ui.button :href="route('contact')" variant="outline" icon="message-circle" class="mt-6">Ask a question</x-ui.button>
        </div>
        <x-faq :items="$items" />
    </div>
</section>
@push('schema')
<script type="application/ld+json">{!! \App\Support\JsonLd::encode([
    '@type' => 'FAQPage',
    'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $items),
]) !!}</script>
@endpush
@endif
