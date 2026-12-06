@extends('layouts.dashboard', ['title' => 'Invoices'])

@section('dashboard')
<h1 class="text-3xl font-bold">Invoices</h1>
<p class="mt-1">GST tax invoices for every payment. Open one to print it or save it as a PDF.</p>

@if ($invoices->isEmpty())
    <div class="card mt-8 p-8 text-center">
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="receipt-indian-rupee" class="size-6" /></span>
        <p class="mt-4 text-lg font-semibold text-ink">No invoices yet</p>
        <p class="mt-1">Your first invoice appears here when you place an order.</p>
    </div>
@else
    <div class="card mt-8 overflow-x-auto p-0">
        <table class="data-table min-w-[36rem]">
            <caption class="sr-only">Your invoices</caption>
            <thead><tr><th scope="col">Invoice</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col" class="text-right">Total</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
                @foreach ($invoices as $invoice)
                    <tr>
                        <td class="font-semibold text-ink"><a href="{{ route('dashboard.invoices.show', $invoice) }}" class="hover:text-cobalt">{{ $invoice->displayNumber() }}</a></td>
                        <td>{{ ($invoice->paid_at ?? $invoice->created_at)->format('j M Y') }}</td>
                        <td><x-status :status="$invoice->status" /></td>
                        <td class="text-right font-semibold text-ink"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
                        <td class="text-right"><a href="{{ route('dashboard.invoices.show', $invoice) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->status === 'unpaid' ? 'Pay' : 'View' }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-6">{{ $invoices->links() }}</div>
@endif
@endsection
