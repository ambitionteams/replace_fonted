@extends('layouts.admin', ['title' => 'New quote'])

@section('admin')
<x-ui.page-header icon="file-text" tone="violet" title="New quote" :breadcrumb="[['Quotes', route('admin.quotes')], ['New']]"
    description="Prepare a custom proposal for a client. GST or 0% export tax is computed automatically from their billing address." />

<x-ui.card as="section" class="mb-6" title="1. Find client (optional search)" description="Search if the client is not in the recent list below.">
    <form method="GET" action="{{ route('admin.quotes.create') }}" class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-0 flex-1 basis-56 gap-1.5 sm:max-w-md">
            <x-ui.label for="qf-find">Client name, email, or #</x-ui.label>
            <x-ui.input id="qf-find" name="find" type="search" icon="search" :value="$find" placeholder="Search clients" />
        </div>
        <x-ui.button type="submit" variant="outline" icon="search">Find</x-ui.button>
    </form>
</x-ui.card>

<x-ui.card as="section" :padding="false" aria-labelledby="h-q-form">
    <x-ui.card.header border>
        <x-ui.card.title id="h-q-form">2. Quote details &amp; line items</x-ui.card.title>
        <x-ui.card.description>Add up to 5 items. Empty item rows are ignored cleanly.</x-ui.card.description>
    </x-ui.card.header>

    <form method="POST" action="{{ route('admin.quotes.store') }}" class="grid gap-5 p-6" novalidate>
        @csrf
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
            <x-ui.field name="user_id" id="q-user" label="Client" type="select" class="md:col-span-2"
                :options="$clients->mapWithKeys(fn ($c) => [$c->id => ($c->client_number ? '#'.$c->client_number.' · ' : '').$c->name.' ('.$c->email.')'])->all()"
                :value="$selectedClientId" required />

            <x-ui.field name="valid_until" id="q-valid" label="Valid until" type="date"
                :value="now()->addDays(15)->toDateString()" required />

            <x-ui.field name="currency" id="q-cur" label="Currency (optional)" type="select"
                :options="['' => 'Auto from client address'] + array_combine($currencies, $currencies)" />
        </div>

        <x-ui.field name="subject" id="q-subject" label="Quote subject" placeholder="Dedicated KVM Cluster (1 Year Custom Package)" required />

        <div class="grid gap-3 border-t border-line-sky pt-4">
            <h3 class="text-sm font-semibold text-ink">Line items (before tax)</h3>
            @error('items')<p class="text-sm font-medium text-danger">{{ $message }}</p>@enderror
            @for ($i = 0; $i < 5; $i++)
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,2fr)_8rem_10rem]">
                    <x-ui.field :name="'items['.$i.'][description]'" :id="'qi-desc-'.$i" :label="$i === 0 ? 'Description' : null"
                        :placeholder="'Line item '.($i + 1).' description'" :required="$i === 0" />
                    <x-ui.field :name="'items['.$i.'][sac]'" :id="'qi-sac-'.$i" :label="$i === 0 ? 'SAC' : null"
                        :value="$i === 0 ? config('billing.sac', '998315') : ''" placeholder="998315" />
                    <x-ui.field :name="'items['.$i.'][amount]'" :id="'qi-amt-'.$i" :label="$i === 0 ? 'Amount' : null"
                        type="number" step="0.01" min="0.01" placeholder="0.00" input-class="price" :required="$i === 0" />
                </div>
            @endfor
        </div>

        <x-ui.field name="notes" id="q-notes" type="textarea" rows="3" label="Notes / terms for the client (optional)"
            placeholder="Setup starts within 2 hours of payment. Includes managed migration." />

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-sky pt-4">
            <label class="inline-flex items-center gap-2 text-sm text-ink">
                <input type="checkbox" name="send_now" value="1" checked class="rounded border-line-strong text-cobalt focus:ring-cobalt">
                Email this quote to the client immediately
            </label>
            <div class="flex items-center gap-2">
                <x-ui.button variant="ghost" :href="route('admin.quotes')">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Create quote</x-ui.button>
            </div>
        </div>
    </form>
</x-ui.card>
@endsection
