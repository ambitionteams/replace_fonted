@extends('layouts.client', ['title' => 'Wallet'])

@section('client')
<x-ui.page-header icon="wallet" tone="emerald-strong" title="Wallet" description="Keep a balance with us and pay orders and renewals in one click at checkout.">
    <x-slot:actions>
        @if ($whatsappUrl)
            <x-ui.button variant="primary" icon="message-circle" :href="$whatsappUrl" rel="noopener" target="_blank">Add funds on WhatsApp</x-ui.button>
        @endif
    </x-slot:actions>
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

    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-add">
        <x-ui.card.header>
            <x-ui.card.title id="h-add">Add funds</x-ui.card.title>
            <x-ui.card.description>Funds are added by our sales team, so you can pay the way that suits you.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content class="space-y-4">
            <ol class="space-y-3 text-sm">
                @foreach ([
                    ['message-circle', 'Message our sales team on WhatsApp with the amount you want to add.'],
                    ['indian-rupee', 'Pay by UPI, bank transfer or the method they share with you.'],
                    ['badge-check', 'The team adds it to your wallet with the payment\'s transaction ID. It shows below straight away.'],
                ] as [$icon, $text])
                    <li class="flex items-start gap-3"><span class="grid size-8 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-4" /></span><span class="pt-1.5">{{ $text }}</span></li>
                @endforeach
            </ol>
            <x-ui.alert icon="info">No GST is added on top when you add funds or pay with your wallet: you pay the price shown, and that is the amount on your invoice.</x-ui.alert>
        </x-ui.card.content>
        <x-ui.card.footer>
            @if ($whatsappUrl)
                <x-ui.button icon="message-circle" :href="$whatsappUrl" rel="noopener" target="_blank">Message sales on WhatsApp</x-ui.button>
            @endif
            <x-ui.button variant="outline" :href="route('sales')">Contact sales</x-ui.button>
        </x-ui.card.footer>
    </x-ui.card>
</div>

<section class="mt-8" aria-labelledby="h-history">
    <h2 id="h-history" class="font-display text-lg font-semibold text-ink">Transactions</h2>
    <x-ui.table :empty="$transactions->isEmpty()" empty-icon="wallet" empty-title="No wallet activity yet" empty-text="Funds you add and payments you make from your wallet appear here."
                label="Wallet transactions" caption="Wallet transactions" class="mt-3 [&_caption]:sr-only">
        <x-slot:head><th scope="col">Date</th><th scope="col">Description</th><th scope="col">Reference</th><th scope="col" class="num">Amount</th><th scope="col" class="num">Balance</th></x-slot:head>
        @foreach ($transactions as $t)
            <tr>
                <td class="whitespace-nowrap">{{ $t->created_at->format('j M Y') }}</td>
                <td>
                    <span class="font-semibold text-ink">{{ $t->label() }}</span>
                    @if ($t->invoice)
                        <a href="{{ route('dashboard.invoices.show', $t->invoice) }}" class="block text-sm font-semibold text-cobalt hover:underline">{{ $t->invoice->displayNumber() }}</a>
                    @elseif ($t->method)
                        <span class="block text-sm">{{ \App\Models\WalletTransaction::METHODS[$t->method] ?? $t->method }}</span>
                    @endif
                </td>
                <td class="break-all font-mono text-xs">{{ $t->source === 'topup' ? $t->reference : '' }}</td>
                <td @class(['num whitespace-nowrap font-semibold', 'text-emerald-strong' => $t->type === 'credit', 'text-ink' => $t->type === 'debit'])>{{ $t->type === 'credit' ? '+' : '−' }}<x-money :amount="$t->amount" :currency="$t->currency" /></td>
                <td class="num whitespace-nowrap"><x-money :amount="$t->balance_after" :currency="$t->currency" /></td>
            </tr>
        @endforeach
    </x-ui.table>
    <x-ui.pagination :paginator="$transactions" class="mt-4" />
</section>
@endsection
