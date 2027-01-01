{{-- Homepage: Windows RDP and Residential VPS put forward (owner 2027-01-01). Copy: config('ambition.cloud_computer'), prices: PricingService. --}}
@php
    $copy = config('ambition.cloud_computer');
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $products = array_filter($copy['products'], fn ($p) => $pricing->cheapestPlan($p[0]));
@endphp
@if ($products)
<section class="relative overflow-hidden border-b border-line-sky bg-linear-to-br from-indigo-tint via-paper to-cyan-tint py-16 md:py-24" aria-labelledby="cloud-pc-title">
    <div aria-hidden="true" class="aurora"><span></span><span></span><span></span><span></span></div>
    <div class="relative mx-auto max-w-7xl px-4">
        <div class="grid items-center gap-10 lg:grid-cols-[1.05fr_1fr] lg:gap-14 [&>*]:min-w-0">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full bg-paper px-3 py-1 text-sm font-semibold text-violet shadow-xs ring-1 ring-violet/15"><x-lucide name="sparkles" class="size-4" />{{ $copy['badge'] }}</span>
                <h2 id="cloud-pc-title" class="mt-4 text-balance text-4xl font-bold leading-[1.08] tracking-tight text-ink md:text-5xl">{{ $copy['title'] }} <span class="text-shine">{{ $copy['highlight'] }}</span></h2>
                <p class="mt-5 max-w-xl text-lg text-ink-soft">{{ $copy['intro'] }}</p>
                <div class="mt-8 grid gap-4 sm:grid-cols-2">
                    @foreach ($products as [$group, $icon, $action, $colour])
                        @php $slug = $pricing->cheapestPlan($group); @endphp
                        <a href="{{ $pricing->groupUrl($group) }}" class="tile group flex flex-col p-5" style="--tile: {{ $colour }}">
                            <span class="flex items-center gap-3">
                                <span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                                <span class="min-w-0"><span class="block font-display font-semibold text-ink">{{ $pricing->group($group)['name'] }}</span>
                                    <span class="block text-sm text-ink-soft">from <x-price :plan="$slug" class="font-display text-base font-bold text-ink" />/mo</span></span>
                            </span>
                            <span @class(['mt-4 inline-flex h-11 items-center justify-center gap-2 rounded-lg px-4 font-semibold text-white', 'bg-linear-to-r from-cobalt to-indigo' => $loop->first, 'bg-linear-to-r from-indigo to-violet' => ! $loop->first])>{{ $action }}<x-lucide name="arrow-right" class="size-4.5 transition-transform group-hover:translate-x-1" /></span>
                        </a>
                    @endforeach
                </div>
            </div>
            <x-art.task-night class="w-full" />
        </div>
        <ul class="mt-12 grid gap-4 md:grid-cols-3">
            @foreach ($copy['points'] as [$icon, $title, $text, $colour])
                <li class="tile tile-wash p-5" style="--tile: {{ $colour }}">
                    <span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                    <h3 class="mt-4 font-display text-lg font-semibold leading-snug text-ink">{{ $title }}</h3>
                    <p class="mt-1.5 text-[0.9375rem]">{{ $text }}</p>
                </li>
            @endforeach
        </ul>

        @php $ip = $copy['residential']; @endphp
        @if ($pricing->cheapestPlan('residential'))
        <div class="mt-12 grid gap-8 rounded-2xl border border-line-sky bg-paper p-6 shadow-[var(--shadow-card)] sm:p-8 lg:grid-cols-[1fr_1.15fr] lg:gap-12 lg:p-10 [&>*]:min-w-0">
            <div>
                <h3 class="text-balance font-display text-2xl font-bold tracking-tight text-ink md:text-3xl">{{ $ip['title'] }}</h3>
                <p class="mt-3 text-ink-soft">{{ $ip['intro'] }}</p>
                <ul class="mt-6 grid gap-3">
                    @foreach ($ip['compare'] as [$icon, $who, $address, $seen])
                        <li @class(['flex items-start gap-3.5 rounded-xl border p-4', 'border-line bg-ice' => $loop->first, 'border-violet/30 bg-violet-tint' => ! $loop->first])>
                            <x-lucide :name="$icon" @class(['mt-0.5 size-6 shrink-0', 'text-ink-soft' => $loop->first, 'text-violet' => ! $loop->first]) />
                            <span class="min-w-0"><span class="block text-sm">{{ $who }}</span><span class="block font-display font-semibold text-ink">{{ $address }}</span><span class="block text-sm">{{ $seen }}</span></span>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="flex flex-col">
                <ul class="grid gap-x-8 gap-y-6 sm:grid-cols-2">
                    @foreach ($ip['benefits'] as [$icon, $title, $text])
                        <li>
                            <x-lucide :name="$icon" class="size-6 text-violet" />
                            <h4 class="mt-2.5 font-display text-lg font-semibold leading-snug text-ink">{{ $title }}</h4>
                            <p class="mt-1 text-[0.9375rem]">{{ $text }}</p>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-7 flex flex-wrap items-center gap-x-5 gap-y-3 lg:mt-auto lg:pt-7">
                    <x-ui.button variant="outline" :href="$pricing->groupUrl('residential')" icon="house-wifi">See Residential VPS</x-ui.button>
                    <p class="min-w-0 flex-1 basis-56 text-sm">{{ $ip['note'] }}</p>
                </div>
            </div>
        </div>
        @endif
    </div>
</section>
@endif
