{{-- Period links for the sales report (plain GET links, no JS), as a segmented control. $period: active key; $route: route name; $anchor: optional fragment. --}}
<nav aria-label="Sales period" class="inline-flex max-w-full gap-1 overflow-x-auto rounded-xl bg-ice p-1 ring-1 ring-inset ring-line">
    @foreach (\App\Services\Reports\SalesReport::PERIODS as $key => [$label])
        <a href="{{ route($route, ['period' => $key]) }}{{ isset($anchor) ? '#'.$anchor : '' }}"
           @if ($key === $period) aria-current="true" @endif
           @class(['inline-flex h-8 shrink-0 items-center whitespace-nowrap rounded-lg px-3 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30',
               'bg-paper text-ink shadow-sm' => $key === $period, 'text-ink-soft hover:text-ink' => $key !== $period])>{{ $label }}</a>
    @endforeach
</nav>
