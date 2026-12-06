{{-- Phase 1 placeholder. Phase 2 replaces this with the full high-converting homepage. --}}
@extends('layouts.app', ['title' => 'Web, Cloud & AI Hosting in India', 'description' => 'LiteSpeed NVMe hosting from an Indian data center, with UPI payments and human support.'])

@section('content')
<section class="mx-auto max-w-7xl px-4 py-20">
    <h1 class="max-w-3xl text-5xl font-bold leading-[1.05] md:text-6xl">Hosting built in India, for businesses that plan to grow.</h1>
    <p class="mt-5 max-w-xl text-lg text-ink-soft">Shared hosting from <x-price plan="shared-starter" class="font-bold text-ink" />/mo. Switch between rupees and dollars at the top of the page; every price updates instantly.</p>
    <div class="mt-8 flex flex-wrap gap-3">
        <a href="{{ route('hosting.ai') }}" class="btn-primary">Explore AI Hosting</a>
        <a href="{{ route('cart.index') }}" class="btn-outline">View cart</a>
    </div>
</section>
@endsection
