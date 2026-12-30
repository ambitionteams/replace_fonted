@extends('layouts.client', ['title' => 'Invoices'])

@section('client')
<x-ui.page-header icon="receipt-indian-rupee" tone="amber-strong" title="Invoices" description="An invoice for every payment and for funds added to your wallet. Open one to print it or save it as a PDF.">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="wallet" :href="route('dashboard.wallet')">Wallet</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@if ($invoices->total() > 0 || $q !== '')
    <x-ui.list-search label="Search your invoices" placeholder="Invoice number, transaction ID or amount" :count="$invoices->total()" />
@endif

<x-ui.table :empty="$invoices->isEmpty()" label="Your invoices" caption="Your invoices" class="[&_caption]:sr-only">
    <x-slot:head><th scope="col">Invoice</th><th scope="col">Date</th><th scope="col">Due</th><th scope="col">Status</th><th scope="col" class="num">Total</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    <x-slot:emptyState>
        @if ($q !== '')
        <x-ui.empty-state icon="search" title="No invoice matches" description="Check the spelling, or clear the search to see all." class="border-0" />
        @else
        <x-ui.empty-state icon="receipt-indian-rupee" title="No invoices yet" description="Your first invoice appears here when you place an order." class="border-0">
            <x-ui.button variant="primary" icon="plus" :href="route('dashboard.order')">Order a service</x-ui.button>
        </x-ui.empty-state>
        @endif
    </x-slot:emptyState>
    @foreach ($invoices as $invoice)
        <tr>
            <td><a href="{{ route('dashboard.invoices.show', $invoice) }}" class="font-semibold text-ink hover:text-cobalt">{{ $invoice->displayNumber() }}</a></td>
            <td class="whitespace-nowrap">{{ ($invoice->paid_at ?? $invoice->created_at)->timezone('Asia/Kolkata')->format('j M Y') }}</td>
            <td class="whitespace-nowrap">@if ($invoice->status === 'unpaid'){{ $invoice->due_at->format('j M Y') }}@else<span class="text-ink-soft">–</span>@endif</td>
            <td><x-status :status="$invoice->status" /></td>
            <td class="num font-semibold text-ink"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
            <td class="text-right">
                @if ($invoice->status === 'unpaid')
                    <x-ui.button size="sm" :href="route('dashboard.invoices.show', $invoice)">Pay<span class="sr-only"> {{ $invoice->displayNumber() }}</span></x-ui.button>
                @else
                    <x-ui.button size="sm" variant="ghost" :href="route('dashboard.invoices.show', $invoice)">View<span class="sr-only"> {{ $invoice->displayNumber() }}</span></x-ui.button>
                @endif
            </td>
        </tr>
    @endforeach
</x-ui.table>
<x-ui.pagination :paginator="$invoices" class="mt-6" />
@endsection
