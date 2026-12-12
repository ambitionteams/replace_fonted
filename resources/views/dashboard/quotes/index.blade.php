@extends('layouts.client', ['title' => 'Quotes'])

@section('client')
<x-ui.page-header icon="file-text" tone="violet" title="Quotes" description="Custom proposals prepared for your account. Accept a quote to generate a payable GST invoice immediately." />

<x-ui.table label="Your quotes" :empty="$quotes->isEmpty()" empty-title="No quotes yet" empty-text="Custom quotes sent by our sales team will show up here." empty-icon="file-text">
    <x-slot:head><th scope="col">Quote #</th><th scope="col">Subject</th><th scope="col">Valid until</th><th scope="col" class="num">Total</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th></x-slot:head>
    @foreach ($quotes as $quote)
        <tr>
            <td class="whitespace-nowrap font-semibold text-cobalt"><a href="{{ route('dashboard.quotes.show', $quote) }}" class="hover:underline">{{ $quote->number }}</a></td>
            <td class="font-medium text-ink">{{ $quote->subject }}</td>
            <td class="whitespace-nowrap">{{ $quote->valid_until?->format('j M Y') }}</td>
            <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$quote->total" :currency="$quote->currency" /></td>
            <td><x-status :status="$quote->isExpired() ? 'expired' : $quote->status" /></td>
            <td class="text-right whitespace-nowrap">
                <x-ui.button variant="outline" size="sm" :href="route('dashboard.quotes.show', $quote)">View<span class="sr-only"> {{ $quote->number }}</span></x-ui.button>
            </td>
        </tr>
    @endforeach
</x-ui.table>
<div class="mt-4">{{ $quotes->links() }}</div>
@endsection
