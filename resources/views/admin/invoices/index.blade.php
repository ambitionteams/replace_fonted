@extends('layouts.admin', ['title' => 'Invoices'])

@section('admin')
<h1 class="text-3xl font-bold">Invoices</h1>
@include('admin.partials.search', ['placeholder' => 'Invoice number, ID or client email', 'filters' => [
    'status' => ['Status', ['' => 'All', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'cancelled' => 'Cancelled', 'refund_due' => 'Refund due']],
]])

<div class="card mt-6 overflow-x-auto p-2">
    <table class="data-table w-full min-w-[48rem]">
        <caption class="sr-only">Invoices</caption>
        <thead><tr><th scope="col">Invoice</th><th scope="col">Client</th><th scope="col">Date</th><th scope="col">Due</th><th scope="col">Total</th><th scope="col">Status</th></tr></thead>
        <tbody>
            @forelse ($invoices as $invoice)
                <tr>
                    <td><a href="{{ route('admin.invoices.show', $invoice) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->displayNumber() }}</a></td>
                    <td class="break-all">{{ $invoice->user->email }}</td>
                    <td>{{ $invoice->created_at->format('j M Y') }}</td>
                    <td>{{ $invoice->due_at->format('j M Y') }}</td>
                    <td><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
                    <td><x-status :status="$invoice->status === 'unpaid' && $invoice->due_at->lt(today()) ? 'overdue' : $invoice->status" /></td>
                </tr>
            @empty
                <tr><td colspan="6">No invoices match.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $invoices->links('admin.partials.pager') }}
@endsection
