{{-- The GST invoice document (client area and /admin). Needs $invoice. --}}
@php
    $b = $invoice->billing;
    $sellerGstin = config('ambition.gstin');
    $sellerState = config('billing.seller_state');
    $states = config('billing.states');
    $wasPaid = $invoice->isPaid() || in_array($invoice->status, ['partially_refunded', 'refunded'], true);
    $title = ! $wasPaid ? 'Proforma invoice' : ($sellerGstin && ! $invoice->withoutTax() ? 'Tax invoice' : 'Invoice');
    $fromWallet = (float) $invoice->payments->where('status', 'captured')->where('gateway', 'wallet')->sum('amount');
    $words = null;
    if (class_exists(\NumberFormatter::class)) {
        $f = new \NumberFormatter($invoice->currency === 'INR' ? 'en_IN' : 'en_US', \NumberFormatter::SPELLOUT);
        $major = (int) floor((float) $invoice->total);
        $minor = (int) round(((float) $invoice->total - $major) * 100);
        [$unit, $sub] = match ($invoice->currency) {
            'INR' => ['rupees', 'paise'],
            'USD' => ['US dollars', 'cents'],
            'EUR' => ['euros', 'cents'],
            default => [$invoice->currency, 'hundredths'],
        };
        $words = ucfirst($f->format($major)).' '.$unit.($minor ? ' and '.$f->format($minor).' '.$sub : '').' only';
    }
