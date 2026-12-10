{{-- A combined "Pay all" payment. Not a tax document: each invoice it pays keeps its own GST invoice and number. Needs $invoice and $linkRoute. --}}
@php $originals = \App\Models\Invoice::whereIn('id', $invoice->items->pluck('meta.invoice_id')->filter())->get()->keyBy('id'); @endphp
<article class="mt-6 rounded-xl border border-line-sky bg-paper p-6 text-ink-soft shadow-[var(--shadow-card)] sm:p-8 print:border-0 print:shadow-none" aria-labelledby="h-mass">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 id="h-mass" class="font-display text-2xl font-bold text-ink">Combined payment</h1>
            <p class="mt-1 text-sm">{{ $invoice->displayNumber() }} · raised {{ $invoice->created_at->format('j M Y') }}</p>
        </div>
        <x-status :status="$invoice->status" />
    </div>
    <x-ui.alert variant="info" class="mt-4">This pays several invoices in one go. It isn't a tax invoice: each invoice below gets its own GST tax invoice number once paid.</x-ui.alert>
    <x-ui.table class="mt-6" label="Invoices in this payment">
        <x-slot:head><th scope="col">Invoice</th><th scope="col">Status</th><th scope="col" class="num">Amount</th></x-slot:head>
        @foreach ($invoice->items as $item)
            @php $original = $originals[$item->meta['invoice_id'] ?? 0] ?? null; @endphp
            <tr>
                <td class="font-semibold text-ink">
                    @if ($original)
                        <a href="{{ route($linkRoute, $original) }}" class="text-cobalt hover:underline">{{ $original->displayNumber() }}</a>
                    @else
                        {{ $item->description }}
                    @endif
                </td>
                <td>@if ($original)<x-status :status="$original->status" />@endif</td>
                <td class="num text-ink"><x-money :amount="$item->amount" :currency="$invoice->currency" /></td>
            </tr>
        @endforeach
        <x-slot:foot><tr><th scope="row" colspan="2" class="px-4 py-3 text-left font-semibold text-ink">Total</th><td class="num px-4 py-3 font-bold text-ink"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td></tr></x-slot:foot>
    </x-ui.table>
</article>
