{{-- A combined "Pay all" payment. Not a tax document: each invoice it pays keeps its own GST invoice and number. Needs $invoice and $linkRoute. --}}
@php $originals = \App\Models\Invoice::whereIn('id', $invoice->items->pluck('meta.invoice_id')->filter())->get()->keyBy('id'); @endphp
<article class="card mt-6 p-6 sm:p-8 print:border-0 print:shadow-none" aria-labelledby="h-mass">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 id="h-mass" class="text-2xl font-bold">Combined payment</h1>
            <p class="mt-1 text-sm">{{ $invoice->displayNumber() }} · raised {{ $invoice->created_at->format('j M Y') }}</p>
        </div>
        <x-status :status="$invoice->status" />
    </div>
    <p class="mt-4 text-sm">This pays several invoices in one go. It isn't a tax invoice: each invoice below gets its own GST tax invoice number once paid.</p>
    <div class="mt-6 overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-ice text-ink-strong"><tr><th scope="col" class="px-4 py-3 font-semibold">Invoice</th><th scope="col" class="px-4 py-3 font-semibold">Status</th><th scope="col" class="px-4 py-3 text-right font-semibold">Amount</th></tr></thead>
            <tbody class="divide-y divide-line-sky">
                @foreach ($invoice->items as $item)
                    @php $original = $originals[$item->meta['invoice_id'] ?? 0] ?? null; @endphp
                    <tr>
                        <td class="px-4 py-3 font-semibold text-ink">
                            @if ($original)
                                <a href="{{ route($linkRoute, $original) }}" class="text-cobalt hover:underline">{{ $original->displayNumber() }}</a>
                            @else
                                {{ $item->description }}
                            @endif
                        </td>
                        <td class="px-4 py-3">@if ($original)<x-status :status="$original->status" />@endif</td>
                        <td class="px-4 py-3 text-right"><x-money :amount="$item->amount" :currency="$invoice->currency" /></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="border-t border-line-strong"><th scope="row" colspan="2" class="px-4 py-3 text-left font-semibold text-ink">Total</th><td class="px-4 py-3 text-right font-bold text-ink"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td></tr></tfoot>
        </table>
    </div>
</article>
