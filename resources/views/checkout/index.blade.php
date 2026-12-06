@extends('layouts.app', ['title' => 'Checkout: review and pay', 'noindex' => true])

@php $pricing = app(\App\Services\Pricing\PricingService::class); @endphp

@section('content')
<section class="bg-cloud px-4 py-12 sm:py-16">
    <div class="mx-auto max-w-6xl">
        <x-checkout-steps current="review" />
        <h1 class="mt-6 text-3xl font-bold sm:text-4xl">Review and pay</h1>

        @if ($errors->has('cart'))
            <div role="alert" class="mt-6 rounded-[var(--radius-control)] border border-danger/30 bg-danger-tint px-4 py-3 font-medium text-danger">
                @foreach ($errors->get('cart') as $msg)<p>{{ $msg }}</p>@endforeach
                <a href="{{ route('cart.index') }}" class="mt-1 inline-block font-semibold underline underline-offset-2">Go to cart</a>
            </div>
        @endif

        <form method="POST" action="{{ route('checkout.store') }}" class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]" novalidate>
            @csrf
            <div class="space-y-6">
                <section class="card p-6" aria-labelledby="h-items">
                    <h2 id="h-items" class="text-xl font-bold">Your order</h2>
                    @if ($currencySwitched)
                        <p class="mt-2 rounded-[var(--radius-control)] bg-cobalt-tint px-4 py-2.5 text-sm font-medium text-cobalt">Billed in {{ $currency }} because your billing address is {{ $user->isIndian() ? 'in India' : 'outside India' }}.</p>
                    @endif
                    <ul class="mt-4 divide-y divide-line-sky">
                        @foreach ($lines as $line)
                            <li class="py-4">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="font-semibold text-ink">{{ $line['title'] }}</p>
                                        <p class="text-sm">{{ $line['detail'] }}. Renews at {{ $pricing->format($line['renewal'], $currency, 2) }}{{ $line['type'] === 'domain' ? '/yr' : '' }}.</p>
                                        @if (($line['setup'] ?? 0) > 0)<p class="text-sm">Includes a one-time setup fee of {{ $pricing->format($line['setup'], $currency, 2) }}.</p>@endif
                                    </div>
                                    <x-money :amount="$line['amount']" :currency="$currency" class="font-bold text-ink" />
                                </div>
                                @if ($line['type'] === 'plan')
                                    <x-form.field :name="'plan_domain['.$line['id'].']'" :id="'pd-'.$line['id']" label="Domain for this plan (optional)" :value="$suggestedDomain"
                                                  placeholder="yourbusiness.in" autocomplete="off" spellcheck="false" class="mt-3 max-w-sm" />
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>

                <section class="card p-6" aria-labelledby="h-address">
                    <div class="flex items-center justify-between gap-4">
                        <h2 id="h-address" class="text-xl font-bold">Billing address</h2>
                        <a href="{{ route('checkout', ['edit' => 1]) }}" class="text-sm font-semibold text-cobalt hover:underline">Change</a>
                    </div>
                    @php $snap = $user->billingSnapshot(); @endphp
                    <p class="mt-3 font-semibold text-ink">{{ $snap['company'] ?: $snap['name'] }}</p>
                    <p class="text-sm">{{ implode(', ', $snap['address']) }}</p>
                    @if ($snap['gstin'])<p class="mt-1 text-sm">GSTIN <span class="font-semibold text-ink">{{ $snap['gstin'] }}</span></p>@endif
                </section>

                <section class="card p-6" aria-labelledby="h-pay">
                    <h2 id="h-pay" class="text-xl font-bold">Payment method</h2>
                    @if ($gateways || $walletCanPay)
                        <fieldset class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <legend class="sr-only">Payment method</legend>
                            @foreach ($gateways as $key => $gateway)
                                <label class="flex cursor-pointer items-start gap-3 rounded-[var(--radius-control)] border border-line-strong px-4 py-3 has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint">
                                    <input type="radio" name="gateway" value="{{ $key }}" class="mt-1 size-4 accent-cobalt" @checked(old('gateway', array_key_first($gateways)) === $key)>
                                    <span><span class="block font-semibold text-ink">{{ $gateway->label() }}</span><span class="block text-sm">{{ $gateway->methods() }}</span></span>
                                </label>
                            @endforeach
                            <x-wallet-option :can-pay="$walletCanPay" :checked="old('gateway', $gateways ? array_key_first($gateways) : 'wallet') === 'wallet'" />
                        </fieldset>
                        @error('gateway')<p class="field-error">{{ $message }}</p>@enderror
                        @if (isset($gateways['test']))
                            <p class="mt-3 flex items-center gap-2 text-sm text-amber-strong"><x-lucide name="flask-conical" class="size-4" />Test mode is on: the simulated gateway moves no money.</p>
                        @endif
                    @else
                        <p class="mt-3 text-sm">Online payment for {{ $currency }} isn't set up yet. Place the order and email <a href="mailto:{{ config('ambition.contact.billing_email') }}" class="font-semibold text-cobalt hover:underline">{{ config('ambition.contact.billing_email') }}</a> for bank transfer details.</p>
                    @endif
                    <x-payment-badges class="mt-5" />
                </section>
            </div>

            <aside class="lg:sticky lg:top-24 lg:self-start">
                <section class="card p-6" aria-labelledby="h-summary">
                    <h2 id="h-summary" class="text-xl font-bold">Summary</h2>
                    <dl class="mt-4 space-y-2.5 text-sm">
                        @if ($discount > 0)
                            <div class="flex justify-between gap-4"><dt>Items</dt><dd class="text-ink"><x-money :amount="$subtotal" :currency="$currency" /></dd></div>
                            <div class="flex justify-between gap-4 text-emerald-strong"><dt>Promo {{ $promo->code }}</dt><dd>&minus;<x-money :amount="$discount" :currency="$currency" /></dd></div>
                        @endif
                        <div class="flex justify-between gap-4"><dt>Subtotal</dt><dd class="text-ink"><x-money :amount="$totals['subtotal']" :currency="$currency" /></dd></div>
                        @foreach ($taxLines as [$label, $amount])
                            <div class="flex justify-between gap-4"><dt>{{ $label }}</dt><dd class="text-ink"><x-money :amount="$amount" :currency="$currency" /></dd></div>
                        @endforeach
                        <div class="flex justify-between gap-4 border-t border-line-sky pt-3 text-lg font-bold text-ink"><dt>Total</dt><dd><x-money :amount="$totals['total']" :currency="$currency" /></dd></div>
                    </dl>
                    @if ($promo && $promoError)
                        <p class="mt-3 text-sm font-medium text-amber-strong">{{ $promo->code }}: {{ $promoError }} It won't be applied. <a href="{{ route('cart.index') }}" class="underline underline-offset-2">Change it in your cart</a>.</p>
                    @endif
                    <p class="mt-3 text-xs">Place of supply: {{ $totals['place_of_supply'] }}.
                        @if ($totals['type'] === 'intra') Same state as us, so GST is split into CGST and SGST.
                        @elseif ($totals['type'] === 'inter') Another state, so IGST applies.
                        @else Export of services: zero-rated, no GST. @endif
                    </p>

                    <label class="mt-5 flex items-start gap-3 text-sm">
                        <input type="checkbox" name="terms" value="1" class="mt-0.5 size-4 shrink-0 accent-cobalt" @checked(old('terms'))>
                        <span>I agree to the <a href="{{ route('legal.terms') }}" class="font-semibold text-cobalt hover:underline">terms of service</a> and <a href="{{ route('legal.refund') }}" class="font-semibold text-cobalt hover:underline">refund policy</a>.</span>
                    </label>
                    @error('terms')<p class="field-error">{{ $message }}</p>@enderror

                    <button class="btn-primary mt-5 w-full" @disabled(! $gateways && ! $walletCanPay)><x-lucide name="lock" class="size-4" />Place order and pay</button>
                    <p class="mt-3 text-center text-xs">Secure payment. Your services start as soon as it clears.</p>
                </section>
            </aside>
        </form>
    </div>
</section>
@endsection
