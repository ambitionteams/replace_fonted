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
            <x-ui.card.description>We received {{ \App\Models\UsdtTransfer::plain($payment->received) }} USDT on {{ $payment->confirmed_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }} IST. {{ $payment->note }}</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content><p class="text-sm">Transaction ID</p><x-copy :value="$payment->tx_hash" class="mt-1 text-sm" /></x-ui.card.content>
        <x-ui.card.footer>
            @if ($payment->invoice)<x-ui.button variant="primary" :href="route('dashboard.invoices.show', $payment->invoice)">Open invoice</x-ui.button>@endif
            <x-ui.button :variant="$payment->invoice ? 'outline' : 'primary'" icon="wallet" :href="route('dashboard.wallet')">Open wallet</x-ui.button>
        </x-ui.card.footer>
    </x-ui.card>
@elseif ($payment->status === 'rejected')
    <x-ui.alert variant="destructive" title="This payment was not accepted">{{ $payment->note }} If you sent the money, open a support ticket with the transaction ID.</x-ui.alert>
@else
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]" data-usdt-status="{{ route('dashboard.usdt.status', $payment) }}" data-status="{{ $payment->status }}">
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
            <x-ui.card.footer>
                <p class="flex items-center gap-2 text-sm" role="status"><x-lucide name="refresh-cw" class="size-4 animate-spin text-cobalt" />Watching the {{ $payment->chainName() }} network for your payment.</p>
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
        </div>
    </div>
@endif
@endsection
