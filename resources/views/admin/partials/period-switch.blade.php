{{-- Period links for the sales report (plain GET links, no JS). $period: active key; $route: route name; $anchor: optional fragment. --}}
<nav aria-label="Sales period" class="inline-flex flex-wrap gap-1 rounded-[var(--radius-control)] border border-line-sky bg-paper p-1 text-sm">
    @foreach (\App\Services\Reports\SalesReport::PERIODS as $key => [$label])
        <a href="{{ route($route, ['period' => $key]) }}{{ isset($anchor) ? '#'.$anchor : '' }}"
           @if ($key === $period) aria-current="true" @endif
           @class(['rounded-md px-3 py-1.5 font-semibold transition-colors', 'bg-cobalt text-white' => $key === $period, 'text-ink-soft hover:bg-cloud hover:text-cobalt' => $key !== $period])>{{ $label }}</a>
    @endforeach
</nav>
