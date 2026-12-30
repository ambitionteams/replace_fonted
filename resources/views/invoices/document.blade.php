{{--
    The invoice (client area and admin), laid out like the owner's WHMCS invoice (2026-12-30) and printed on one page.
    Only what is on that invoice is printed; the seller follows Invoice::isGst(). The PDF twin is App\Services\Billing\InvoicePdf. Needs $invoice.
--}}
@php
    $b = $invoice->billing;
    $seller = $invoice->seller();
    $rows = $invoice->transactions();
    // "₹1199.00 INR", without a thousands comma, as on the owner's invoice
    $money = fn ($amount) => str_replace(',', '', app(\App\Services\Pricing\PricingService::class)->format((float) $amount, $invoice->currency, 2)).' '.$invoice->currency;
    $fromWallet = (float) $invoice->payments->where('status', 'captured')->where('gateway', 'wallet')->sum('amount');
    [$ribbon, $ribbonClass] = match ($invoice->status) {
        'paid' => ['Paid', 'is-paid'],
        'unpaid' => ['Unpaid', 'is-unpaid'],
        'refunded', 'partially_refunded' => ['Refunded', 'is-other'],
        default => [ucfirst($invoice->status), 'is-other'],
    };
    $totals = [['Sub Total', (float) $invoice->subtotal], ...$invoice->taxLines()];
    if (! $invoice->isTopUp() && $fromWallet <= 0) {
        $totals[] = ['Credit', $invoice->creditApplied()];
    }
    $totals[] = ['Total', (float) $invoice->total];
    if ($fromWallet > 0) {
        $totals[] = ['Paid from wallet', $fromWallet];
    }
    if ($rows === [] && ! $invoice->wasPaid()) {
        $totals[] = ['Balance', $invoice->balance()];
    }
@endphp
<article class="invoice-doc relative mx-auto mt-6 w-full max-w-4xl overflow-hidden rounded-xl border border-line-sky bg-paper p-5 text-sm text-ink shadow-[var(--shadow-card)] sm:p-10 print:mt-0 print:max-w-none print:rounded-none print:border-0 print:p-0 print:text-xs print:shadow-none" aria-labelledby="h-invoice">
    <p class="invoice-ribbon {{ $ribbonClass }}">{{ $ribbon }}</p>

    <header>
        <x-logo class="h-8" />
        <div class="mt-14 text-right sm:mt-12 print:mt-16">
            <p class="text-lg">{{ $seller['name'] }}</p>
            @foreach ($seller['lines'] as $line)<p>{{ $line }}</p>@endforeach
            @if ($seller['gstin'])<p>GSTIN: {{ $seller['gstin'] }}</p>@endif
        </div>
    </header>

    <section class="mt-6 invoice-box p-3 print:mt-4" aria-label="Number and dates">
        <div>
            <h1 id="h-invoice" class="font-display text-xl font-bold text-ink">{{ $invoice->heading() }}</h1>
            <p class="mt-1">Invoice Date: {{ $invoice->issuedOn()?->format('l, F jS, Y') }}</p>
            @if (! $invoice->isTopUp() && $invoice->due_at)<p>Due Date: {{ $invoice->due_at->format('l, F jS, Y') }}</p>@endif
        </div>
    </section>

    <section class="mt-6 print:mt-4" aria-label="Invoiced to">
        <h2 class="font-semibold text-ink">Invoiced To</h2>
        <p>{{ ($b['company'] ?? null) ?: ($b['name'] ?? '') }}</p>
        @if ($b['company'] ?? null)<p>{{ $b['name'] ?? '' }}</p>@endif
        @foreach ($b['address'] ?? [] as $line)<p>{{ $line }}</p>@endforeach
        @if (! empty($b['gstin']))<p>GSTIN: {{ $b['gstin'] }}</p>@endif
    </section>

    <table class="invoice-table mt-6 print:mt-4">
        <caption class="sr-only">Invoice items</caption>
        <thead><tr><th scope="col">Description</th><th scope="col" class="w-32 sm:w-44">Total</th></tr></thead>
        <tbody>
            @foreach ($invoice->billedItems() as $item)
                <tr><td class="text-ink">{{ $item->publicDescription() }}</td><td class="price text-center text-ink">{{ $money($item->amount) }}</td></tr>
            @endforeach
        </tbody>
        <tfoot>
            @foreach ($totals as [$label, $amount])
                <tr><th scope="row" class="text-right">{{ $label }}</th><td class="price text-center font-semibold text-ink">{{ $money($amount) }}</td></tr>
            @endforeach
        </tfoot>
    </table>

    @if ($rows !== [])
        <h2 class="mt-8 font-display text-base font-bold text-ink print:mt-5">Transactions</h2>
        <table class="invoice-table mt-2 table-fixed max-sm:text-xs">
            <thead><tr><th scope="col" class="w-[26%]">Transaction Date</th><th scope="col" class="w-[21%] sm:w-[17%]">Gateway</th><th scope="col">Transaction ID</th><th scope="col" class="w-[25%] sm:w-44">Amount</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="text-center text-ink">
                        <td>{{ $row['date'] }}</td><td>{{ $row['gateway'] }}</td>
                        <td class="break-all">@if ($row['id'] !== '')<x-copy :value="$row['id']" />@endif</td>
                        <td class="price">{{ $money($row['amount']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr><th scope="row" colspan="3" class="text-right">Balance</th><td class="price text-center font-semibold text-ink">{{ $money($invoice->balance()) }}</td></tr></tfoot>
        </table>
    @endif

    @if ($notes = $invoice->printedNotes())
        <section class="mt-6 print:mt-4" aria-label="Notes">
            <h2 class="font-semibold text-ink">Notes</h2>
            <p class="whitespace-pre-line break-words">{{ $notes }}</p>
        </section>
    @endif

</article>
