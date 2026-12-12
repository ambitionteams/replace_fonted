@extends('layouts.client', ['title' => $quote->number])

@section('client')
<x-ui.page-header icon="file-text" tone="violet" :title="$quote->number.' · '.$quote->subject" :breadcrumb="[['Quotes', route('dashboard.quotes')], [$quote->number]]">
    <p class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-status :status="$quote->isExpired() ? 'expired' : $quote->status" />
        <span>Valid until {{ $quote->valid_until?->format('j M Y') }}</span>
    </p>
    <x-slot:actions>
        @if ($quote->invoice)
            <x-ui.button variant="primary" icon="receipt-indian-rupee" :href="route('dashboard.invoices.show', $quote->invoice)">Pay invoice {{ $quote->invoice->displayNumber() }}</x-ui.button>
        @elseif ($quote->canAccept())
            <form method="POST" action="{{ route('dashboard.quotes.decline', $quote) }}" class="inline-flex">@csrf<x-ui.button type="submit" variant="outline" icon="ban">Decline</x-ui.button></form>
            <form method="POST" action="{{ route('dashboard.quotes.accept', $quote) }}" class="inline-flex">@csrf<x-ui.button type="submit" variant="primary" icon="check">Accept &amp; convert to invoice</x-ui.button></form>
        @endif
    </x-slot:actions>
</x-ui.page-header>

<x-ui.card as="section" :padding="false">
    <x-ui.table flush label="Quote line items">
        <x-slot:head><th scope="col">#</th><th scope="col">Description</th><th scope="col">SAC</th><th scope="col" class="num">Taxable value</th></x-slot:head>
        @foreach ($quote->items as $item)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td class="text-ink">{{ $item['description'] ?? '' }}</td>
                <td class="font-mono text-xs">{{ $item['sac'] ?? '998315' }}</td>
                <td class="num price font-semibold text-ink"><x-money :amount="$item['amount'] ?? 0" :currency="$quote->currency" /></td>
            </tr>
        @endforeach
    </x-ui.table>

    <div class="flex flex-wrap justify-between gap-6 border-t border-line-sky p-6">
        <div class="max-w-lg text-sm">
            @if ($quote->notes)
                <p class="font-semibold text-ink">Notes</p>
                <p class="mt-1 whitespace-pre-line text-ink-soft">{{ $quote->notes }}</p>
            @endif
        </div>
        <dl class="price w-full max-w-xs space-y-2 rounded-lg border border-line-sky bg-ice/60 p-4 text-sm">
            <div class="flex justify-between gap-4"><dt>Taxable value</dt><dd class="text-ink"><x-money :amount="$quote->subtotal" :currency="$quote->currency" /></dd></div>
            @foreach ($quote->taxLines() as [$label, $amount])
                <div class="flex justify-between gap-4"><dt>{{ $label }}</dt><dd class="text-ink"><x-money :amount="$amount" :currency="$quote->currency" /></dd></div>
            @endforeach
            <div class="flex justify-between gap-4 border-t border-line-sky pt-2 text-base font-bold text-ink"><dt>Total</dt><dd><x-money :amount="$quote->total" :currency="$quote->currency" /></dd></div>
        </dl>
    </div>
</x-ui.card>
@endsection
