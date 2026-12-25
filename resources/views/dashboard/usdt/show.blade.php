@extends('layouts.client', ['title' => 'Pay with USDT'])

@php [$label, $variant] = $payment->badge(); @endphp

@section('client')
<x-ui.page-header icon="wallet" tone="emerald-strong" title="Pay with USDT"
    :breadcrumb="$payment->invoice ? [['Invoices', route('dashboard.invoices')], [$payment->invoice->displayNumber(), route('dashboard.invoices.show', $payment->invoice)], ['USDT']] : [['Wallet', route('dashboard.wallet')], ['USDT']]">
    <p class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-ui.badge :variant="$variant" dot>{{ $label }}</x-ui.badge>
        <span>{{ $payment->invoice ? 'Invoice '.$payment->invoice->displayNumber() : 'Wallet funds' }}</span>
    </p>
</x-ui.page-header>

@if ($payment->status === 'confirmed')
    <x-ui.card as="section" class="max-w-2xl" aria-labelledby="h-done">
        <x-ui.card.header>
            <x-ui.card.title id="h-done" class="flex items-center gap-2"><x-lucide name="badge-check" class="size-5 text-emerald-strong" />Payment confirmed</x-ui.card.title>
            <x-ui.card.description>We received {{ \App\Models\UsdtTransfer::plain($payment->received) }} USDT on {{ $payment->confirmed_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }} IST. {{ $payment->note }}@unless ($payment->invoice) Your wallet balance is now <x-money :amount="$payment->user->wallet_balance" :currency="$payment->user->wallet_currency ?? $payment->credit_currency" class="font-semibold text-ink" />.@endunless</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content><p class="text-sm">Transaction ID</p><x-copy :value="$payment->tx_hash" class="mt-1 text-sm" /></x-ui.card.content>
        <x-ui.card.footer>
            @if ($payment->invoice)<x-ui.button variant="primary" :href="route('dashboard.invoices.show', $payment->invoice)">Open invoice</x-ui.button>@elseif ($topUp = $payment->user->walletTransactions()->where('source', 'topup')->where('reference', $payment->tx_hash)->first()?->invoice)<x-ui.button variant="primary" icon="receipt-indian-rupee" :href="route('dashboard.invoices.show', $topUp)">Open invoice</x-ui.button>@endif
            <x-ui.button variant="outline" icon="wallet" :href="route('dashboard.wallet')">Open wallet</x-ui.button>
        </x-ui.card.footer>
    </x-ui.card>
@elseif ($payment->status === 'rejected')
    <x-ui.alert variant="destructive" title="This payment was not accepted">{{ $payment->note }} If you sent the money, open a support ticket with the transaction ID.</x-ui.alert>
