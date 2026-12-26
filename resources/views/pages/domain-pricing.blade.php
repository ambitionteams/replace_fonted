@extends('layouts.app', [
    'title' => 'Domain Pricing: Register, Renew and Transfer',
    'description' => 'Yearly register, renewal and transfer prices for .in, .com, .co.in and every other domain extension we sell, in one list you can filter.',
])

@section('content')
<x-page-hero title="Domain pricing, renewals included." intro="What each extension costs to register, renew and transfer, per year. Filter the list or search for a name.">
    <div class="mt-8 flex flex-wrap gap-3">
        <x-ui.button :href="route('domains.index')" variant="primary" size="lg" icon="search">Search for a domain</x-ui.button>
        <x-ui.button :href="route('domains.transfer')" variant="outline" size="lg">Transfer a domain</x-ui.button>
    </div>
</x-page-hero>

@include('pages.partials.domain-prices')

<x-product.faq-section :items="config('ambition.domain_faq')" title="Domain name questions" />

<x-cta-band copy="domains" :primary-href="route('domains.index')" primary-icon="search" :secondary-href="route('offers')" secondary-icon="tag" />
@endsection
