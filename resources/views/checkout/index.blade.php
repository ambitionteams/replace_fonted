@extends('layouts.app', ['title' => 'Checkout: review and pay', 'noindex' => true])

@php $pricing = app(\App\Services\Pricing\PricingService::class); @endphp

@section('content')
<section class="bg-cloud px-4 py-10 sm:py-14" data-reload-on-currency>
    <div class="mx-auto max-w-6xl">
        <x-checkout-steps current="review" />
        <h1 class="mt-6 text-3xl font-bold tracking-tight sm:text-4xl">Review and pay</h1>

        @if ($errors->has('cart'))
            <x-ui.alert variant="destructive" class="mt-6">
                @foreach ($errors->get('cart') as $msg)<p>{{ $msg }}</p>@endforeach
                <a href="{{ route('cart.index') }}" class="mt-1 inline-block">Go to cart</a>
            </x-ui.alert>
        @endif

        <form method="POST" action="{{ route('checkout.store') }}" class="group/pay mt-8 grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]" novalidate>
            @csrf
            <input type="hidden" name="billed_in" value="{{ $currency }}">
            <div class="space-y-6">
                <section class="rounded-xl border border-line-sky bg-paper p-6 shadow-[var(--shadow-card)]" aria-labelledby="h-items">
                    <h2 id="h-items" class="font-display text-xl font-semibold text-ink">Your order</h2>
                    @if ($currencySwitched)
                        <x-ui.alert variant="info" class="mt-3">Billed in {{ $currency }} because your billing address is outside India.</x-ui.alert>
                    @endif
                    @if ($user->isIndian() && count($pricing->currencies()) > 1)
                        {{-- An Indian client may pay in any active currency; GST follows the address (owner 2026-12-25). --}}
                        <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2">
                            <span id="pay-in" class="text-sm font-semibold text-ink">Pay in</span>
                            <div class="flex flex-wrap gap-2" role="radiogroup" aria-labelledby="pay-in">
                                @foreach ($pricing->currencies() as $code => $c)
                                    <a href="{{ route('currency.switch', $code) }}" role="radio" aria-checked="{{ $code === $currency ? 'true' : 'false' }}" tabindex="{{ $code === $currency ? '0' : '-1' }}" aria-label="{{ $c['name'] }}" data-currency-option="{{ $code }}" class="inline-flex h-9.5 items-center rounded-lg border border-line-strong bg-paper px-3.5 text-sm font-semibold text-ink shadow-xs transition-colors hover:border-cobalt/60 hover:text-cobalt aria-checked:border-cobalt aria-checked:bg-cobalt-tint aria-checked:text-cobalt aria-checked:ring-1 aria-checked:ring-cobalt">{{ $c['symbol'] }} {{ $code }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    @foreach ($freeDomains as $f)
                        <x-ui.alert variant="success" icon="gift" class="mt-4" :title="'Your free .'.$f['free_domain'].' domain is not added yet'">
                            It comes with your yearly {{ $pricing->plan($f['slug'])['name'] }} plan, free for the first year. <a href="{{ route('cart.index') }}">Add it in your cart</a>, or continue and ask our sales team for it later.
                        </x-ui.alert>
                    @endforeach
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
                                @if ($line['type'] === 'plan' && ($line['seats'] ?? false))
                                    {{-- Email: the mailboxes are created for this domain, with the first login below. --}}
                                    @php
                                        $sid = $line['id'];
                                        $nameParts = explode(' ', trim($user->name), 2);
                                        $old = fn ($k, $d = null) => old("email_setup.{$sid}.{$k}", $d);
                                    @endphp
                                    <fieldset class="mt-4 rounded-lg border border-line-sky bg-ice/60 p-4">
                                        <legend class="flex items-center gap-2 px-1 text-sm font-semibold text-ink"><x-lucide name="mail" class="size-4 text-cobalt" />Email setup</legend>
                                        <div class="grid gap-4 sm:grid-cols-2">
                                            <x-form.field class="sm:col-span-2" :name="'plan_domain['.$sid.']'" :id="'pd-'.$sid" label="Your domain for email" :value="old('plan_domain.'.$sid, $suggestedDomain)"
                                                          placeholder="yourbusiness.in" autocomplete="off" spellcheck="false" required
                                                          hint="You need to own this domain. We show you the DNS records to add once your email is ready." />
                                            <div class="sm:col-span-2">
                                                <label for="es-u-{{ $sid }}" class="mb-2 block text-sm font-semibold text-ink">First email address (your admin login)</label>
                                                <div class="flex h-9.5 max-w-md items-stretch overflow-hidden rounded-lg border border-input bg-paper shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/25">
                                                    <input id="es-u-{{ $sid }}" name="email_setup[{{ $sid }}][username]" value="{{ $old('username', 'admin') }}" autocomplete="off" spellcheck="false"
                                                           class="min-w-0 flex-1 px-3 text-sm text-ink outline-none" aria-describedby="es-u-{{ $sid }}-hint">
                                                    <span class="grid place-items-center border-l border-line-sky bg-cloud px-3 text-sm text-ink-soft" data-email-domain>@ your domain</span>
                                                </div>
                                                <p id="es-u-{{ $sid }}-hint" class="mt-2 text-sm">Letters, numbers, dots and dashes, for example admin or info.@if ($line['qty'] > 1) You create the other {{ $line['qty'] - 1 }} from your email admin.@endif</p>
                                                @error('email_setup.'.$sid.'.username')<p class="field-error">{{ $message }}</p>@enderror
                                            </div>
                                            <x-form.field :name="'email_setup['.$sid.'][first_name]'" :id="'es-f-'.$sid" label="First name" :value="$old('first_name', $nameParts[0] ?? '')" autocomplete="given-name" required />
                                            <x-form.field :name="'email_setup['.$sid.'][last_name]'" :id="'es-l-'.$sid" label="Last name" :value="$old('last_name', $nameParts[1] ?? '')" autocomplete="family-name" required />
                                            <x-form.field class="sm:col-span-2" type="email" :name="'email_setup['.$sid.'][alternate_email]'" :id="'es-a-'.$sid" label="Recovery email" :value="$old('alternate_email', $user->email)"
                                                          autocomplete="email" hint="Used to reset the admin password. Use an address that is not on this domain." />
                                        </div>
                                    </fieldset>
                                @elseif ($line['type'] === 'plan' && \App\Models\Service::groupNeedsDomain($line['group'] ?? null))
                                    <x-form.field :name="'plan_domain['.$line['id'].']'" :id="'pd-'.$line['id']" label="Primary domain for this hosting" :value="$hostingDomains[$line['id']] ?? null" required
                                                  placeholder="yourbusiness.in" autocomplete="off" spellcheck="false" class="mt-3 max-w-md"
                                                  hint="Your control panel is created for this domain. Enter a main domain, not a subdomain like blog.yourbusiness.in. It need not be registered yet: your account is created now, and you can register the domain later." />
                                @elseif ($line['type'] === 'plan')
                                    <x-form.field :name="'plan_domain['.$line['id'].']'" :id="'pd-'.$line['id']" label="Domain for this plan (optional)" :value="$suggestedDomain"
                                                  placeholder="yourbusiness.in" autocomplete="off" spellcheck="false" class="mt-3 max-w-sm" />
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>

                <section class="rounded-xl border border-line-sky bg-paper p-6 shadow-[var(--shadow-card)]" aria-labelledby="h-address">
                    <div class="flex items-center justify-between gap-4">
                        <h2 id="h-address" class="font-display text-xl font-semibold text-ink">Billing address</h2>
                        <a href="{{ route('checkout', ['edit' => 1]) }}" class="text-sm font-semibold text-cobalt hover:underline">Change</a>
                    </div>
                    @php $snap = $user->billingSnapshot(); @endphp
                    <p class="mt-3 font-semibold text-ink">{{ $snap['company'] ?: $snap['name'] }}</p>
                    <p class="text-sm">{{ implode(', ', $snap['address']) }}</p>
                    @if ($snap['gstin'])<p class="mt-1 text-sm">GSTIN <span class="font-semibold text-ink">{{ $snap['gstin'] }}</span></p>@endif
                </section>

                <section class="rounded-xl border border-line-sky bg-paper p-6 shadow-[var(--shadow-card)]" aria-labelledby="h-pay">
                    <h2 id="h-pay" class="font-display text-xl font-semibold text-ink">Payment method</h2>
                    @if ($gateways || $walletCanPay)
                        <fieldset class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <legend class="sr-only">Payment method</legend>
                            @foreach ($gateways as $key => $gateway)
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line-strong bg-paper p-4 shadow-xs transition-colors hover:border-cobalt/50 has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint/60 has-[:checked]:ring-1 has-[:checked]:ring-cobalt has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/25">
                                    <input type="radio" name="gateway" value="{{ $key }}" class="ui-radio mt-0.5" @checked(old('gateway', array_key_first($gateways)) === $key)>
                                    <span><span class="block font-semibold text-ink">{{ $gateway->label() }}</span><span class="block text-sm">{{ $gateway->methods() }}</span></span>
                                </label>
                            @endforeach
                            <x-wallet-option :can-pay="$walletCanPay" :price="$walletPrice" :currency="$currency" :no-tax="$totals['tax'] > 0" :checked="old('gateway', $gateways ? array_key_first($gateways) : 'wallet') === 'wallet'" />
                        </fieldset>
                        @error('gateway')<p class="field-error">{{ $message }}</p>@enderror
                        @if (isset($gateways['test']))
                            <p class="mt-3 flex items-center gap-2 text-sm text-amber-strong"><x-lucide name="flask-conical" class="size-4" />Test mode is on: the simulated gateway moves no money.</p>
                        @endif
                    @else
                        <p class="mt-3 text-sm">Online payment for {{ $currency }} isn't set up yet. Place the order and email <a href="mailto:{{ config('ambition.contact.support_email') }}" class="font-semibold text-cobalt hover:underline">{{ config('ambition.contact.support_email') }}</a> for bank transfer details.</p>
                    @endif
                    <x-payment-badges class="mt-5" />
                </section>
            </div>

            <aside class="lg:sticky lg:top-24 lg:self-start">
                <section class="rounded-xl border border-line-sky bg-paper p-6 shadow-[var(--shadow-card)]" aria-labelledby="h-summary">
                    <h2 id="h-summary" class="font-display text-xl font-semibold text-ink">Summary</h2>
                    <dl class="mt-4 space-y-2.5 text-sm">
                        @if ($discount > 0)
                            <div class="flex justify-between gap-4"><dt>Items</dt><dd class="text-ink"><x-money :amount="$subtotal" :currency="$currency" /></dd></div>
                            <div class="flex justify-between gap-4 text-emerald-strong"><dt>Promo {{ $promo->code }}</dt><dd>&minus;<x-money :amount="$discount" :currency="$currency" /></dd></div>
                        @endif
                    </dl>
                    {{-- Paying online: price + GST. Paying from the wallet: the price only. The chosen payment method shows its own totals. --}}
                    <dl @class(['mt-2.5 space-y-2.5 text-sm', 'group-has-[[value=wallet]:checked]/pay:hidden' => $totals['tax'] > 0]) data-totals="online">
                        <div class="flex justify-between gap-4"><dt>Subtotal</dt><dd class="text-ink"><x-money :amount="$totals['subtotal']" :currency="$currency" /></dd></div>
                        @foreach ($taxLines as [$label, $amount])
                            <div class="flex justify-between gap-4"><dt>{{ $label }}</dt><dd class="text-ink"><x-money :amount="$amount" :currency="$currency" /></dd></div>
                        @endforeach
                        <div class="flex justify-between gap-4 border-t border-line-sky pt-3 text-lg font-bold text-ink"><dt>Total</dt><dd><x-money :amount="$totals['total']" :currency="$currency" /></dd></div>
                    </dl>
                    @if ($totals['tax'] > 0)
                        <dl class="mt-2.5 hidden space-y-2.5 text-sm group-has-[[value=wallet]:checked]/pay:block" data-totals="wallet">
                            <div class="flex justify-between gap-4"><dt>Subtotal</dt><dd class="text-ink"><x-money :amount="$walletPrice" :currency="$currency" /></dd></div>
                            <div class="flex justify-between gap-4 text-emerald-strong"><dt>GST</dt><dd class="font-semibold">None</dd></div>
                            <div class="flex justify-between gap-4 border-t border-line-sky pt-3 text-lg font-bold text-ink"><dt>Total from wallet</dt><dd><x-money :amount="$walletPrice" :currency="$currency" /></dd></div>
                        </dl>
                    @endif
                    @if ($promo && $promoError)
                        <p class="mt-3 text-sm font-medium text-amber-strong">{{ $promo->code }}: {{ $promoError }} It won't be applied. <a href="{{ route('cart.index') }}" class="underline underline-offset-2">Change it in your cart</a>.</p>
                    @endif
                    @if (isset($gateways['sales']))
                        <div class="mt-5 hidden group-has-[[value=sales]:checked]/pay:block">
                            <x-ui.button variant="primary" size="lg" icon="message-circle" class="w-full" :href="$salesUrl" rel="noopener" target="_blank">Contact sales on WhatsApp</x-ui.button>
                            <p class="mt-3 text-sm">Our sales team sends you the card payment request and places the order for you. Nothing is ordered until then.</p>
                        </div>
                    @endif
                    <div class="group-has-[[value=sales]:checked]/pay:hidden">
                    <label class="mt-5 flex items-start gap-3 text-sm">
                        <input type="checkbox" name="terms" value="1" class="ui-checkbox mt-0.5 shrink-0" @checked(old('terms')) @error('terms') aria-invalid="true" @enderror>
                        <span>I agree to the <a href="{{ route('legal.terms') }}" class="font-semibold text-cobalt hover:underline">terms of service</a> and <a href="{{ route('legal.refund') }}" class="font-semibold text-cobalt hover:underline">refund policy</a>.</span>
                    </label>
                    @error('terms')<p class="field-error">{{ $message }}</p>@enderror

                    <x-ui.button variant="primary" size="lg" icon="lock" class="mt-5 w-full" :disabled="! $gateways && ! $walletCanPay">Place order and pay</x-ui.button>
                    <p class="mt-3 flex items-center justify-center gap-1.5 text-center text-xs"><x-lucide name="shield-check" class="size-3.5 text-emerald-strong" />Secure payment. Your services start as soon as it clears.</p>
                    </div>
                </section>
            </aside>
        </form>
    </div>
</section>
@endsection
