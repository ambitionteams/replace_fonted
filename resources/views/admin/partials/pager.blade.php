{{-- Light pagination for admin lists: $items->links('admin.partials.pager') --}}
@if ($paginator->hasPages())
    <nav aria-label="Pages" class="mt-6 flex flex-wrap items-center justify-between gap-3 text-sm">
        <p>Showing {{ $paginator->firstItem() }} to {{ $paginator->lastItem() }} of {{ number_format($paginator->total()) }}</p>
        <div class="flex gap-2">
            @if ($paginator->onFirstPage())
                <span class="btn-outline pointer-events-none px-3 py-1.5 opacity-50" aria-disabled="true">Previous</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn-outline px-3 py-1.5">Previous</a>
            @endif
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn-outline px-3 py-1.5">Next</a>
            @else
                <span class="btn-outline pointer-events-none px-3 py-1.5 opacity-50" aria-disabled="true">Next</span>
            @endif
        </div>
    </nav>
@endif
