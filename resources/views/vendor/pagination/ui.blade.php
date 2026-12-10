{{--
    Default pagination view (AppServiceProvider: Paginator::defaultView('pagination::ui')), shadcn/ui pagination look:
    "Showing x to y of z", Previous, numbered pages with ellipses, Next. Works for length-aware paginators;
    simple paginators use pagination::simple-ui.
--}}
@if ($paginator->hasPages())
    @php
        $item = 'inline-flex h-9 min-w-9 items-center justify-center gap-1 rounded-lg px-2.5 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30';
        $idle = $item.' text-ink-strong hover:bg-cloud hover:text-cobalt';
        $off = $item.' pointer-events-none text-ink-soft/60';
    @endphp
    <nav role="navigation" aria-label="Pagination" class="mt-6 flex flex-wrap items-center justify-between gap-3 text-sm">
        @if (method_exists($paginator, 'total'))
            <p class="text-ink-soft">Showing <span class="price font-semibold text-ink">{{ $paginator->firstItem() }}</span> to <span class="price font-semibold text-ink">{{ $paginator->lastItem() }}</span> of <span class="price font-semibold text-ink">{{ number_format($paginator->total()) }}</span></p>
        @endif
        <ul class="flex flex-wrap items-center gap-1">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="{{ $off }}" aria-disabled="true"><x-lucide name="chevron-left" class="size-4" />Previous</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $idle }}"><x-lucide name="chevron-left" class="size-4" />Previous</a>
                @endif
            </li>
            @foreach ($elements ?? [] as $element)
                @if (is_string($element))
                    <li class="max-sm:hidden"><span class="{{ $off }}" aria-hidden="true"><x-lucide name="ellipsis" class="size-4" /></span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li class="max-sm:hidden">
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="{{ $item }} price border border-line-strong bg-paper text-ink shadow-xs">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="{{ $idle }} price" aria-label="Page {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $idle }}">Next<x-lucide name="chevron-right" class="size-4" /></a>
                @else
                    <span class="{{ $off }}" aria-disabled="true">Next<x-lucide name="chevron-right" class="size-4" /></span>
                @endif
            </li>
        </ul>
    </nav>
@endif
