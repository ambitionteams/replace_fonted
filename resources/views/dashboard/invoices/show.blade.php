{{--
    GST invoice. Unpaid: "Proforma invoice" (no tax invoice number yet). Paid: "Tax invoice" with the sequential
    financial-year number, when we have a GSTIN; without one it is titled "Invoice". Print / Save as PDF uses
    the browser (the header, footer, side navigation and pay box are print:hidden).
--}}
@extends('layouts.client', ['title' => $invoice->displayNumber()])

@section('client')
<x-ui.page-header icon="receipt-indian-rupee" tone="amber-strong" :title="$invoice->displayNumber()" :breadcrumb="[['Invoices', route('dashboard.invoices')], [$invoice->displayNumber()]]" class="print:hidden">
    <p class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-status :status="$invoice->status" />
        <span>{{ $invoice->isPaid() ? 'Paid '.$invoice->paid_at?->timezone('Asia/Kolkata')->format('j M Y') : 'Due '.$invoice->due_at->format('j M Y') }}</span>
    </p>
    <x-slot:actions>
        @if (! $invoice->isMassPay())
            <x-ui.button variant="outline" icon="download" :href="route('dashboard.invoices.pdf', $invoice)">Download PDF</x-ui.button>
        @endif
        <x-ui.button type="button" variant="outline" icon="printer" data-print>Print / save as PDF</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@if (! $invoice->legacy_whmcs_invoice_id && ($invoice->status === 'unpaid' || ($invoice->isPaid() && $invoice->paid_at?->gt(now()->subDays(30)))) && $invoice->paysRenewal())
    <x-renewal-notice :invoice="$invoice" :paid="$invoice->isPaid()" class="mb-6 print:hidden" />
@endif

