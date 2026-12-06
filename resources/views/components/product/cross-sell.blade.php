{{-- "Complete your setup": cards for other products with a live "from" price.
     items: product group keys (config ambition_pricing groups) and/or 'domains' / 'transfer'. --}}
@props(['items' => [], 'title' => 'Complete your setup', 'intro' => 'Everything your website needs, from one provider, on one GST invoice.'])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $icons = config('ambition.group_icons');
    $cards = [];
    foreach ($items as $key) {
        if ($key === 'domains' && $pricing->tld('in')) {
            $cards[] = ['icon' => 'globe', 'name' => 'Domain names', 'text' => 'Register .in, .com, .co.in and more, with renewal prices shown up front.', 'url' => route('domains.index'), 'tld' => 'in', 'action' => 'register'];
        } elseif ($key === 'transfer' && $pricing->tld('com')) {
            $cards[] = ['icon' => 'arrow-right-left', 'name' => 'Transfer a domain', 'text' => 'Move your domain here with zero downtime. One year is added.', 'url' => route('domains.transfer'), 'tld' => 'com', 'action' => 'transfer'];
        } elseif (($group = $pricing->group($key)) && ($url = $pricing->groupUrl($key)) && ($plan = $pricing->cheapestPlan($key))) {
            $cards[] = ['icon' => $icons[$key] ?? 'server', 'name' => $group['name'], 'text' => config("ambition.products.$key.menu", ''), 'url' => $url, 'plan' => $plan, 'unit' => ($group['per'] ?? 'month') === 'year' ? '/yr' : '/mo'];
        }
    }
@endphp
@if ($cards)
<section {{ $attributes->class('bg-paper py-20') }}>
    <div class="mx-auto max-w-7xl px-4">
        <h2 class="text-3xl font-bold md:text-4xl">{{ $title }}</h2>
        <p class="mt-3 max-w-2xl text-lg">{{ $intro }}</p>
        <ul @class(['mt-10 grid gap-5 sm:grid-cols-2', 'lg:grid-cols-3' => count($cards) === 3, 'lg:grid-cols-4' => count($cards) >= 4])>
            @foreach ($cards as $card)
                <li class="card flex flex-col p-6">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt" aria-hidden="true"><x-lucide :name="$card['icon']" /></span>
                    <h3 class="mt-4 text-lg font-bold">{{ $card['name'] }}</h3>
                    <p class="mt-1.5 flex-1">{{ $card['text'] }}</p>
                    <p class="mt-4 text-sm text-ink-soft">From
                        @isset($card['plan'])<x-price :plan="$card['plan']" class="font-display text-xl font-bold text-ink" />{{ $card['unit'] }}
                        @else<x-tld-price :tld="$card['tld']" :action="$card['action']" class="font-display text-xl font-bold text-ink" />/yr @endisset
                    </p>
                    <a href="{{ $card['url'] }}" class="mt-4 inline-flex items-center gap-1.5 font-semibold text-cobalt hover:underline">View {{ $card['name'] }}<x-lucide name="arrow-right" class="size-4" /></a>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endif
