@php
    $copy = config('ambition.sales');
    $wa = config('ambition.contact.sales_whatsapp');
    $waUrl = $wa ? 'https://wa.me/'.preg_replace('/\D/', '', $wa).'?text='.rawurlencode('Hello Sales Team,') : null;
@endphp
@extends('layouts.app', ['title' => 'Contact Sales: Offers on Hosting, VPS and Domains', 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <div class="mt-8 flex flex-wrap gap-3">
        @if ($waUrl)
            <x-ui.button :href="$waUrl" variant="primary" size="lg" icon="message-circle" target="_blank" rel="noopener">Chat on WhatsApp</x-ui.button>
        @endif
        <x-ui.button :href="route('contact')" :variant="$waUrl ? 'outline' : 'primary'" size="lg" icon="mail">Send us a message</x-ui.button>
    </div>
</x-page-hero>

<section class="border-b border-line-sky bg-cloud py-20 md:py-24" aria-labelledby="reach-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="reach-title" title="Ways to reach sales" />
        <ul class="mt-12 grid gap-5 md:grid-cols-3">
            <x-feature-card icon="clock" title="Business hours">{{ $copy['hours'] }}</x-feature-card>
            <x-feature-card icon="mail" title="Email" tone="indigo">
                <a href="mailto:{{ config('ambition.contact.sales_email') }}" class="font-semibold text-cobalt [overflow-wrap:anywhere] hover:underline">{{ config('ambition.contact.sales_email') }}</a>
            </x-feature-card>
            <x-feature-card icon="tag" title="Current offers" tone="emerald">
                <a href="{{ route('offers') }}" class="inline-flex items-center gap-1.5 font-semibold text-cobalt hover:underline">See domain deals<x-lucide name="arrow-right" class="size-4" /></a>
            </x-feature-card>
        </ul>
    </div>
</section>

<section class="bg-paper py-20 md:py-24" aria-labelledby="notes-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="notes-title" title="Good to know before you contact us" />
        <ul class="mt-12 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($copy['notes'] as [$icon, $what, $note])
                <x-feature-card :icon="$icon" :title="$what">{{ $note }}</x-feature-card>
            @endforeach
        </ul>
    </div>
</section>

<x-cta-band copy="sales" :primary-href="route('contact')" primary-icon="mail" :secondary-href="route('offers')" secondary-icon="tag" />
@endsection
