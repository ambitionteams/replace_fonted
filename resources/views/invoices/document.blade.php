{{--
    The invoice (client area and admin), laid out like the owner's WHMCS invoice (2026-12-30) and printed on one page.
    Seller, title and tax lines follow Invoice::isGst(). The PDF twin is App\Services\Billing\InvoicePdf. Needs $invoice.
--}}
@php
    $b = $invoice->billing;
    $gst = $invoice->isGst();
    $seller = $invoice->seller();
    $rows = $invoice->transactions();
    $fromWallet = (float) $invoice->payments->where('status', 'captured')->where('gateway', 'wallet')->sum('amount');
    [$ribbon, $ribbonClass] = match ($invoice->status) {
        'paid' => ['Paid', 'bg-emerald-strong'],
        'unpaid' => ['Unpaid', 'bg-danger'],
        'refunded', 'partially_refunded' => ['Refunded', 'bg-ink-soft'],
        default => [ucfirst($invoice->status), 'bg-ink-soft'],
    };
    $totals = [[$gst ? 'Taxable value' : 'Sub Total', (float) $invoice->subtotal], ...$invoice->taxLines()];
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
<article class="invoice-doc relative mx-auto mt-6 w-full max-w-4xl overflow-hidden rounded-xl border border-line-sky bg-paper p-5 text-sm text-ink-soft shadow-[var(--shadow-card)] sm:p-10 print:mt-0 print:max-w-none print:rounded-none print:border-0 print:p-0 print:text-xs print:shadow-none" aria-labelledby="h-invoice">
    <p class="{{ $ribbonClass }} absolute -right-12 top-7 w-48 rotate-45 py-1.5 text-center font-display text-base font-bold uppercase tracking-wide text-paper print:-right-14 print:top-5">{{ $ribbon }}</p>

    <header>
        <x-logo class="h-8" />
        <div class="mt-14 text-right sm:mt-6 print:mt-16">
            <p class="font-display text-lg font-semibold text-ink">{{ $seller['name'] }}</p>
            @foreach ($seller['lines'] as $line)<p>{{ $line }}</p>@endforeach
            @if ($seller['gstin'])<p>GSTIN: <span class="font-semibold text-ink">{{ $seller['gstin'] }}</span></p>@endif
            @if ($seller['state'])<p>State: {{ $seller['state'] }}</p>@endif
        </div>
    </header>

    <section class="mt-6 flex flex-wrap items-start justify-between gap-x-6 gap-y-2 bg-ice p-3 print:mt-4" aria-label="Number and dates">
        <div>
            <h1 id="h-invoice" class="font-display text-xl font-bold text-ink">{{ $invoice->heading() }}</h1>
            <p class="mt-1">Invoice Date: {{ $invoice->issuedOn()?->format('l, F jS, Y') }}</p>
            @if (! $invoice->isTopUp() && $invoice->due_at)<p>Due Date: {{ $invoice->due_at->format('l, F jS, Y') }}</p>@endif
        </div>
        <div class="sm:text-right">
            @if ($gst)
                <p>Place of supply: <span class="font-semibold text-ink">{{ $invoice->place_of_supply }}</span></p>
                <p>Reverse charge: No</p>
            @endif
            @if ($invoice->order)<p>Order: <span class="font-semibold text-ink">{{ $invoice->order->number }}</span></p>@endif
        </div>
    </section>

    <section class="mt-6 print:mt-4" aria-label="Invoiced to">
        <h2 class="font-semibold text-ink">Invoiced To</h2>
        <p class="font-semibold text-ink">{{ ($b['company'] ?? null) ?: ($b['name'] ?? '') }}</p>
        @if ($b['company'] ?? null)<p>{{ $b['name'] ?? '' }}</p>@endif
        @foreach ($b['address'] ?? [] as $line)<p>{{ $line }}</p>@endforeach
        @if (! empty($b['gstin']))<p>GSTIN: <span class="font-semibold text-ink">{{ $b['gstin'] }}</span></p>@endif
        @if (! empty($b['tax_id']))<p>Tax ID: <span class="font-semibold text-ink">{{ $b['tax_id'] }}</span></p>@endif
        <p class="break-all">{{ $b['email'] ?? '' }}</p>
        @if ($clientNo = $b['client_number'] ?? $invoice->user?->client_number)<p>Client #{{ $clientNo }}</p>@endif
    </section>

    <table class="invoice-table mt-6 print:mt-4">
        <caption class="sr-only">Invoice items</caption>
        <thead><tr><th scope="col">Description</th><th scope="col" class="w-32 sm:w-44">Total</th></tr></thead>
        <tbody>
            @foreach ($invoice->billedItems() as $item)
                <tr><td class="text-ink">{{ $item->publicDescription() }}</td><td class="price text-center text-ink"><x-money :amount="$item->amount" :currency="$invoice->currency" /> {{ $invoice->currency }}</td></tr>
            @endforeach
        </tbody>
        <tfoot>
            @foreach ($totals as [$label, $amount])
                <tr><th scope="row" class="text-right">{{ $label }}</th><td class="price text-center font-semibold text-ink"><x-money :amount="$amount" :currency="$invoice->currency" /> {{ $invoice->currency }}</td></tr>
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
                        <td class="price"><x-money :amount="$row['amount']" :currency="$invoice->currency" /> {{ $invoice->currency }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr><th scope="row" colspan="3" class="text-right">Balance</th><td class="price text-center font-semibold text-ink"><x-money :amount="$invoice->balance()" :currency="$invoice->currency" /> {{ $invoice->currency }}</td></tr></tfoot>
        </table>
    @endif

    <footer class="mt-8 text-center text-xs print:mt-5">
        @if ($invoice->isTopUp())<p>Funds added to the wallet, ready to pay orders and renewals.</p>@endif
        @if ($gst && ! $invoice->wasPaid())<p>The GST invoice with its number is issued when the payment is received.</p>@endif
        <p>This is a computer-generated invoice and needs no signature.</p>
    </footer>
</article>
