{{-- Sub-navigation of Products & pricing (like WHMCS: products and domain pricing are separate screens). --}}
<nav aria-label="Pricing sections" class="mb-6">
    <ul class="flex w-fit max-w-full gap-1 overflow-x-auto rounded-xl bg-ice p-1 ring-1 ring-inset ring-line">
        @foreach ([['admin.pricing', 'Products', 'package', ['admin.pricing', 'admin.pricing.plan']], ['admin.pricing.domains', 'Domain pricing & exchange rates', 'globe', ['admin.pricing.domains']]] as [$route, $label, $icon, $active])
            <li>
                <a href="{{ route($route) }}" @if (request()->routeIs(...$active)) aria-current="page" @endif
                   @class(['inline-flex h-9 items-center gap-2 whitespace-nowrap rounded-lg px-3.5 text-sm font-semibold transition-colors [&>svg]:size-4',
                           'bg-paper text-cobalt shadow-xs ring-1 ring-line-sky' => request()->routeIs(...$active),
                           'text-ink-strong hover:bg-paper/70 hover:text-cobalt' => ! request()->routeIs(...$active)])><x-lucide :name="$icon" />{{ $label }}</a>
            </li>
        @endforeach
    </ul>
</nav>
