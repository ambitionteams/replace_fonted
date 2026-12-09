@extends('layouts.app', ['title' => 'Checkout: billing address', 'noindex' => true])

@section('content')
<section class="bg-cloud px-4 py-12 sm:py-16">
    <div class="mx-auto max-w-3xl">
        <x-checkout-steps current="address" />
        <div class="card mt-8 p-6 sm:p-8">
            <h1 class="text-3xl font-bold">Billing address</h1>
            <p class="mt-2">Printed on your GST invoice. Your country sets the billing currency (rupees in India; US dollars elsewhere, or euros if you chose EUR) and your state decides how GST is split.</p>
            <form method="POST" action="{{ route('checkout.address') }}" class="mt-8" novalidate>
                @csrf
                <x-form.billing-fields :user="$user" />
                <div class="mt-8 flex flex-wrap items-center gap-4">
                    <button class="btn-primary">Continue to review</button>
                    <a href="{{ route('cart.index') }}" class="font-semibold text-cobalt hover:underline">Back to cart</a>
                </div>
            </form>
        </div>
    </div>
</section>
@endsection
