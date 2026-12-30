{{-- Razorpay Standard Checkout: the modal opens automatically; its handler posts the signed result to the callback form. --}}
@extends('layouts.app', ['title' => 'Pay securely', 'noindex' => true])

@push('head')
    <script src="https://checkout.razorpay.com/v1/checkout.js" data-razorpay-sdk defer></script>
@endpush

@section('content')
<x-auth-shell title="Complete your payment" description="Pay with UPI, RuPay, cards or net banking in the secure Razorpay window." icon="lock" :aside="false" center>
    <div data-razorpay="{{ json_encode($options, JSON_UNESCAPED_SLASHES) }}" data-callback-form="#rzp-callback">
        <div class="mt-6 rounded-xl border border-line-sky bg-cloud px-5 py-4">
            <p class="text-sm">{{ $invoice->displayNumber() }}</p>
            <p class="mt-1 font-display text-3xl font-bold tracking-tight text-ink"><x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></p>
        </div>
        <x-ui.button type="button" variant="primary" size="lg" icon="shield-check" class="mt-6 w-full" data-razorpay-open>Open payment window</x-ui.button>
        <x-payment-badges class="mt-5 justify-center" />
        <form id="rzp-callback" method="POST" action="{{ route('invoices.razorpay.callback', $invoice) }}" hidden>
            @csrf
            <input type="hidden" name="razorpay_payment_id">
            <input type="hidden" name="razorpay_order_id">
            <input type="hidden" name="razorpay_signature">
        </form>
    </div>
    <x-slot:footer><a href="{{ route('dashboard.invoices.show', $invoice) }}" class="font-semibold text-cobalt hover:underline">Pay later from your invoice</a></x-slot:footer>
</x-auth-shell>
@endsection
