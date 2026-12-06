{{-- Razorpay Standard Checkout: the modal opens automatically; its handler posts the signed result to the callback form. --}}
@extends('layouts.app', ['title' => 'Pay securely', 'noindex' => true])

@push('head')
    <script src="https://checkout.razorpay.com/v1/checkout.js" data-razorpay-sdk defer></script>
@endpush

@section('content')
<section class="hero-light relative overflow-hidden px-4 py-16 sm:py-20">
    <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="card relative mx-auto max-w-md p-6 text-center sm:p-8" data-razorpay="{{ json_encode($options, JSON_UNESCAPED_SLASHES) }}" data-callback-form="#rzp-callback">
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="lock" class="size-6" /></span>
        <h1 class="mt-4 text-2xl font-bold">Complete your payment</h1>
        <p class="mt-2">Pay with UPI, RuPay, cards or net banking in the secure Razorpay window.</p>
        <p class="mt-6 text-sm">{{ $invoice->displayNumber() }}</p>
        <p class="text-3xl font-bold text-ink"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></p>
        <button type="button" class="btn-primary mt-8 w-full" data-razorpay-open>Open payment window</button>
        <a href="{{ route('dashboard.invoices.show', $invoice) }}" class="mt-6 inline-block text-sm font-semibold text-cobalt hover:underline">Pay later from your invoice</a>
        <form id="rzp-callback" method="POST" action="{{ route('invoices.razorpay.callback', $invoice) }}" hidden>
            @csrf
            <input type="hidden" name="razorpay_payment_id">
            <input type="hidden" name="razorpay_order_id">
            <input type="hidden" name="razorpay_signature">
        </form>
    </div>
</section>
@endsection
