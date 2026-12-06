{{-- Technical comparison: plan specs (from PricingService) + feature rows (config 'compare'). --}}
@props(['group', 'rows' => [], 'title' => 'Compare plans in detail'])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $plans = $pricing->plans($group);
    $labels = config('ambition.spec_labels');
    $specKeys = $plans ? array_keys($plans[0]['specs']) : [];
    $unit = ($pricing->group($group)['per'] ?? 'month') === 'year' ? '/yr' : '/mo';
    // A feature row that repeats a spec row (e.g. "WHM access") would show twice: specs win.
    $specLabels = array_map(fn ($k) => mb_strtolower($labels[$k] ?? $k), $specKeys);
    $rows = array_values(array_filter($rows, fn ($r) => ! in_array(mb_strtolower($r[0]), $specLabels, true)));
@endphp
@if ($plans)
<section {{ $attributes->class('mx-auto max-w-7xl px-4 py-20') }}>
    <h2 class="text-3xl font-bold md:text-4xl">{{ $title }}</h2>
    <div class="relative mt-8 overflow-x-auto rounded-[var(--radius-panel)] border border-line shadow-[var(--shadow-card)]">
        <table class="w-full min-w-[680px] text-left">
            <thead class="sticky top-0 bg-ice">
                <tr>
                    <th scope="col" class="w-1/3 px-5 py-4 text-sm font-semibold text-ink-soft">Plan</th>
                    @foreach ($plans as $plan)
                        <th scope="col" class="px-5 py-4">
                            <span class="block font-display text-lg font-semibold text-ink">{{ $plan['name'] }}</span>
                            <span class="text-sm font-normal text-ink-soft"><x-price :plan="$plan['slug']" class="font-semibold text-ink" />{{ $unit }}</span>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($specKeys as $key)
                    <tr>
                        <th scope="row" class="px-5 py-3.5 font-medium text-ink-soft">{{ $labels[$key] ?? ucfirst($key) }}</th>
                        @foreach ($plans as $plan)
                            <td class="px-5 py-3.5 font-semibold text-ink">{{ $plan['specs'][$key] ?? '' }}</td>
                        @endforeach
                    </tr>
                @endforeach
                @foreach ($rows as [$label, $values])
                    <tr>
                        <th scope="row" class="px-5 py-3.5 font-medium text-ink-soft">{{ $label }}</th>
                        @foreach ($plans as $i => $plan)
                            @php $v = $values[$i] ?? false; @endphp
                            <td class="px-5 py-3.5">
                                @if ($v === true)
                                    <x-icon.check class="size-5 text-emerald" /><span class="sr-only">Included</span>
                                @elseif ($v === false)
                                    <x-icon.cross class="size-5 text-ink-soft/50" /><span class="sr-only">Not included</span>
                                @else
                                    <span class="font-semibold text-ink">{{ $v }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif
