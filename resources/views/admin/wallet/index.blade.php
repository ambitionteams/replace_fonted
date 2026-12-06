@extends('layouts.admin', ['title' => 'Wallet'])

@section('admin')
<h1 class="text-3xl font-bold">Wallet</h1>
<p class="mt-1 max-w-3xl">Every wallet movement across all clients. To add funds, open the client and use <span class="font-semibold text-ink">Wallet</span> on their page; a top-up always needs the payment's transaction ID.</p>

<div class="mt-6 flex flex-wrap gap-4">
    @forelse ($totals as $row)
        <div class="card px-5 py-4"><p class="text-sm">Held in wallets ({{ $row->wallet_currency }})</p><p class="price font-display text-2xl font-bold text-ink"><x-money :amount="$row->total" :currency="$row->wallet_currency" /></p><p class="text-sm">{{ $row->clients }} {{ \Illuminate\Support\Str::plural('client', $row->clients) }}</p></div>
    @empty
        <div class="card px-5 py-4 text-sm">No client holds a wallet balance.</div>
    @endforelse
</div>

<form method="GET" class="mt-6 flex flex-wrap items-end gap-3" role="search">
    <div><label for="w-q" class="field-label">Client or transaction ID</label><input id="w-q" name="q" value="{{ request('q') }}" class="field py-2.5" type="search"></div>
    <div><label for="w-source" class="field-label">Type</label>
        <select id="w-source" name="source" class="field py-2.5"><option value="">All</option>@foreach (\App\Models\WalletTransaction::SOURCES as $value => $label)<option value="{{ $value }}" @selected(request('source') === $value)>{{ $label }}</option>@endforeach</select></div>
    <button class="btn-outline">Filter</button>
</form>

<div class="card relative mt-6 overflow-x-auto p-2">
    <table class="data-table w-full min-w-[56rem]">
        <caption class="sr-only">Wallet transactions</caption>
        <thead><tr><th scope="col">Date</th><th scope="col">Client</th><th scope="col">Type</th><th scope="col">Transaction ID / note</th><th scope="col">By</th><th scope="col" class="text-right">Amount</th><th scope="col" class="text-right">Balance</th></tr></thead>
        <tbody>
            @forelse ($transactions as $t)
                <tr>
                    <td>{{ $t->created_at->format('j M Y, H:i') }}</td>
                    <td>@if ($t->user)<a href="{{ route('admin.clients.show', $t->user) }}" class="font-semibold text-cobalt hover:underline">{{ $t->user->name }}</a><span class="block break-all text-sm">{{ $t->user->email }}</span>@endif</td>
                    <td>{{ $t->label() }}@if ($t->method)<span class="block text-sm">{{ \App\Models\WalletTransaction::METHODS[$t->method] ?? $t->method }}</span>@endif</td>
                    <td class="break-all text-sm"><span class="font-mono text-ink">{{ $t->reference }}</span>@if ($t->note)<span class="block">{{ $t->note }}</span>@endif</td>
                    <td class="text-sm">{{ $t->staff?->name ?? 'Client' }}</td>
                    <td @class(['text-right font-semibold', 'text-emerald-strong' => $t->type === 'credit', 'text-ink' => $t->type === 'debit'])>{{ $t->type === 'credit' ? '+' : '−' }}<x-money :amount="$t->amount" :currency="$t->currency" /></td>
                    <td class="text-right"><x-money :amount="$t->balance_after" :currency="$t->currency" /></td>
                </tr>
            @empty
                <tr><td colspan="7">No wallet transactions yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $transactions->links() }}</div>
@endsection