@endphp
<article class="mt-6 rounded-xl border border-line-sky bg-paper p-6 text-ink-soft shadow-[var(--shadow-card)] sm:p-10 print:mt-0 print:border-0 print:p-0 print:shadow-none" aria-labelledby="h-invoice">
    <header class="flex flex-wrap items-start justify-between gap-6 border-b border-line-sky pb-6">
        <div>
            <x-logo class="h-8" />
            <p class="mt-4 font-semibold text-ink">{{ config('ambition.legal_name') }}</p>
            <p class="max-w-xs text-sm">{{ config('ambition.address') }}</p>
            @if ($sellerGstin)<p class="mt-1 text-sm">GSTIN <span class="font-semibold text-ink">{{ $sellerGstin }}</span></p>@endif
            @if ($sellerState && isset($states[$sellerState]))<p class="text-sm">State {{ $states[$sellerState] }} ({{ $sellerState }})</p>@endif
            <p class="text-sm">{{ config('ambition.contact.support_email') }}</p>
        </div>
        <div class="text-left sm:text-right">
            <h1 id="h-invoice" class="font-display text-2xl font-bold text-ink">{{ $title }}</h1>
            <p class="mt-1 font-semibold text-ink">{{ $invoice->displayNumber() }}</p>
            <div class="mt-2"><x-status :status="$invoice->status" /></div>
            <dl class="mt-3 space-y-0.5 text-sm sm:ml-auto sm:w-fit">
                <div><dt class="inline">Issued</dt> <dd class="inline font-semibold text-ink">{{ ($invoice->paid_at ?? $invoice->created_at)->format('j M Y') }}</dd></div>
                @if (! $wasPaid)<div><dt class="inline">Due</dt> <dd class="inline font-semibold text-ink">{{ $invoice->due_at->format('j M Y') }}</dd></div>@endif
                @unless ($invoice->withoutTax())
                <div><dt class="inline">Place of supply</dt> <dd class="inline font-semibold text-ink">{{ $invoice->place_of_supply }}</dd></div>
                <div><dt class="inline">Reverse charge</dt> <dd class="inline font-semibold text-ink">No</dd></div>
                @endunless
            </dl>
        </div>
    </header>

    <section class="grid grid-cols-1 gap-6 border-b border-line-sky py-6 sm:grid-cols-2" aria-label="Billed to">
        <div>
            <h2 class="text-sm font-semibold text-ink-soft">Billed to</h2>
            <p class="mt-1 font-semibold text-ink">{{ $b['company'] ?: $b['name'] }}</p>
            @if ($b['company'])<p class="text-sm">{{ $b['name'] }}</p>@endif
            @foreach ($b['address'] ?? [] as $line)<p class="text-sm">{{ $line }}</p>@endforeach
            @if (! empty($b['gstin']))<p class="mt-1 text-sm">GSTIN <span class="font-semibold text-ink">{{ $b['gstin'] }}</span></p>@endif
            @if (! empty($b['tax_id']))<p class="mt-1 text-sm">Tax ID <span class="font-semibold text-ink">{{ $b['tax_id'] }}</span></p>@endif
            <p class="text-sm">{{ $b['email'] }}</p>
            @if ($clientNo = $b['client_number'] ?? $invoice->user?->client_number)<p class="text-sm">Client #{{ $clientNo }}</p>@endif
        </div>
        @if ($invoice->order)
            <div class="sm:text-right">
                <h2 class="text-sm font-semibold text-ink-soft">Order</h2>
                <p class="mt-1 font-semibold text-ink">{{ $invoice->order->number }}</p>
            </div>
        @endif
    </section>

    <div class="overflow-x-auto">
        <table class="mt-6 w-full sm:min-w-[30rem] overflow-hidden rounded-lg text-left text-sm">
            <caption class="sr-only">Invoice items</caption>
            <thead class="border-b border-line-sky bg-ice text-xs text-ink-strong print:bg-paper">
                <tr><th scope="col" class="py-2.5 pl-3 pr-3 font-semibold">#</th><th scope="col" class="py-2.5 pr-3 font-semibold">Description</th><th scope="col" class="py-2.5 pr-3 text-right font-semibold">{{ $invoice->withoutTax() ? 'Amount' : 'Taxable value' }}</th></tr>
            </thead>
            <tbody>
                @foreach ($invoice->billedItems() as $item)
                    <tr class="border-b border-line-sky align-top">
                        <td class="py-3 pl-3 pr-3">{{ $loop->iteration }}</td>
                        <td class="py-3 pr-3 text-ink">{{ $item->publicDescription() }}</td>
                        <td class="price py-3 pr-3 text-right text-ink"><x-money :amount="$item->amount" :currency="$invoice->currency" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-6 flex flex-wrap justify-between gap-6">
        <div class="max-w-md text-sm">
            @if ($words)<p><span class="text-ink-soft">Amount in words:</span> <span class="font-semibold text-ink">{{ $words }}</span></p>@endif
            @if ($invoice->isTopUp())<p class="mt-2">Funds added to the wallet, ready to pay orders and renewals.</p>@endif
            @if ($invoice->tax_type === 'export')
                <p class="mt-2">Supply meant for export of services under LUT without payment of integrated tax.@if (config('billing.lut_arn')) LUT ARN {{ config('billing.lut_arn') }}.@endif</p>
            @endif
        </div>
        <dl class="price w-full max-w-xs space-y-2 rounded-lg border border-line-sky bg-ice/60 p-4 text-sm print:border-0 print:bg-paper print:p-0">
            <div class="flex justify-between gap-4"><dt>{{ $invoice->withoutTax() ? 'Subtotal' : 'Taxable value' }}</dt><dd class="text-ink"><x-money :amount="$invoice->subtotal" :currency="$invoice->currency" /></dd></div>
            @foreach ($invoice->taxLines() as [$label, $amount])
                <div class="flex justify-between gap-4"><dt>{{ $label }}</dt><dd class="text-ink"><x-money :amount="$amount" :currency="$invoice->currency" /></dd></div>
            @endforeach
            <div class="flex justify-between gap-4 border-t border-line-sky pt-2 text-base font-bold text-ink"><dt>Total</dt><dd><x-money :amount="$invoice->total" :currency="$invoice->currency" /></dd></div>
            @if ($fromWallet > 0)
                <div class="flex justify-between gap-4 font-semibold text-emerald-strong"><dt>Paid from wallet</dt><dd><x-money :amount="$fromWallet" :currency="$invoice->currency" /></dd></div>
            @endif
        </dl>
    </div>

    @php $captured = $invoice->payments->where('status', 'captured'); @endphp
    @if ($captured->isNotEmpty())
        <section class="mt-8 border-t border-line-sky pt-6" aria-labelledby="h-payments">
            <h2 id="h-payments" class="text-sm font-semibold text-ink-soft">Payments</h2>
            <ul class="mt-2 space-y-1 text-sm">
                @foreach ($captured as $payment)
                    <li class="flex flex-wrap justify-between gap-3"><span class="min-w-0 break-all">{{ $payment->updated_at->timezone('Asia/Kolkata')->format('j M Y, g:i a') }} · {{ $payment->methodLabel() }}@if ($payment->reference() !== '') · {{ $payment->reference() }}@endif</span><x-money :amount="$payment->amount" :currency="$payment->currency" class="font-semibold text-ink" /></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($t = $invoice->topUp)
        <section class="mt-8 border-t border-line-sky pt-6" aria-labelledby="h-payments">
            <h2 id="h-payments" class="text-sm font-semibold text-ink-soft">Payment</h2>
            <dl class="mt-2 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[auto_minmax(0,1fr)]">
                <dt>Paid by</dt><dd class="text-ink">{{ \App\Models\WalletTransaction::METHODS[$t->method] ?? 'Payment' }}, {{ $t->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }} IST</dd>
                <dt>Transaction ID</dt><dd class="min-w-0"><x-copy :value="$t->reference" /></dd>
            </dl>
        </section>
    @endif

    <p class="mt-8 border-t border-line-sky pt-6 text-xs">This is a computer-generated invoice and needs no signature. Questions? {{ config('ambition.contact.support_email') }}</p>
</article>
