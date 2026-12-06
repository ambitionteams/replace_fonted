@extends('layouts.client', ['title' => 'Wallet'])

@section('client')
<h1 class="text-3xl font-bold">Wallet</h1>
<p class="mt-1">Keep a balance with us and pay orders and renewals in one click at checkout.</p>

<div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
    <section class="card p-6" aria-labelledby="h-balance">
        <h2 id="h-balance" class="flex items-center gap-2 text-lg font-bold"><x-lucide name="wallet" class="size-5 text-cobalt" />Available balance</h2>
        <p class="price mt-4 font-display text-4xl font-bold text-ink"><x-money :amount="$user->wallet_balance" :currency="$currency" /></p>
        <p class="mt-2 text-sm">Choose <span class="font-semibold text-ink">Wallet</span> as the payment method at checkout or on any unpaid invoice.</p>
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('cart.index') }}" class="btn-outline">Go to cart</a>
            <a href="{{ route('dashboard.invoices') }}" class="btn-soft">Unpaid invoices</a>
        </div>
    </section>

    <section class="card p-6" aria-labelledby="h-add">
        <h2 id="h-add" class="text-lg font-bold">Add funds</h2>
        <p class="mt-1 text-sm">Funds are added by our sales team, so you can pay the way that suits you.</p>
        <ol class="mt-4 space-y-3 text-sm">
            @foreach ([
                ['message-circle', 'Message our sales team on WhatsApp with the amount you want to add.'],
                ['indian-rupee', 'Pay by UPI, bank transfer or the method they share with you.'],
                ['badge-check', 'The team adds it to your wallet with the payment\'s transaction ID. It shows below straight away.'],
            ] as [$icon, $text])
                <li class="flex items-start gap-3"><span class="grid size-8 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-4" /></span><span class="pt-1.5">{{ $text }}</span></li>
            @endforeach
        </ol>
        <p class="mt-4 rounded-[var(--radius-control)] bg-ice px-4 py-3 text-sm">Adding funds carries no GST. GST is charged on the invoice when you buy a service with your wallet.</p>
        <div class="mt-5 flex flex-wrap gap-3">
            @if ($whatsappUrl)
                <a href="{{ $whatsappUrl }}" class="btn-primary" rel="noopener" target="_blank"><x-lucide name="message-circle" class="size-4" />Add funds on WhatsApp</a>
            @endif
            <a href="{{ route('sales') }}" class="btn-outline">Contact sales</a>
        </div>
    </section>
</div>

<section class="mt-8" aria-labelledby="h-history">
    <h2 id="h-history" class="text-xl font-bold">Transactions</h2>
    @if ($transactions->isEmpty())
        <div class="card mt-4 p-8 text-center">
            <span class="mx-auto grid size-12 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="wallet" class="size-6" /></span>
            <p class="mt-4 text-lg font-semibold text-ink">No wallet activity yet</p>
            <p class="mt-1">Funds you add and payments you make from your wallet appear here.</p>
        </div>
    @else
        <div class="card mt-4 overflow-x-auto p-0">
            <table class="data-table min-w-[40rem]">
                <caption class="sr-only">Wallet transactions</caption>
                <thead><tr><th scope="col">Date</th><th scope="col">Description</th><th scope="col">Reference</th><th scope="col" class="text-right">Amount</th><th scope="col" class="text-right">Balance</th></tr></thead>
                <tbody>
                    @foreach ($transactions as $t)
                        <tr>
                            <td>{{ $t->created_at->format('j M Y') }}</td>
                            <td>
                                <span class="font-semibold text-ink">{{ $t->label() }}</span>
                                @if ($t->invoice)
                                    <a href="{{ route('dashboard.invoices.show', $t->invoice) }}" class="block text-sm font-semibold text-cobalt hover:underline">{{ $t->invoice->displayNumber() }}</a>
                                @elseif ($t->method)
                                    <span class="block text-sm">{{ \App\Models\WalletTransaction::METHODS[$t->method] ?? $t->method }}</span>
                                @endif
                            </td>
                            <td class="break-all text-sm">{{ $t->source === 'topup' ? $t->reference : '' }}</td>
                            <td @class(['text-right font-semibold', 'text-emerald-strong' => $t->type === 'credit', 'text-ink' => $t->type === 'debit'])>{{ $t->type === 'credit' ? '+' : '−' }}<x-money :amount="$t->amount" :currency="$t->currency" /></td>
                            <td class="text-right"><x-money :amount="$t->balance_after" :currency="$t->currency" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $transactions->links() }}</div>
    @endif
</section>
@endsection
