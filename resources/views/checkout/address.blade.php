@extends('layouts.app', ['title' => 'Checkout: billing address', 'noindex' => true])

@section('content')
<section class="bg-cloud px-4 py-10 sm:py-14">
    <div class="mx-auto max-w-3xl">
        <x-checkout-steps current="address" />
        <div class="mt-6 rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]">
            <div class="flex gap-4 border-b border-line-sky p-6 sm:p-8">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10" aria-hidden="true"><x-lucide name="receipt-text" class="size-5.5" /></span>
                <div>
                    <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">Billing address</h1>
                    <p class="mt-1.5">Printed on your invoice. Add your GSTIN if you want a GST invoice. Your address decides the tax. You can choose the currency you pay in on the next page.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('checkout.address') }}" novalidate>
                @csrf
                <div class="p-6 sm:p-8">
                    <x-form.billing-fields :user="$user" />
                </div>
                <div class="flex flex-wrap items-center gap-4 rounded-b-xl border-t border-line-sky bg-ice/60 px-6 py-4 sm:px-8">
                    <x-ui.button variant="primary" size="lg" icon-right="arrow-right">Continue to review</x-ui.button>
                    <x-ui.button :href="route('cart.index')" variant="ghost" icon="arrow-left">Back to cart</x-ui.button>
                </div>
            </form>
        </div>
    </div>
</section>
@endsection
