@extends('layouts.admin', ['title' => 'USDT payments'])

@section('admin')
<x-ui.page-header icon="wallet" tone="emerald-strong" title="USDT payments" :breadcrumb="[['Wallet', route('admin.wallet')], ['USDT payments']]" description="Payments with the exact amount are confirmed from the public chain by themselves. You decide only the ones marked “Our team is checking”.">
    <x-slot:actions>
        @can('gateways.manage')<x-ui.button variant="outline" icon="settings" :href="route('admin.gateways').'#gateway-usdt'">USDT settings</x-ui.button>@endcan
    </x-slot:actions>
</x-ui.page-header>

@unless ($enabled)<x-ui.alert variant="warning" class="mb-6">USDT is switched off, or no address is saved. Clients do not see it.</x-ui.alert>@endunless

<form method="GET" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    <div class="grid min-w-0 flex-1 basis-56 gap-1.5 sm:max-w-md">
        <x-ui.label for="u-q">Client, payment ID or transaction ID</x-ui.label>
        <x-ui.input id="u-q" name="q" type="search" icon="search" :value="$q" />
    </div>
    <div class="grid min-w-[10rem] gap-1.5">
        <x-ui.label for="u-status">Status</x-ui.label>
        <x-ui.select id="u-status" name="status" :options="['' => 'All', 'review' => 'To check', 'waiting' => 'Waiting', 'confirmed' => 'Confirmed', 'expired' => 'Time is over', 'rejected' => 'Not accepted']" :selected="$status" />
    </div>
    <x-ui.button variant="outline" icon="list-filter">Filter</x-ui.button>
</form>

<x-ui.table label="USDT payments" :empty="$payments->isEmpty()" empty-title="No USDT payments" empty-icon="wallet">
    <x-slot:head><th scope="col">Date</th><th scope="col">Client</th><th scope="col">For</th><th scope="col" class="num">Asked</th><th scope="col" class="num">Received</th><th scope="col">Transaction ID</th><th scope="col">Status</th></x-slot:head>
    @foreach ($payments as $p)
        @php
            [$label, $variant] = $p->badge();
            $got = $p->received ?? $p->reviewTransfer?->amount;
        @endphp
        <tr>
            <td class="whitespace-nowrap text-sm">{{ $p->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}<span class="block text-xs">USDT-{{ $p->id }}</span></td>
            <td class="max-w-[14rem]"><a href="{{ route('admin.clients.show', $p->user) }}#wallet" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $p->user->name }}</a><span class="block truncate text-xs">{{ $p->user->email }}</span></td>
            <td class="text-sm">@if ($p->invoice)<a href="{{ route('admin.invoices.show', $p->invoice) }}" class="font-semibold text-cobalt hover:underline">{{ $p->invoice->displayNumber() }}</a>@else Wallet @endif<span class="block text-xs"><x-money :amount="$p->credit_amount" :currency="$p->credit_currency" /></span></td>
            <td class="num whitespace-nowrap">{{ $p->amountText() }}<span class="block text-xs">{{ $p->networkName() }}</span></td>
            <td class="num whitespace-nowrap font-semibold text-ink">{{ $got !== null ? \App\Models\UsdtTransfer::plain($got) : '—' }}</td>
            <td class="max-w-[13rem] text-xs">@if ($p->tx_hash)<x-copy :value="$p->tx_hash" />@else — @endif</td>
            <td class="min-w-44">
                <x-ui.badge :variant="$variant">{{ $label }}</x-ui.badge>
                @if ($p->note)<span class="mt-0.5 block text-xs">{{ $p->note }}</span>@endif
                @if ($p->status === 'review')
                    <span class="mt-0.5 block text-xs">Sent {{ $p->reviewTransfer?->sent_at?->timezone('Asia/Kolkata')->format('j M, H:i') }} from {{ \Illuminate\Support\Str::limit((string) $p->reviewTransfer?->from_address, 14) }}</span>
                    @can('wallet.topup')
                        <div class="mt-2 grid gap-2">
                            <form method="POST" action="{{ route('admin.wallet.usdt.approve', $p) }}" data-confirm="Add {{ \App\Models\UsdtTransfer::plain($got ?? '0') }} USDT to the wallet of {{ $p->user->email }}? Transaction IDs are public: be sure this client sent it.">@csrf<x-ui.button size="sm" variant="primary" icon="check">Add to wallet</x-ui.button></form>
                            <form method="POST" action="{{ route('admin.wallet.usdt.reject', $p) }}" class="flex gap-1.5">@csrf
                                <x-ui.input name="reason" required maxlength="200" placeholder="Reason (client sees it)" aria-label="Reason for not accepting" class="h-8 text-xs" />
                                <x-ui.button size="sm" variant="outline">Reject</x-ui.button>
                            </form>
                        </div>
                    @endcan
                @endif
            </td>
        </tr>
    @endforeach
</x-ui.table>
<x-ui.pagination :paginator="$payments" class="mt-4" />

@if ($unmatched->isNotEmpty())
    <section class="mt-8" aria-labelledby="h-unmatched">
        <h2 id="h-unmatched" class="font-display text-lg font-semibold text-ink">Received without a request</h2>
        <p class="text-sm">USDT that reached your address but fits no payment. Know who sent it? Add it under Wallet with method USDT and this transaction ID.</p>
        <x-ui.table label="USDT received without a request" class="mt-3">
            <x-slot:head><th scope="col">Date</th><th scope="col">Network</th><th scope="col" class="num">USDT</th><th scope="col">From</th><th scope="col">Transaction ID</th></x-slot:head>
            @foreach ($unmatched as $t)
                <tr>
                    <td class="whitespace-nowrap text-sm">{{ $t->sent_at?->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</td>
                    <td class="text-sm">{{ strtoupper($t->network) }}</td>
                    <td class="num font-semibold text-ink">{{ \App\Models\UsdtTransfer::plain($t->amount) }}</td>
                    <td class="max-w-[13rem] break-all font-mono text-xs">{{ $t->from_address }}</td>
                    <td class="max-w-[16rem] text-xs"><x-copy :value="$t->tx_hash" />@if ($used = \App\Support\TransactionIds::usedBy($t->tx_hash))<span class="block">{{ ucfirst($used) }}</span>@endif</td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pagination :paginator="$unmatched" class="mt-4" />
    </section>
@endif
@endsection
