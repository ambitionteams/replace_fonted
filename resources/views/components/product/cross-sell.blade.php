{{-- "Complete your setup": cards for other products with a live "from" price.
     items: product group keys (config ambition_pricing groups) and/or 'domains' / 'transfer'. --}}
@props(['items' => [], 'title' => 'Complete your setup', 'intro' => 'Everything your website needs, from one provider, on one GST invoice.', 'surface' => 'bg-paper'])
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
@php $xsId = 'more-'.substr(md5($title), 0, 6); @endphp
<section {{ $attributes->class(['py-16 md:py-20', $surface, 'border-y border-line-sky' => $surface === 'bg-cloud']) }} aria-labelledby="{{ $xsId }}">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading :id="$xsId" :title="$title" :intro="$intro" />
        <ul @class(['mt-12 grid gap-5 sm:grid-cols-2', 'lg:grid-cols-3' => count($cards) === 3, 'lg:grid-cols-4' => count($cards) >= 4])>
            @foreach ($cards as $card)
                <x-feature-card :icon="$card['icon']" :title="$card['name']" :href="$card['url']">
                    {{ $card['text'] }}
                    <x-slot:footer>
                        <div class="flex items-end justify-between gap-3 border-t border-line-sky pt-4">
                            <p class="text-sm text-ink-soft">From
                                @isset($card['plan'])<x-price :plan="$card['plan']" class="font-display text-xl font-bold text-ink" />{{ $card['unit'] }}
                                @else<x-tld-price :tld="$card['tld']" :action="$card['action']" class="font-display text-xl font-bold text-ink" />/yr @endisset
                            </p>
                            <span class="grid size-8 shrink-0 place-items-center rounded-full border border-line-sky text-cobalt transition-colors group-hover:border-cobalt group-hover:bg-cobalt-tint" aria-hidden="true"><x-lucide name="arrow-right" class="size-4" /></span>
                        </div>
                    </x-slot:footer>
                </x-feature-card>
            @endforeach
        </ul>
    </div>
</section>
@endif
