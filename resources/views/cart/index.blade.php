{{-- Session cart. Checkout (/checkout) needs an account; guests are sent to log in or register and come back here. --}}
@extends('layouts.app', ['title' => 'Your cart', 'noindex' => true])

@section('content')
<section class="mx-auto max-w-3xl px-4 py-16 pb-24" data-reload-on-currency>
    <h1 class="text-4xl font-bold">Your cart</h1>

    @if (session('status'))
        <p role="status" class="mt-6 rounded-[var(--radius-control)] border border-emerald/30 bg-emerald-tint px-4 py-3 font-medium text-emerald-strong">{{ session('status') }}</p>
    @endif

    @if (empty($lines))
        <div class="mt-10 rounded-[var(--radius-panel)] border border-line bg-ice px-6 py-10">
            <p class="text-lg font-semibold text-ink">Your cart is empty.</p>
            <p class="mt-1 text-ink-soft">Pick a plan to get started. You can change the billing period before you pay.</p>
            <div class="mt-6 flex flex-wrap gap-3"><a href="{{ route('home') }}#plans" class="btn-primary">Browse hosting plans</a><a href="{{ route('domains.index') }}" class="btn-outline">Search for a domain</a></div>
        </div>
    @else
        @php $pricing = app(\App\Services\Pricing\PricingService::class); @endphp
        <ul class="mt-10 divide-y divide-line rounded-[var(--radius-panel)] border border-line">
            @foreach ($lines as $line)
                <li class="flex flex-wrap items-center gap-4 px-6 py-5">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-ink">{{ $line['title'] }}</p>
                        <p class="text-sm text-ink-soft">{{ $line['detail'] }}. Renews at {{ $pricing->format($line['renewal']) }}.</p>
                    </div>
                    <p class="price text-lg font-bold text-ink">{{ $pricing->format($line['amount']) }}</p>
                    <form method="POST" action="{{ route('cart.remove', $line['id']) }}">
                        @csrf
                        @method('DELETE')
                        <button class="text-sm font-semibold text-danger underline-offset-2 hover:underline">Remove</button>
                    </form>
                </li>
            @endforeach
        </ul>
        <div class="mt-6 flex items-center justify-between rounded-[var(--radius-panel)] bg-ice px-6 py-5">
            <p class="font-semibold text-ink">Subtotal <x-tax-note class="ml-1 text-sm font-normal text-ink-soft" /></p>
            <p class="price text-2xl font-bold text-ink">{{ $pricing->format($subtotal) }}</p>
        </div>
        <div class="mt-6 flex flex-wrap items-center justify-between gap-4">
            <p class="text-sm text-ink-soft">GST is worked out from your billing address at checkout. International orders are billed in US dollars with no GST.</p>
            <a href="{{ route('checkout') }}" class="btn-primary"><x-lucide name="lock" class="size-4" />{{ auth()->check() ? 'Checkout' : 'Log in or sign up to check out' }}</a>
        </div>
    @endif
</section>
@endsection
