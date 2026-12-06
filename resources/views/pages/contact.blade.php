@extends('layouts.app', ['title' => 'Contact us', 'description' => 'Contact AmbitionHost sales, support and billing teams.'])

@php $c = config('ambition.contact'); @endphp

@section('content')
<x-page-hero title="Talk to a real person." :intro="$c['hours']" />

<section class="mx-auto max-w-7xl px-4 py-20">
    <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['Sales', 'Plan advice, custom quotes, GPU servers and migrations.', $c['sales_email']],
            ['Support', 'Help with an existing website, email or server.', $c['support_email']],
            ['Billing', 'Invoices, GST details, payments and refunds.', $c['billing_email']],
            ['Abuse', 'Report spam, phishing or malware on our network.', $c['abuse_email']],
        ] as [$team, $what, $email])
            <div class="card p-7">
                <h2 class="text-xl font-bold">{{ $team }}</h2>
                <p class="mt-2">{{ $what }}</p>
                <a href="mailto:{{ $email }}" class="mt-5 inline-block break-all font-semibold text-cobalt hover:underline">{{ $email }}</a>
            </div>
        @endforeach
    </div>

    @if ($c['phone'] || $c['whatsapp'])
        <div class="mt-10 flex flex-wrap gap-4">
            @if ($c['phone'])<a href="tel:{{ preg_replace('/\s+/', '', $c['phone']) }}" class="btn-outline">Call {{ $c['phone'] }}</a>@endif
            @if ($c['whatsapp'])<a href="https://wa.me/{{ preg_replace('/\D+/', '', $c['whatsapp']) }}" class="btn-outline" rel="noopener">WhatsApp us</a>@endif
        </div>
    @endif

    <div class="mt-16 rounded-[var(--radius-panel)] border border-line bg-ice p-8">
        <h2 class="text-2xl font-bold">Already a customer?</h2>
        <p class="mt-2 max-w-2xl">Log in to the client area to see your services and invoices. Checking service health first can save you a wait.</p>
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="btn-primary">Client login</a>
            <a href="{{ route('status') }}" class="btn-outline">Check service status</a>
        </div>
    </div>
</section>
@endsection
