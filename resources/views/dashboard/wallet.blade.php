@extends('layouts.client', ['title' => 'Wallet'])

@section('client')
<x-ui.page-header icon="wallet" tone="emerald-strong" title="Wallet" description="Keep a balance with us and pay orders and renewals in one click at checkout.">
</x-ui.page-header>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
    <section aria-labelledby="h-balance" class="flex min-w-0 flex-col gap-4">
        <h2 id="h-balance" class="sr-only">Available balance</h2>
        <x-ui.stat label="Available balance" icon="wallet" tone="emerald" hint="Choose Wallet as the payment method at checkout or on any unpaid invoice.">
            <x-money :amount="$user->wallet_balance" :currency="$currency" />
        </x-ui.stat>
        <div class="grid grid-cols-2 gap-3">
            <x-ui.button variant="outline" icon="shopping-cart" :href="route('cart.index')">Go to cart</x-ui.button>
            <x-ui.button variant="secondary" icon="receipt-indian-rupee" :href="route('dashboard.invoices')">Unpaid invoices</x-ui.button>
        </div>
    </section>

    <x-ui.card as="section" id="add-funds" class="min-w-0 scroll-mt-24" aria-labelledby="h-add">
        <x-ui.card.header>
            <x-ui.card.title id="h-add">Add funds</x-ui.card.title>
            <x-ui.card.description>Choose how you want to pay.{{ $networks ? ' USDT is added by itself; the rest goes through our sales team.' : '' }}</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content>
            @php
                $tabs = collect($currencies)->map(fn ($c, $code) => $c['symbol'].' '.$code)->all() + ($networks ? ['USDT' => 'USDT'] : []);
                $openTab = $networks && $errors->hasAny(['network', 'amount']) ? 'USDT' : (isset($tabs[$currency]) ? $currency : null);
            @endphp
            <x-ui.tabs id="funds" :tabs="$tabs" :active="$openTab" label="Currency you pay in">
                @foreach ($currencies as $code => $c)
                    <x-ui.tabs.panel :name="$code">
                        <ol class="space-y-3 text-sm">
                            @foreach ([
                                ['message-circle', "Message our sales team on WhatsApp with the amount in {$code}."],
                                $code === 'INR' ? ['indian-rupee', 'Pay by UPI or bank transfer with the details they share.'] : ['credit-card', "Pay by card in {$code} with the payment request they send you."],
                                ['badge-check', 'They add it to your wallet with the transaction ID of your payment.'],
                            ] as [$icon, $text])
                                <li class="flex items-start gap-3"><span class="grid size-8 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-4" /></span><span class="pt-1.5">{{ $text }}</span></li>
                            @endforeach
                        </ol>
                        <div class="mt-5 flex flex-wrap gap-3">
                            @if ($whatsapp[$code])<x-ui.button icon="message-circle" :href="$whatsapp[$code]" rel="noopener" target="_blank">Message sales on WhatsApp</x-ui.button>@endif
                            <x-ui.button variant="outline" :href="route('sales')">Contact sales</x-ui.button>
                        </div>
                    </x-ui.tabs.panel>
                @endforeach
                @if ($networks)
                    <x-ui.tabs.panel name="USDT">
                        <form method="POST" action="{{ route('dashboard.usdt.store') }}" class="grid gap-5" novalidate>
                            @csrf
                            <x-usdt-networks :networks="$networks" />
                            <x-ui.field name="amount" id="usdt-amount" label="Amount in USDT" type="number" step="0.01" :min="$minimum" inputmode="decimal" required
                                :hint="'From '.$minimum.' USDT. 1 USDT adds '.app(\App\Services\Pricing\PricingService::class)->format($perUsdt, $currency, 2).' to your wallet.'" />
                            <div><x-ui.button variant="primary" icon="arrow-right">Show address and QR code</x-ui.button></div>
                        </form>
                    </x-ui.tabs.panel>
                @endif
            </x-ui.tabs>
            <x-ui.alert icon="info" class="mt-5">No GST is added on top when you add funds or pay with your wallet: you pay the price shown, and that is the amount on your invoice.</x-ui.alert>
        </x-ui.card.content>
    </x-ui.card>
</div>

@if ($openUsdt->isNotEmpty())
    <section class="mt-6 grid gap-3" aria-label="Open USDT payments">
        @foreach ($openUsdt as $p)
            <a href="{{ route('dashboard.usdt.show', $p) }}" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line-sky bg-paper p-4 text-sm shadow-xs transition-colors hover:border-cobalt/50">
                <span class="font-semibold text-ink">{{ $p->amountText() }} USDT on {{ $p->networkName() }}</span>
                <x-ui.badge :variant="$p->badge()[1]" dot>{{ $p->badge()[0] }}</x-ui.badge>
            </a>
        @endforeach
    </section>
@endif

<section id="history" class="mt-8 scroll-mt-24" aria-labelledby="h-history">
    <h2 id="h-history" class="font-display text-lg font-semibold text-ink">Transactions</h2>
    @if ($transactions->total() > 0 || $q !== '')
        <x-ui.list-search label="Search your wallet transactions" placeholder="Invoice, amount or transaction ID" anchor="history" :count="$transactions->total()" class="mt-3" />
    @endif
    <x-ui.table :empty="$transactions->isEmpty()" empty-icon="wallet" :empty-title="$q !== '' ? 'No transaction matches' : 'No wallet activity yet'" :empty-text="$q !== '' ? 'Check the number, or clear the search to see all.' : 'Funds you add and payments you make from your wallet appear here.'"
                label="Wallet transactions" caption="Wallet transactions" class="mt-3 [&_caption]:sr-only">
        <x-slot:head><th scope="col">Date</th><th scope="col">Description</th><th scope="col">Reference</th><th scope="col" class="num">Amount</th><th scope="col" class="num">Balance</th></x-slot:head>
        @foreach ($transactions as $t)
            <tr>
                <td class="whitespace-nowrap">{{ $t->created_at->timezone('Asia/Kolkata')->format('j M Y') }}</td>
                <td>
                    <span class="font-semibold text-ink">{{ $t->label() }}</span>
                    @if ($t->invoice)
                        <a href="{{ route('dashboard.invoices.show', $t->invoice) }}" class="block text-sm font-semibold text-cobalt hover:underline">{{ $t->invoice->displayNumber() }}</a>
                    @endif
                    @if ($t->source === 'topup' && $t->method)
                        <span class="block text-sm">{{ \App\Models\WalletTransaction::METHODS[$t->method] ?? $t->method }}</span>
                    @endif
                </td>
                <td class="min-w-48">@if ($t->source === 'topup' && $t->reference)<x-copy :value="$t->reference" class="text-xs" />@endif</td>
                <td @class(['num whitespace-nowrap font-semibold', 'text-emerald-strong' => $t->type === 'credit', 'text-ink' => $t->type === 'debit'])>{{ $t->type === 'credit' ? '+' : '−' }}<x-money :amount="$t->amount" :currency="$t->currency" /></td>
                <td class="num whitespace-nowrap"><x-money :amount="$t->balance_after" :currency="$t->currency" /></td>
            </tr>
        @endforeach
    </x-ui.table>
    <x-ui.pagination :paginator="$transactions" class="mt-4" />
</section>
@endsection
