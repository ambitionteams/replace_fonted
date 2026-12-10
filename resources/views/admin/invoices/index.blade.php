@extends('layouts.admin', ['title' => 'Invoices'])

@section('admin')
<x-ui.page-header title="Invoices" description="Every GST invoice, paid or due. Open one to record an offline payment or cancel it." />

@include('admin.partials.search', ['placeholder' => 'Invoice number, ID or client email', 'filters' => [
    'status' => ['Status', ['' => 'All', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'cancelled' => 'Cancelled', 'refund_due' => 'Refund due']],
]])

<x-ui.table label="Invoices" :empty="$invoices->isEmpty()" empty-title="No invoices match" empty-icon="receipt-indian-rupee">
    <x-slot:head><th scope="col">Invoice</th><th scope="col">Client</th><th scope="col">Date</th><th scope="col">Due</th><th scope="col" class="num">Total</th><th scope="col">Status</th></x-slot:head>
    @foreach ($invoices as $invoice)
        <tr>
            <td class="whitespace-nowrap"><a href="{{ route('admin.invoices.show', $invoice) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->displayNumber() }}</a></td>
            <td class="max-w-[14rem]"><span class="block truncate" title="{{ $invoice->user->email }}">{{ $invoice->user->email }}</span></td>
            <td class="whitespace-nowrap">{{ $invoice->created_at->format('j M Y') }}</td>
            <td class="whitespace-nowrap">{{ $invoice->due_at->format('j M Y') }}</td>
            <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
            <td><x-status :status="$invoice->status === 'unpaid' && $invoice->due_at->lt(today()) ? 'overdue' : $invoice->status" /></td>
        </tr>
    @endforeach
</x-ui.table>
<div class="mt-4">{{ $invoices->links('admin.partials.pager') }}</div>
@endsection
