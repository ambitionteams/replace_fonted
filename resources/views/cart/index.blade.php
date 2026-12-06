{{-- Session cart: items (65%) + sticky order summary (35%). Every amount comes from Cart::summary() (PricingService);
     the promo code and billing period are re-validated on the server. Checkout needs an account. --}}
@extends('layouts.app', ['title' => 'Your cart', 'noindex' => true])

@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $icons = config('ambition.group_icons');
    $specLabels = config('ambition.spec_labels');
@endphp

@section('content')
<section class="bg-cloud px-4 py-12 pb-24 sm:py-16" data-reload-on-currency>
    <div class="mx-auto max-w-7xl">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
            <h1 class="text-4xl font-bold">Your cart</h1>
            @if ($lines)
                <p class="text-ink-soft">{{ count($lines) }} {{ \Illuminate\Support\Str::plural('item', count($lines)) }}</p>
            @endif
        </div>

        @if (session('status'))
            <p role="status" class="mt-6 rounded-[var(--radius-control)] border border-emerald/30 bg-emerald-tint px-4 py-3 font-medium text-emerald-strong">{{ session('status') }}</p>
        @endif
        @if (session('error'))
            <p role="alert" class="mt-6 rounded-[var(--radius-control)] border border-danger/30 bg-danger-tint px-4 py-3 font-medium text-danger">{{ session('error') }}</p>
        @endif
        @error('cycle')<p role="alert" class="mt-6 rounded-[var(--radius-control)] border border-danger/30 bg-danger-tint px-4 py-3 font-medium text-danger">{{ $message }}</p>@enderror

        @if (empty($lines))
            {{-- ============================== EMPTY STATE ============================== --}}
            <div class="card mt-8 grid grid-cols-1 items-center gap-10 p-5 sm:p-12 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
                <div class="min-w-0 text-center lg:text-left">
                    <x-art.empty-cart class="mx-auto w-56 lg:mx-0" />
                    <h2 class="mt-6 text-2xl font-bold">Your cart is empty</h2>
                    <p class="mt-2">Pick a plan or find a domain to get started. You can change the billing period here before you pay.</p>
                </div>
                <div class="min-w-0">
                    <h3 class="text-lg font-bold">Popular plans</h3>
                    <ul class="mt-4 grid gap-3 sm:grid-cols-2" role="list">
                        @foreach (['unlimited', 'shared', 'cloud', 'vps'] as $group)
                            @php $url = $pricing->groupUrl($group); $from = $pricing->cheapestPlan($group); @endphp
                            @if ($url && $from)
                                <li>
                                    <a href="{{ $url }}" class="group flex items-center gap-3.5 rounded-[var(--radius-control)] border border-line-sky bg-paper p-4 transition-colors hover:border-cobalt">
                                        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icons[$group] ?? 'server'" class="size-5" /></span>
                                        <span class="min-w-0">
                                            <span class="block font-semibold text-ink group-hover:text-cobalt">{{ $pricing->group($group)['name'] }}</span>
                                            <span class="block text-sm">From <x-price :plan="$from" class="font-semibold text-ink" />/mo</span>
                                        </span>
                                    </a>
                                </li>
                            @endif
                        @endforeach
                    </ul>
                    <h3 class="mt-8 text-lg font-bold">Find your domain</h3>
                    <x-domain-search id="cart-empty-domain" class="mt-4" />
                </div>
            </div>
        @else
            <div class="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,65fr)_minmax(0,35fr)] lg:items-start">
                {{-- ============================== ITEMS (65%) ============================== --}}
                <div class="min-w-0 space-y-4">
                    @if ($needs_server)
                        {{-- A management plan is an add-on: it needs a VPS in the same order (or one the client already has). --}}
                        <section class="flex flex-wrap items-start gap-4 rounded-[var(--radius-panel)] border border-amber/40 bg-amber-tint p-5" role="alert" aria-labelledby="needs-server">
                            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-paper text-amber-strong"><x-lucide name="server" class="size-5" /></span>
                            <div class="min-w-0 flex-1">
                                <h2 id="needs-server" class="font-bold text-ink">Choose the VPS for your management plan</h2>
                                <p class="mt-1 text-sm text-ink-strong">Management is not a server on its own: our team installs cPanel &amp; WHM on a VPS and looks after it. Add a VPS to this order to continue.</p>
                            </div>
                            <a href="{{ $pricing->groupUrl('vps') }}" class="btn-primary shrink-0">Choose a VPS</a>
                        </section>
                    @endif
                    <ul class="space-y-4" role="list" aria-label="Items in your cart">
                        @foreach ($lines as $line)
                            @php
                                $isPlan = $line['type'] === 'plan';
                                $plan = $isPlan ? $pricing->plan($line['slug']) : null;
                                $icon = $isPlan ? ($icons[$line['group']] ?? 'server') : $icons['domains'];
                            @endphp
                            <li class="card p-5 sm:p-6" data-cart-line>
                                <div class="flex items-start gap-4">
                                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-6" /></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                                            <div class="min-w-0">
                                                @if ($isPlan)
                                                    <p class="text-sm font-semibold text-cobalt">{{ $pricing->group($line['group'])['name'] }}</p>
                                                    <h2 class="text-xl font-bold">{{ $plan['name'] }}</h2>
                                                @else
                                                    <p class="text-sm font-semibold text-cobalt">{{ $line['action'] === 'transfer' ? 'Domain transfer' : 'Domain registration' }}</p>
                                                    <h2 class="break-all text-xl font-bold">{{ $line['domain'] }}</h2>
                                                @endif
                                            </div>
                                            <div class="text-right">
                                                @if ($isPlan && $line['list'] > $line['price'])
                                                    <p class="text-sm"><span class="sr-only">Was </span><x-money :amount="$line['list']" :currency="$currency" class="line-through decoration-1" /></p>
                                                @endif
                                                <p class="text-xl font-bold text-ink"><x-money :amount="$line['amount']" :currency="$currency" /></p>
                                            </div>
                                        </div>

                                        <div class="mt-3 flex flex-wrap gap-2">
                                            @if ($isPlan)
                                                <span class="pill-info"><x-lucide name="map-pin" class="size-3.5" />{{ $plan['specs']['location'] ?? config('ambition.server_location') }}</span>
                                                @foreach (array_slice(array_diff_key($plan['specs'] ?? [], ['location' => 1]), 0, 4, true) as $key => $value)
                                                    <span class="pill-muted">{{ $value }} <span class="font-normal">{{ strtolower($specLabels[$key] ?? $key) }}</span></span>
                                                @endforeach
                                            @else
                                                <span class="pill-muted">{{ $line['detail'] }}</span>
                                            @endif
                                        </div>

                                        @if ($isPlan && count($cycles[$line['id']] ?? []) > 1)
                                            <form method="POST" action="{{ route('cart.cycle', $line['id']) }}" class="mt-4">
                                                @csrf
                                                <fieldset>
                                                    <legend class="text-sm font-semibold text-ink">Billing period</legend>
                                                    <div class="mt-2 flex flex-wrap gap-2">
                                                        @foreach ($cycles[$line['id']] as $c => $pct)
                                                            @php $on = $c === $line['cycle']; @endphp
                                                            <button type="submit" name="cycle" value="{{ $c }}" aria-pressed="{{ $on ? 'true' : 'false' }}" @class([
                                                                'inline-flex items-center gap-2 rounded-[var(--radius-control)] border px-3.5 py-2 text-sm font-semibold transition-colors',
                                                                'border-cobalt bg-cobalt-tint text-cobalt' => $on,
                                                                'border-line-strong bg-paper text-ink hover:border-cobalt' => ! $on,
                                                            ])>
                                                                {{ ucfirst(\App\Enums\BillingCycle::from($c)->label()) }}
                                                                @if ($pct > 0)<span class="badge-save">&minus;{{ $pct }}%</span>@endif
                                                            </button>
                                                        @endforeach
                                                    </div>
                                                </fieldset>
                                            </form>
                                        @endif

                                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line-sky pt-3">
                                            <p class="text-sm">
                                                @if ($isPlan){{ ucfirst($line['detail']) }}, renews at <span class="price font-semibold text-ink">{{ $pricing->format($line['renewal'], $currency, 2) }}</span>.
                                                @else Renews at <span class="price font-semibold text-ink">{{ $pricing->format($line['renewal'], $currency, 2) }}</span>/yr.@endif
                                                @if (($line['setup'] ?? 0) > 0) Includes a one-time setup fee of <x-money :amount="$line['setup']" :currency="$currency" />.@endif
                                            </p>
                                            <form method="POST" action="{{ route('cart.remove', $line['id']) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button class="inline-flex items-center gap-1.5 text-sm font-semibold text-danger underline-offset-2 hover:underline">
                                                    <x-lucide name="trash-2" class="size-4" />Remove<span class="sr-only"> {{ $isPlan ? $plan['name'] : $line['domain'] }}</span>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    @if ($offerManagement)
                        {{-- A VPS without management: offer cPanel & WHM + our server team (vps-managed plans) as an add-on. --}}
                        <section class="card p-5 sm:p-6" aria-labelledby="add-management">
                            <div class="flex items-start gap-4">
                                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="server-cog" class="size-6" /></span>
                                <div class="min-w-0 flex-1">
                                    <h2 id="add-management" class="text-xl font-bold">Want cPanel &amp; WHM on your VPS?</h2>
                                    <p class="mt-1 text-sm">Your VPS is self-managed. Add a management plan and our server team installs cPanel &amp; WHM with LiteSpeed, sets it up and looks after it.</p>
                                </div>
                            </div>
                            <ul class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-3" role="list">
                                @foreach ($offerManagement as $m)
                                    <li @class(['flex flex-col rounded-[var(--radius-control)] border p-4', 'border-emerald' => $m['featured'], 'border-line-sky' => ! $m['featured']])>
                                        <span class="font-semibold text-ink">{{ $m['name'] }}</span>
                                        <span class="mt-1 text-sm"><x-price :plan="$m['slug']" cycle="monthly" class="font-bold text-ink" />/mo</span>
                                        <x-add-to-cart :plan="$m['slug']" cycle="monthly" :variant="$m['featured'] ? 'btn-primary' : 'btn-outline'" small class="mt-3">Add<span class="sr-only"> {{ $m['name'] }}</span></x-add-to-cart>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if ($needsDomain)
                        {{-- Domain pairing: a hosting plan without a domain in the cart. --}}
                        <section class="card border-dashed p-5 sm:p-6" aria-labelledby="pair-domain">
                            <div class="flex items-start gap-4">
                                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-violet-tint text-violet"><x-lucide name="globe" class="size-6" /></span>
                                <div class="min-w-0 flex-1">
                                    <h2 id="pair-domain" class="text-xl font-bold">Add a domain to your hosting</h2>
                                    <p class="mt-1 text-sm">Search for a name and add it in one click. .in from <x-tld-price tld="in" class="font-semibold text-ink" />, .com from <x-tld-price tld="com" class="font-semibold text-ink" />. Already own one? Enter it at checkout.</p>
                                </div>
                            </div>
                            <x-domain-search id="cart-domain" class="mt-5" />
                        </section>
                    @endif

                    <a href="{{ route('home') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-cobalt hover:underline"><x-lucide name="arrow-left" class="size-4" />Continue shopping</a>
                </div>

                {{-- ============================== SUMMARY (35%) ============================== --}}
                <aside class="min-w-0 lg:sticky lg:top-24" aria-labelledby="summary-title">
                    <section class="card p-6">
                        <h2 id="summary-title" class="text-xl font-bold">Order summary</h2>
                        <dl class="mt-4 space-y-2.5 text-sm">
                            @foreach ($lines as $line)
                                <div class="flex justify-between gap-4">
                                    <dt class="min-w-0 break-words">{{ $line['type'] === 'plan' ? $pricing->plan($line['slug'])['name'] : $line['domain'] }} <span class="text-ink-soft">· {{ $line['type'] === 'plan' ? $line['detail'] : $line['years'].' yr' }}</span></dt>
                                    <dd class="shrink-0 text-ink"><x-money :amount="$line['amount']" :currency="$currency" /></dd>
                                </div>
                            @endforeach
                            <div class="flex justify-between gap-4 border-t border-line-sky pt-3 font-semibold text-ink"><dt>Subtotal</dt><dd><x-money :amount="$subtotal" :currency="$currency" /></dd></div>
                            @if ($discount > 0)
                                <div class="flex justify-between gap-4 text-emerald-strong"><dt>Promo {{ $promo->code }}</dt><dd>&minus;<x-money :amount="$discount" :currency="$currency" /></dd></div>
                            @endif
                            <div class="flex justify-between gap-4">
                                <dt>{{ $gstRate > 0 ? 'Estimated GST ('.rtrim(rtrim(number_format($gstRate, 2), '0'), '.').'%)' : 'GST (0%, export of services)' }}</dt>
                                <dd class="text-ink"><x-money :amount="$gst" :currency="$currency" /></dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-4 border-t border-line-sky pt-3 text-ink">
                                <dt class="text-lg font-bold">Total</dt>
                                <dd class="text-2xl font-bold"><x-money :amount="$total + $gst" :currency="$currency" /></dd>
                            </div>
                        </dl>
                        @if ($savings > 0)
                            <p class="pill-good mt-4"><span class="pill-dot"></span>You save <x-money :amount="$savings" :currency="$currency" /></p>
                        @endif

                        {{-- Promo code --}}
                        <div class="mt-5 border-t border-line-sky pt-5">
                            @if ($promo && ! $promo_error)
                                <div class="flex items-center justify-between gap-3 rounded-[var(--radius-control)] border border-emerald/30 bg-emerald-tint px-3.5 py-2.5">
                                    <p class="min-w-0 text-sm font-semibold text-emerald-strong"><x-lucide name="ticket" class="mr-1 inline size-4" />{{ $promo->code }}: {{ $promo->label() }}</p>
                                    <form method="POST" action="{{ route('cart.promo.remove') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="text-sm font-semibold text-ink underline-offset-2 hover:underline">Remove<span class="sr-only"> promo code</span></button>
                                    </form>
                                </div>
                            @else
                                <form method="POST" action="{{ route('cart.promo') }}" novalidate>
                                    @csrf
                                    <label for="promo-code" class="text-sm font-semibold text-ink">Promo code</label>
                                    <div class="mt-1.5 flex gap-2">
                                        <input id="promo-code" name="code" type="text" value="{{ old('code', $promo?->code) }}" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="32"
                                               class="min-w-0 flex-1 rounded-[var(--radius-control)] border border-line-strong bg-paper px-3 py-2.5 uppercase text-ink placeholder:normal-case focus:border-cobalt focus:outline-2 focus:outline-cobalt"
                                               placeholder="Enter code" @error('code') aria-invalid="true" aria-describedby="promo-error" @enderror>
                                        <button class="btn-soft shrink-0">Apply</button>
                                    </div>
                                    @error('code')<p id="promo-error" class="field-error">{{ $message }}</p>@enderror
                                    @if ($promo && $promo_error && ! $errors->has('code'))<p class="field-error">{{ $promo->code }}: {{ $promo_error }}</p>@endif
                                </form>
                            @endif
                        </div>

                        @if ($needs_server)
                            <a href="{{ $pricing->groupUrl('vps') }}" class="btn-primary mt-6 w-full"><x-lucide name="server" class="size-4" />Add a VPS to continue</a>
                        @else
                            <a href="{{ route('checkout') }}" class="btn-primary mt-6 w-full"><x-lucide name="lock" class="size-4" />Continue to checkout</a>
                        @endif
                        <p class="mt-3 text-center text-xs">
                            @guest You'll log in or create an account next. @endguest
                            Final GST is worked out from your billing address. Orders outside India are billed in US dollars with no GST.
                        </p>
                    </section>

                    <ul class="mt-4 space-y-3 rounded-[var(--radius-panel)] border border-line-sky bg-paper p-5" role="list" aria-label="Why order with us">
                        @foreach (config('ambition.cart_trust') as [$tIcon, $tTitle, $tNote])
                            <li class="flex gap-3">
                                <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-emerald-tint text-emerald-strong"><x-lucide :name="$tIcon" class="size-[18px]" /></span>
                                <span class="min-w-0 text-sm"><span class="block font-semibold text-ink">{{ $tTitle }}</span>
                                    @if ($loop->first)<a href="{{ route('legal.refund') }}" class="underline-offset-2 hover:underline">{{ $tNote }}</a>@else{{ $tNote }}@endif
                                </span>
                            </li>
                        @endforeach
                        <li><x-payment-badges /></li>
                    </ul>
                </aside>
            </div>
        @endif
    </div>
</section>
@endsection
