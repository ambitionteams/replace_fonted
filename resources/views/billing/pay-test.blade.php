@extends('layouts.app', ['title' => 'Test payment', 'noindex' => true])

@section('content')
<section class="hero-light relative overflow-hidden px-4 py-16 sm:py-20">
    <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="card relative mx-auto max-w-md p-6 text-center sm:p-8">
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-amber-tint text-amber-strong"><x-lucide name="flask-conical" class="size-6" /></span>
        <h1 class="mt-4 text-2xl font-bold">Test payment</h1>
        <p class="mt-2">Simulated gateway for development. No money moves. It is switched off in production.</p>
        <p class="mt-6 text-sm">{{ $invoice->displayNumber() }}</p>
        <p class="text-3xl font-bold text-ink"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></p>
        <div class="mt-8 grid gap-3">
            <form method="POST" action="{{ route('invoices.test.complete', $invoice) }}">@csrf<input type="hidden" name="outcome" value="success"><button class="btn-primary w-full"><x-lucide name="circle-check" class="size-4" />Simulate a successful payment</button></form>
            <form method="POST" action="{{ route('invoices.test.complete', $invoice) }}">@csrf<input type="hidden" name="outcome" value="failure"><button class="btn-outline w-full">Simulate a failed payment</button></form>
        </div>
        <a href="{{ route('dashboard.invoices.show', $invoice) }}" class="mt-6 inline-block text-sm font-semibold text-cobalt hover:underline">Cancel and go to the invoice</a>
    </div>
</section>
@endsection