@else
    @php
        $waiting = $payment->status === 'waiting';
        $helpUrl = \App\Support\Phone::whatsapp(config('ambition.contact.whatsapp'), "Hello Support Team, my USDT payment is not added yet.\nPayment ID: USDT-{$payment->id}\nAmount: {$payment->amountText()} USDT on {$payment->networkName()}\nFor: ".($payment->invoice ? 'invoice '.$payment->invoice->displayNumber() : 'wallet funds')."\nI am sending the payment screenshot and the transaction ID here.");
        $ticketUrl = route('dashboard.tickets.create', ['usdt' => $payment->id]);
    @endphp
    <div data-usdt-status="{{ route('dashboard.usdt.status', $payment) }}" data-status="{{ $payment->status }}" data-usdt-id="{{ $payment->id }}" data-left="{{ $waiting ? max(0, (int) now()->diffInSeconds($payment->expires_at, false)) : 0 }}">
    <section class="mb-6 rounded-xl border border-line-sky bg-paper p-5 shadow-[var(--shadow-card)] sm:p-6" aria-label="Payment progress">
        <div class="flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
            <ol class="grid flex-1 grid-cols-3 gap-2 text-center text-xs font-semibold sm:text-sm">
                @foreach ([['send', 'Send USDT', true], ['refresh-cw', 'We confirm it', ! $waiting], ['badge-check', $payment->invoice ? 'Invoice paid' : 'Wallet funded', false]] as $i => [$icon, $text, $on])
                    <li class="flex flex-col items-center gap-2" data-usdt-step="{{ $i + 1 }}" @if ($on) data-on @endif>
                        <span class="grid size-10 place-items-center rounded-full border border-line-strong bg-paper text-ink-soft in-data-on:border-cobalt in-data-on:bg-cobalt in-data-on:text-white"><x-lucide :name="$icon" class="size-5" /></span>
                        <span class="text-ink">{{ $text }}</span>
                    </li>
                @endforeach
            </ol>
            @if ($waiting)
                <div class="rounded-xl bg-cobalt-tint px-6 py-3 text-center">
                    <p class="text-sm">Time left to pay</p>
                    <p class="price font-display text-3xl font-bold text-ink" role="timer" data-usdt-left>{{ $payment->expires_at->timezone('Asia/Kolkata')->format('H:i') }} IST</p>
                </div>
            @endif
        </div>
    </section>
    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <x-ui.card as="section" class="min-w-0" aria-labelledby="h-send">
            <x-ui.card.header border>
                <x-ui.card.title id="h-send">Send USDT on {{ $payment->networkName() }} ({{ $payment->chainName() }})</x-ui.card.title>
                <x-ui.card.description>
                    @if ($payment->status === 'waiting') Pay before {{ $payment->expires_at->timezone('Asia/Kolkata')->format('H:i') }} IST. This page confirms it by itself.
                    @elseif ($payment->status === 'expired') The time for this payment is over. Already sent it? Keep this page open or enter the transaction ID. Otherwise start a new payment.
                    @else We found your transaction. Our team compares the amount and adds it to your wallet. @endif
                </x-ui.card.description>
            </x-ui.card.header>
            <x-ui.card.content class="grid gap-6 pt-5 sm:grid-cols-[auto_minmax(0,1fr)]">
                @if ($qr)<div class="mx-auto w-fit self-start rounded-xl border border-line-sky bg-paper p-3" role="img" aria-label="QR code of the receiving address">{!! $qr !!}</div>@endif
                <dl class="min-w-0 space-y-5">
                    <div>
                        <dt class="text-sm">Send exactly (USDT)</dt>
                        <dd class="mt-1 text-2xl font-bold"><x-copy :value="$payment->amountText()" :mono="false" /></dd>
                    </div>
                    <div>
                        <dt class="text-sm">To this address</dt>
                        <dd class="mt-1 text-sm font-semibold"><x-copy :value="$payment->address" /></dd>
                    </div>
                    <div>
                        <dt class="text-sm">You get</dt>
                        <dd class="mt-1 font-semibold text-ink">@if ($payment->invoice) Invoice {{ $payment->invoice->displayNumber() }} paid (<x-money :amount="$payment->credit_amount" :currency="$payment->credit_currency" />) @else <x-money :amount="$payment->credit_amount" :currency="$payment->credit_currency" /> in your wallet @endif</dd>
                    </div>
                </dl>
            </x-ui.card.content>
            <x-ui.card.footer class="flex-wrap">
                <p class="flex min-w-0 flex-1 items-center gap-2 text-sm" role="status"><x-lucide name="refresh-cw" class="size-4 animate-spin text-cobalt" />Watching the {{ $payment->chainName() }} network for your payment.</p>
                @if ($waiting)<x-ui.button type="button" variant="primary" icon="check" data-usdt-sent hidden>I have sent the payment</x-ui.button>@endif
            </x-ui.card.footer>
        </x-ui.card>

        <div class="flex min-w-0 flex-col gap-6">
            <x-ui.alert variant="warning" icon="triangle-alert" title="Before you send">
                <ul class="list-disc space-y-1 pl-4">
                    <li>Send only USDT, and only on {{ $payment->networkName() }}. Anything else is lost.</li>
                    <li>We must receive exactly {{ $payment->amountText() }} USDT. If your exchange takes a fee from the amount, add the fee on top.</li>
                </ul>
            </x-ui.alert>
            <x-ui.card as="section" aria-labelledby="h-tx">
                <x-ui.card.header>
                    <x-ui.card.title id="h-tx">Sent it already?</x-ui.card.title>
                    <x-ui.card.description>You can wait here, or enter the transaction ID (TxID) and we check it now.</x-ui.card.description>
                </x-ui.card.header>
                <form method="POST" action="{{ route('dashboard.usdt.claim', $payment) }}">
                    @csrf
                    <x-ui.card.content>
                        <x-ui.field name="tx" id="usdt-tx" label="Transaction ID" required maxlength="80" input-class="font-mono" autocomplete="off" spellcheck="false" :placeholder="$payment->network === 'bep20' ? '0x…' : '64 letters and digits'" />
                    </x-ui.card.content>
                    <x-ui.card.footer class="mt-4"><x-ui.button variant="outline" icon="search">Check my payment</x-ui.button></x-ui.card.footer>
                </form>
            </x-ui.card>
            <x-ui.card as="section" aria-labelledby="h-help" data-usdt-help>
                <x-ui.card.header>
                    <x-ui.card.title id="h-help" class="flex items-center gap-2"><x-lucide name="life-buoy" class="size-5 text-rose" />Money sent, but not added?</x-ui.card.title>
                    <x-ui.card.description>It usually takes 1 to 3 minutes. After 5 minutes, send us a screenshot of the payment and the transaction ID. Your money is safe: every payment to this address is recorded.</x-ui.card.description>
                </x-ui.card.header>
                <x-ui.card.footer class="flex-wrap">
                    @if ($helpUrl)<x-ui.button variant="outline" icon="message-circle" :href="$helpUrl" target="_blank" rel="noopener">Support WhatsApp</x-ui.button>@endif
                    <x-ui.button variant="outline" icon="life-buoy" :href="$ticketUrl" target="_blank" rel="noopener">Open a ticket</x-ui.button>
                </x-ui.card.footer>
            </x-ui.card>
        </div>
    </div>

    @if ($waiting)
        {{-- Opened by "I have sent the payment": covers the page until the chain shows the payment (initUsdtStatus in ui.js). --}}
        <dialog id="usdt-wait" class="ui-dialog" data-size="sm" aria-labelledby="usdt-wait-title">
            <div class="grid justify-items-center gap-3 p-6 text-center">
                <span class="grid size-14 place-items-center rounded-full bg-cobalt-tint text-cobalt"><x-lucide name="refresh-cw" class="size-7 animate-spin" /></span>
                <h2 id="usdt-wait-title" class="font-display text-xl font-semibold text-ink">Waiting for your payment</h2>
                <p class="price font-display text-4xl font-bold text-ink" role="timer" data-usdt-elapsed>00:00</p>
                <p class="text-sm">We are watching the {{ $payment->chainName() }} network for <strong class="text-ink">{{ $payment->amountText() }} USDT</strong>. This usually takes 1 to 3 minutes.</p>
                <p class="text-sm font-semibold text-ink">Please keep this page open. It changes by itself when the payment is confirmed.</p>
                <div class="mt-2 w-full rounded-xl border border-line-sky bg-amber-tint p-4 text-left text-sm" data-usdt-late hidden>
                    <p class="font-semibold text-ink">Taking longer than usual</p>
                    <p class="mt-1">Did you send exactly {{ $payment->amountText() }} USDT on {{ $payment->networkName() }}? If yes, contact us with a screenshot of the payment and the transaction ID.</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($helpUrl)<x-ui.button size="sm" variant="primary" icon="message-circle" :href="$helpUrl" target="_blank" rel="noopener">Support WhatsApp</x-ui.button>@endif
                        <x-ui.button size="sm" variant="outline" icon="life-buoy" :href="$ticketUrl" target="_blank" rel="noopener">Open a ticket</x-ui.button>
                    </div>
                </div>
            </div>
            <div class="flex justify-center rounded-b-xl border-t border-line-sky bg-ice/50 px-6 py-4">
                <x-ui.button type="button" variant="outline" data-dialog-close>Show address or enter transaction ID</x-ui.button>
            </div>
        </dialog>
        <dialog id="usdt-leave" class="ui-dialog" data-size="sm" role="alertdialog" aria-labelledby="usdt-leave-title" aria-describedby="usdt-leave-text">
            <div class="grid gap-1.5 p-6">
                <h2 id="usdt-leave-title" class="font-display text-lg font-semibold text-ink">Your payment is not finished</h2>
                <p id="usdt-leave-text" class="text-sm">Stay here until the payment is confirmed. If you already sent it and leave now, it is still added by itself; you find it under Wallet.</p>
            </div>
            <div class="flex flex-col-reverse gap-2 rounded-b-xl border-t border-line-sky bg-ice/50 px-6 py-4 sm:flex-row sm:justify-end">
                <x-ui.button variant="ghost" :href="route('dashboard.wallet')" data-usdt-leave>Leave page</x-ui.button>
                <x-ui.button type="button" variant="primary" data-dialog-close autofocus>Stay on this page</x-ui.button>
            </div>
        </dialog>
    @endif
    </div>
@endif
@endsection
