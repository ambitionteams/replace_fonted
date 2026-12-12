{{--
    Full technical comparison matrix for a pricing group:
      1. headline specs (plan `specs`), 2. server resources (plan `resources`), 3. feature rows (config 'compare').
    All values come from PricingService; prices in the header follow the currency switcher.
    On desktop the table is not a scroll container, so its header sticks under the site header while you read down.
    On small screens it scrolls sideways and the plan column labels stay in the first column.
--}}
@props(['group', 'rows' => [], 'title' => 'Compare plans in detail', 'intro' => null, 'id' => 'compare', 'surface' => 'bg-paper'])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $plans = $pricing->plans($group);
    $labels = config('ambition.spec_labels');
    $resourceLabels = config('ambition.resource_labels');
    $specKeys = $plans ? array_keys($plans[0]['specs']) : [];
    $resourceKeys = [];
    foreach ($plans as $p) {
        $resourceKeys = array_values(array_unique([...$resourceKeys, ...array_keys($p['resources'] ?? [])]));
    }
    // A headline spec that also has a fuller resource row (cpu, ram, storage) is shown once, as the resource.
    $specKeys = array_values(array_diff($specKeys, $resourceKeys));
    $unit = ($pricing->group($group)['per'] ?? 'month') === 'year' ? '/yr' : '/mo';
    // A feature row that repeats a spec or resource label (e.g. "WHM access") would show twice: specs win.
    $taken = array_map('mb_strtolower', [
        ...array_map(fn ($k) => $labels[$k] ?? $k, $specKeys),
        ...array_map(fn ($k) => $resourceLabels[$k][0] ?? $k, $resourceKeys),
    ]);
    $rows = array_values(array_filter($rows, fn ($r) => ! in_array(mb_strtolower($r[0]), $taken, true)));
    $cols = count($plans) + 1;
@endphp
@if ($plans)
<section id="{{ $id }}" {{ $attributes->class(['scroll-mt-20 py-16 md:py-20', $surface]) }} aria-labelledby="{{ $id }}-title">
<div class="mx-auto max-w-7xl px-4">
    <x-section-heading :id="$id.'-title'" :title="$title" :intro="$intro">
        <x-slot:actions>
            <p class="flex items-center gap-2 text-sm text-ink-soft"><x-lucide name="info" class="size-4 text-cobalt" />Prices per {{ $unit === '/yr' ? 'year' : 'month' }} at the longest term. <x-tax-note /></p>
        </x-slot:actions>
    </x-section-heading>
    <div class="relative mt-10 overflow-x-auto rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)] lg:overflow-visible" role="region" aria-label="{{ $title }}" tabindex="0">
        <table class="w-full min-w-[720px] border-separate border-spacing-0 text-left">
            <caption class="sr-only">{{ $title }}: {{ $pricing->group($group)['name'] }} plans side by side</caption>
            <thead>
                <tr>
                    <th scope="col" class="compare-head w-[30%] rounded-tl-xl px-5 py-4 align-bottom text-sm font-semibold text-ink-soft">Plan</th>
                    @foreach ($plans as $plan)
                        <th scope="col" @class(['compare-head px-5 py-4 align-bottom', 'rounded-tr-xl' => $loop->last])>
                            @if ($plan['featured'])<x-ui.badge variant="popular" icon="star" class="mb-1.5">Most popular</x-ui.badge>@endif
                            <span class="block font-display text-lg font-semibold text-ink">{{ $plan['name'] }}</span>
                            <span class="text-sm font-normal text-ink-soft"><x-price :plan="$plan['slug']" class="font-semibold text-ink" />{{ $unit }}</span>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ([['Plan basics', 'list-checks', $specKeys, 'spec'], ['Server resources', 'cpu', $resourceKeys, 'resource']] as [$heading, $icon, $keys, $kind])
                    @if ($keys)
                        <tr><th scope="colgroup" colspan="{{ $cols }}" class="compare-group"><span class="flex items-center gap-2"><x-lucide :name="$icon" class="size-4 text-cobalt" />{{ $heading }}</span></th></tr>
                        @foreach ($keys as $key)
                            @php
                                $label = $kind === 'spec' ? ($labels[$key] ?? ucfirst($key)) : ($resourceLabels[$key][0] ?? ucfirst($key));
                                $hint = $kind === 'resource' ? ($resourceLabels[$key][2] ?? null) : null;
                            @endphp
                            <tr class="compare-row">
                                <th scope="row" class="px-5 py-3.5 font-medium text-ink-soft">
                                    {{ $label }}
                                    @if ($hint)<span class="block text-xs font-normal text-ink-soft/90">{{ $hint }}</span>@endif
                                </th>
                                @foreach ($plans as $plan)
                                    @php $v = $kind === 'spec' ? ($plan['specs'][$key] ?? null) : ($plan['resources'][$key] ?? null); @endphp
                                    <td class="px-5 py-3.5 font-semibold text-ink">{{ $v ?? '—' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endif
                @endforeach

                @if ($rows)
                    <tr><th scope="colgroup" colspan="{{ $cols }}" class="compare-group"><span class="flex items-center gap-2"><x-lucide name="sparkles" class="size-4 text-cobalt" />Features</span></th></tr>
                    @foreach ($rows as [$label, $values])
                        <tr class="compare-row">
                            <th scope="row" class="px-5 py-3.5 font-medium text-ink-soft">{{ $label }}</th>
                            @foreach ($plans as $i => $plan)
                                @php $v = $values[$i] ?? false; @endphp
                                <td class="px-5 py-3.5">
                                    @if ($v === true)
                                        <span class="grid size-6 place-items-center rounded-full bg-emerald-tint text-emerald-strong"><x-lucide name="check" class="size-4" /></span><span class="sr-only">Included</span>
                                    @elseif ($v === false)
                                        <span class="grid size-6 place-items-center rounded-full bg-ice text-ink-soft"><x-lucide name="minus" class="size-4" /></span><span class="sr-only">Not included</span>
                                    @else
                                        <span class="font-semibold text-ink">{{ $v }}</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                @endif

                <tr>
                    <td class="rounded-bl-xl border-t border-line-sky bg-ice/60 px-5 py-5"></td>
                    @foreach ($plans as $plan)
                        <td @class(['border-t border-line-sky bg-ice/60 px-5 py-5', 'rounded-br-xl' => $loop->last])>
                            <x-add-to-cart :plan="$plan['slug']" :variant="$plan['featured'] ? 'btn-primary' : 'btn-outline'" small>Get {{ $plan['name'] }}</x-add-to-cart>
                        </td>
                    @endforeach
                </tr>
            </tbody>
        </table>
    </div>
</div>
</section>
@endif
