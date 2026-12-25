{{-- Shared bulk-action toolbar + total counter + JS select-all binder for high-scale Admin tables. --}}
<div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line-sky bg-paper px-4 py-2.5 shadow-xs">
    <div class="flex flex-wrap items-center gap-3">
        <form id="{{ $formId }}" method="POST" action="{{ $action }}" class="flex flex-wrap items-center gap-2" @isset($ask) data-ask="{{ json_encode($ask) }}" @endisset>
            @csrf
            <span class="text-xs font-semibold text-ink-soft">With selected:</span>
            <x-ui.select name="bulk_action" size="sm" aria-label="Bulk action" :options="$options" />
            <x-ui.button type="submit" variant="outline" size="sm" icon="check">Apply</x-ui.button>
        </form>
        @error('ids')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
    </div>
    @isset($paginator)
        <p class="text-xs text-ink-soft">
            Showing <span class="font-semibold text-ink">{{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }}</span>
            of <span class="font-semibold text-ink">{{ number_format($paginator->total()) }}</span> {{ $noun ?? 'records' }}
        </p>
    @endisset
</div>

@isset($ask)
@push('scripts')
<script>
document.getElementById(@json($formId))?.addEventListener('submit', function (e) {
    const ask = JSON.parse(this.dataset.ask)[this.elements.bulk_action.value];
    if (ask && !window.confirm(ask)) e.preventDefault();
});
</script>
@endpush
@endisset
@isset($selectAllId, $rowClass)
@push('scripts')
<script>
document.getElementById(@json($selectAllId))?.addEventListener('change', function (e) {
    document.querySelectorAll('.' + @json($rowClass)).forEach(cb => { cb.checked = e.target.checked; });
});
</script>
@endpush
@endisset
