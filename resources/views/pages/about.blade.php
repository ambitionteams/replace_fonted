@php
    $about = config('ambition.about');
    $brand = config('ambition.brand');
    $c = config('ambition.contact');
    $fill = fn (string $text) => strtr($text, [':brand' => $brand, ':clients' => config('ambition.trust.clients'), ':uptime' => trim(str_ireplace('uptime', '', (string) config('ambition.trust.uptime')))]);
    $supportWa = \App\Support\Phone::whatsapp($c['whatsapp'], 'Hello Support Team,');
    $salesWa = \App\Support\Phone::whatsapp($c['sales_whatsapp'], 'Hello Sales Team,');
@endphp
@extends('layouts.app', [
    'title' => 'About '.$brand,
    'description' => $brand.' is a web hosting company with servers in India, the USA, Canada and Europe, serving '.config('ambition.trust.clients').' clients with 24/7 support.',
])

@section('content')
<x-page-hero :title="'About '.$brand" intro="We run fast, secure hosting for businesses that want a host they can actually talk to." :badge="$about['since_label']" badge-icon="rocket">
    <div class="mt-8 flex flex-wrap gap-3">
        <x-ui.button :href="route('home').'#plans'" variant="primary" size="lg" icon="server">See hosting plans</x-ui.button>
        <x-ui.button :href="route('contact')" variant="outline" size="lg" icon="message-circle">Contact us</x-ui.button>
    </div>
    <x-slot:aside><x-art.about-network /></x-slot:aside>
</x-page-hero>

{{-- Facts strip --}}
<section class="border-b border-line-sky bg-paper py-10" aria-label="{{ $brand }} in numbers">
    <ul class="mx-auto grid max-w-7xl grid-cols-2 gap-4 px-4 lg:grid-cols-4">
        @foreach ($about['facts'] as [$icon, $value, $label])
            <li class="tile feature-tile flex items-center gap-4 p-5">
                <span class="tile-chip"><x-lucide :name="$icon" class="size-5" /></span>
                <span class="min-w-0">
                    <span class="block font-display text-2xl font-bold tracking-tight text-ink">{{ $fill($value) }}</span>
                    <span class="block text-sm">{{ $label }}</span>
                </span>
            </li>
        @endforeach
    </ul>
</section>

{{-- Story --}}
<section class="bg-cloud py-20 md:py-24" aria-labelledby="story-title">
    <div class="mx-auto grid max-w-7xl items-center gap-12 px-4 lg:grid-cols-2 [&>*]:min-w-0">
        <div>
            <x-section-heading id="story-title" title="Our story and commitment" />
            <div class="mt-6 space-y-4 text-lg leading-relaxed">
                @foreach ($about['story'] as $i => $line)
                    <p @class(['font-semibold text-ink' => $i === 0])>{{ $fill($line) }}</p>
                @endforeach
            </div>
            <x-ui.button :href="route('register')" variant="primary" size="lg" icon="user-plus" class="mt-8">Join us now</x-ui.button>
        </div>
        <ul class="grid gap-4 sm:grid-cols-2">
            @foreach ($about['values'] as [$icon, $title, $text])
                <x-feature-card :icon="$icon" :title="$title">{{ $text }}</x-feature-card>
            @endforeach
        </ul>
    </div>
</section>

{{-- Why choose us --}}
<section class="bg-paper py-20 md:py-24" aria-labelledby="why-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="why-title" :title="'Why choose '.$brand.'?'" intro="Core features that make our service stand out." align="center" />
        <ul class="mt-12 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($about['reasons'] as [$icon, $title, $text])
                <x-feature-card :icon="$icon" :title="$title">{{ $text }}</x-feature-card>
            @endforeach
        </ul>
    </div>
</section>

{{-- Connect --}}
<section class="border-t border-line-sky bg-cloud py-20 md:py-24" aria-labelledby="connect-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="connect-title" title="Connect with us" intro="Our team gives 24/7 help by ticket and email, and fast answers on WhatsApp." align="center" />
        <ul class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @if ($supportWa)
                <x-feature-card icon="message-circle" title="WhatsApp support" tone="emerald" :href="$supportWa">{{ \App\Support\Phone::display($c['whatsapp']) }}<br>{{ $c['chat_hours'] }}</x-feature-card>
            @endif
            @if ($salesWa)
                <x-feature-card icon="messages-square" title="WhatsApp sales" tone="rose" :href="$salesWa">{{ \App\Support\Phone::display($c['sales_whatsapp']) }}<br>{{ config('ambition.sales.hours') }}</x-feature-card>
            @endif
            <x-feature-card icon="ticket" title="Support ticket" tone="cobalt" :href="route('dashboard.tickets.create')">Open a ticket in your client area, 24/7. You sign in first.</x-feature-card>
            <x-feature-card icon="mail" title="Email support" tone="violet" :href="'mailto:'.$c['support_email']"><span class="[overflow-wrap:anywhere]">{{ $c['support_email'] }}</span></x-feature-card>
        </ul>
    </div>
</section>

<x-cta-band copy="about" :primary-href="route('home').'#plans'" :secondary-href="route('contact')" />
@endsection