@if ($invoice->status === 'unpaid')
    @php $walletSaves = round($invoice->balance() - $walletPrice, 2) > 0; @endphp
    <x-ui.card as="section" class="group/pay print:hidden" aria-labelledby="h-pay">
        <x-ui.card.header border>
            <x-ui.card.title id="h-pay">Pay <span @class(['group-has-[[value=wallet]:checked]/pay:hidden' => $walletSaves])><x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></span>@if ($walletSaves)<span class="hidden group-has-[[value=wallet]:checked]/pay:inline"><x-money :amount="$walletPrice" :currency="$invoice->currency" /></span>@endif</x-ui.card.title>
            <x-ui.card.description>Due {{ $invoice->due_at->format('j M Y') }}. Services start as soon as payment clears.</x-ui.card.description>
            <x-ui.card.action><x-ui.badge variant="success" icon="shield-check">Secure payment</x-ui.badge></x-ui.card.action>
        </x-ui.card.header>
        @if ($gateways || $walletCanPay)
            <form method="POST" action="{{ route('invoices.pay', $invoice) }}">
                @csrf
                <x-ui.card.content class="pt-5">
                    <fieldset>
                        <legend class="text-sm font-semibold text-ink">Payment method</legend>
                        <div class="mt-3 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                            @foreach ($gateways as $key => $gateway)
                                <x-ui.radio variant="card" name="gateway" :value="$key" :id="'gw-'.$key" :label="$gateway->label()" :description="$gateway->methods()" :checked="$loop->first" />
                            @endforeach
                            <x-wallet-option :can-pay="$walletCanPay" :price="$walletPrice" :currency="$invoice->currency" :no-tax="$walletSaves" :checked="! $gateways" />
                        </div>
                    </fieldset>
                    @error('gateway')<p class="mt-3 flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@enderror
                </x-ui.card.content>
                <x-ui.card.footer class="justify-between">
                    <p class="text-sm">Total to pay <span @class(['group-has-[[value=wallet]:checked]/pay:hidden' => $walletSaves])><x-money :amount="$invoice->balance()" :currency="$invoice->currency" class="font-semibold text-ink" /></span>@if ($walletSaves)<span class="hidden group-has-[[value=wallet]:checked]/pay:inline"><x-money :amount="$walletPrice" :currency="$invoice->currency" class="font-semibold text-ink" /> from your wallet, no GST added on top</span>@endif</p>
                    @if (isset($gateways['sales']))
                        <div class="hidden group-has-[[value=sales]:checked]/pay:block"><x-ui.button variant="primary" size="lg" icon="message-circle" rel="noopener" target="_blank"
                            :href="\App\Services\Payments\SalesTeamGateway::whatsapp('Hello Sales Team, I would like to pay invoice '.$invoice->displayNumber().' ('.$invoice->currency.' '.number_format($invoice->balance(), 2).') by card. Account: '.$invoice->user->email)">Contact sales on WhatsApp</x-ui.button></div>
                    @endif
                    <div class="group-has-[[value=sales]:checked]/pay:hidden"><x-ui.button variant="primary" size="lg" icon="lock">Pay now</x-ui.button></div>
                </x-ui.card.footer>
            </form>
        @else
            <x-ui.card.content class="pt-5">
                <x-ui.alert variant="info">Online payment isn't available for {{ $invoice->currency }} right now. Email <a href="mailto:{{ config('ambition.contact.support_email') }}">{{ config('ambition.contact.support_email') }}</a> and we'll send bank transfer details.</x-ui.alert>
            </x-ui.card.content>
        @endif
    </x-ui.card>

    @php $offline = app(\App\Services\Payments\PaymentGatewaySettings::class)->offlineDetails(); @endphp
    @if ($offline['enabled'])
        <x-ui.card as="section" class="mt-6 print:hidden" :title="$offline['title']" description="Pay directly via bank transfer or UPI, then reply on a ticket with your UTR / transaction reference for activation.">
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-medium text-ink-soft">Invoice reference</dt>
                    <dd class="mt-0.5 font-mono font-semibold text-ink">{{ $invoice->displayNumber() }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-ink-soft">Amount due</dt>
                    <dd class="mt-0.5 font-semibold text-ink"><x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></dd>
                </div>
                @if ($offline['upi_id'])
                    <div class="sm:col-span-2">
                        <dt class="text-xs font-medium text-ink-soft">UPI ID</dt>
                        <dd class="mt-0.5 font-mono text-sm font-semibold text-ink">{{ $offline['upi_id'] }}</dd>
                    </div>
                @endif
                @if ($offline['bank_details'])
                    <div class="sm:col-span-2">
                        <dt class="text-xs font-medium text-ink-soft">Bank account details</dt>
                        <dd class="mt-1 whitespace-pre-line rounded-lg border border-line-sky bg-ice/60 p-3 font-mono text-xs text-ink">{{ $offline['bank_details'] }}</dd>
                    </div>
                @endif
                @if ($offline['instructions'])
                    <div class="sm:col-span-2">
                        <dt class="text-xs font-medium text-ink-soft">Payment instructions</dt>
                        <dd class="mt-0.5 whitespace-pre-line text-ink-strong">{{ $offline['instructions'] }}</dd>
                    </div>
                @endif
            </dl>
        </x-ui.card>
    @endif
@endif

@if ($invoice->isMassPay())
    @include('invoices.mass-pay', ['linkRoute' => 'dashboard.invoices.show'])
@else
    @include('invoices.document')
@endif

@if ($invoice->creditNotes->isNotEmpty())
    <x-ui.card as="section" class="mt-6 print:hidden" aria-labelledby="h-client-cn" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-client-cn">Credit notes &amp; refunds</x-ui.card.title>
            <x-ui.card.description>GST credit notes issued for refunds on this invoice.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.table flush label="Credit notes">
            <x-slot:head><th scope="col">Credit Note #</th><th scope="col">Date</th><th scope="col">Method</th><th scope="col">Reason</th><th scope="col" class="num">Total</th><th scope="col"><span class="sr-only">Download</span></th></x-slot:head>
            @foreach ($invoice->creditNotes as $cn)
                <tr>
                    <td class="whitespace-nowrap font-semibold text-ink">{{ $cn->number }}</td>
                    <td class="whitespace-nowrap">{{ $cn->issued_at?->timezone('Asia/Kolkata')->format('j M Y') }}</td>
                    <td class="text-sm">{{ $cn->methodLabel() }}</td>
                    <td class="text-sm">{{ $cn->reason }}</td>
                    <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$cn->total" :currency="$cn->currency" /></td>
                    <td class="text-right whitespace-nowrap">
                        <x-ui.button variant="outline" size="sm" icon="download" :href="route('dashboard.invoices.credit-note.pdf', [$invoice, $cn])">PDF</x-ui.button>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    </x-ui.card>
@endif
@endsection
