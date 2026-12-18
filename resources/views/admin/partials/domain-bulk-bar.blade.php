{{-- "With selected" toolbar for ticked domains: the domain list and the order page share it (admin.domains.bulk).
     Rows add <input type="checkbox" name="ids[]" form="{{ $formId }}" class="{{ $rowClass }}">; $selectAllId ticks them all. --}}
<div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line-sky bg-paper px-4 py-2.5 shadow-xs">
    <form id="{{ $formId }}" method="POST" action="{{ route('admin.domains.bulk') }}" class="flex flex-wrap items-center gap-2" data-domain-bulk data-row-class="{{ $rowClass }}">
        @csrf
        <span class="text-xs font-semibold text-ink-soft">With selected (<span data-bulk-count>0</span>):</span>
        <x-ui.select name="bulk_action" size="sm" aria-label="Bulk action for selected domains" :options="\App\Http\Controllers\Admin\DomainController::BULK_ACTIONS" />
        <x-ui.button type="submit" variant="outline" size="sm" icon="check">Apply</x-ui.button>
    </form>
    @error('ids')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
</div>

@once
@push('scripts')
<script>
document.querySelectorAll('form[data-domain-bulk]').forEach(function (form) {
    const rows = () => document.querySelectorAll('.' + form.dataset.rowClass);
    const counter = form.querySelector('[data-bulk-count]');
    const count = () => Array.from(rows()).filter(cb => cb.checked).length;
    const refresh = () => { counter.textContent = count(); };
    document.addEventListener('change', e => { if (e.target.matches('.' + form.dataset.rowClass + ', [data-select-all]')) refresh(); });
    form.addEventListener('submit', function (e) {
        const n = count();
        if (n === 0) { e.preventDefault(); window.alert('Tick at least one domain first.'); return; }
        const action = form.elements.bulk_action.value;
        const ask = {
            mark_active: 'Mark ' + n + ' domain(s) active? Do this only after they are registered or transferred at the registrar.',
            cancel: 'Cancel ' + n + ' domain(s)? Only the status changes here: nothing is sent to the registrar and invoices are not changed.',
            delete: 'Delete ' + n + ' domain(s) for good? Active domains are skipped. This cannot be undone.',
        }[action];
        if (ask && !window.confirm(ask)) e.preventDefault();
    });
    refresh();
});
document.querySelectorAll('[data-select-all]').forEach(function (all) {
    all.addEventListener('change', function () {
        document.querySelectorAll('.' + all.dataset.selectAll).forEach(cb => { cb.checked = all.checked; });
    });
});
</script>
@endpush
@endonce
