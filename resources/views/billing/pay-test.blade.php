@extends('layouts.app', ['title' => 'Test payment', 'noindex' => true])

@section('content')
<x-auth-shell title="Test payment" description="Simulated gateway for development. No money moves. It is switched off in production." icon="flask-conical" icon-tone="amber" :aside="false" center>
    <div class="mt-6 rounded-xl border border-line-sky bg-cloud px-5 py-4">
        <p class="text-sm">{{ $invoice->displayNumber() }}</p>
        <p class="mt-1 font-display text-3xl font-bold tracking-tight text-ink"><x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></p>
    </div>
    <div class="mt-6 grid gap-3">
        <form method="POST" action="{{ route('invoices.test.complete', $invoice) }}">@csrf<input type="hidden" name="outcome" value="success"><x-ui.button variant="primary" size="lg" icon="circle-check" class="w-full">Simulate a successful payment</x-ui.button></form>
        <form method="POST" action="{{ route('invoices.test.complete', $invoice) }}">@csrf<input type="hidden" name="outcome" value="failure"><x-ui.button variant="outline" size="lg" icon="circle-x" class="w-full">Simulate a failed payment</x-ui.button></form>
    </div>
    <x-slot:footer><a href="{{ route('dashboard.invoices.show', $invoice) }}" class="font-semibold text-cobalt hover:underline">Cancel and go to the invoice</a></x-slot:footer>
</x-auth-shell>
@endsection
