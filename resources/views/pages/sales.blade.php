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
            <a href="{{ $waUrl }}" class="btn-primary" target="_blank" rel="noopener"><x-lucide name="message-circle" class="size-4" />Chat on WhatsApp</a>
        @endif
        <a href="{{ route('contact') }}" class="{{ $waUrl ? 'btn-outline' : 'btn-primary' }}">Send us a message</a>
    </div>
</x-page-hero>

<section class="bg-cloud py-20" aria-labelledby="reach-title">
    <div class="mx-auto grid max-w-7xl gap-6 px-4 md:grid-cols-3">
        <h2 id="reach-title" class="sr-only">Ways to reach sales</h2>
        <div class="card p-6">
            <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="clock" /></span>
            <h3 class="mt-4 text-xl font-bold">Business hours</h3>
            <p class="mt-2">{{ $copy['hours'] }}</p>
        </div>
        <div class="card p-6">
            <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="mail" /></span>
            <h3 class="mt-4 text-xl font-bold">Email</h3>
            <p class="mt-2"><a href="mailto:{{ config('ambition.contact.sales_email') }}" class="font-semibold text-cobalt hover:underline">{{ config('ambition.contact.sales_email') }}</a></p>
        </div>
        <div class="card p-6">
            <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="tag" /></span>
            <h3 class="mt-4 text-xl font-bold">Current offers</h3>
            <p class="mt-2"><a href="{{ route('offers') }}" class="font-semibold text-cobalt hover:underline">See domain deals</a></p>
        </div>
    </div>
</section>

<section class="bg-paper py-20" aria-labelledby="notes-title">
    <div class="mx-auto max-w-7xl px-4">
        <h2 id="notes-title" class="text-3xl font-bold md:text-4xl">Good to know before you contact us</h2>
        <ul class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($copy['notes'] as [$icon, $what, $note])
                <li class="card p-6">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                    <h3 class="mt-4 text-xl font-bold">{{ $what }}</h3>
                    <p class="mt-2">{{ $note }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endsection
