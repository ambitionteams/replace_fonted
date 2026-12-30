{{-- Services list: tick rows (or "all found" for the whole search) and suspend / unsuspend them in one press (owner 2026-12-30). --}}
@php
    $filters = array_filter(request()->only(\App\Http\Controllers\Admin\ServiceController::FILTERS), fn ($v) => filled($v));
    $changeable = ($found['active'] ?? 0) + ($found['suspended'] ?? 0);
@endphp
<form id="services-bulk-form" method="POST" action="{{ route('admin.services.bulk', $filters) }}" class="mb-3 grid gap-2 rounded-xl border border-line-sky bg-paper px-4 py-2.5 shadow-xs" data-found="{{ $changeable }}">
    @csrf
    <div class="flex flex-wrap items-center gap-2">
        <span class="text-xs font-semibold text-ink-soft"><span data-ticked>0</span> selected:</span>
        <x-ui.button size="sm" variant="outline" icon="circle-pause" name="bulk_action" value="suspend">Suspend</x-ui.button>
        <x-ui.button size="sm" variant="outline" icon="circle-play" name="bulk_action" value="unsuspend">Unsuspend</x-ui.button>
        <x-ui.button size="sm" variant="ghost" icon="refresh-cw" name="bulk_action" value="provision">Provision / Retry create</x-ui.button>
        @if ($filters && $changeable > 0)
            <label class="ml-auto flex items-center gap-2 text-sm text-ink-strong"><input type="checkbox" name="all" value="1" class="size-4 rounded border-line-strong"> Select all {{ number_format($changeable) }} found, on every page</label>
        @endif
    </div>
    @unless (\App\Support\WhmcsSync::closed())
        <p class="text-xs text-ink-soft">WHMCS is still open: change services that came from WHMCS there too, or the sync sets the old status again.</p>
    @endunless
    @error('ids')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
</form>

@push('scripts')
<script>
(function () {
    const form = document.getElementById('services-bulk-form');
    const rows = () => [...document.querySelectorAll('.service-row-check')];
    const head = document.getElementById('services-select-all');
    const all = form.elements.all;
    const count = () => all?.checked ? Number(form.dataset.found) : rows().filter(cb => cb.checked).length;
    const show = () => { form.querySelector('[data-ticked]').textContent = count(); };
    head?.addEventListener('change', () => { rows().forEach(cb => { cb.checked = head.checked; }); show(); });
    all?.addEventListener('change', () => { rows().forEach(cb => { cb.checked = all.checked; cb.disabled = all.checked; }); show(); });
    document.addEventListener('change', e => { if (e.target.matches('.service-row-check')) show(); });
    form.addEventListener('submit', function (e) {
        const n = count();
        const ask = {
            suspend: 'Suspend ' + n + ' service(s) on the server? Their websites and email stop working. Files are kept.',
            unsuspend: 'Unsuspend ' + n + ' service(s) on the server? Their websites and email start again.',
            provision: 'Create the account again for ' + n + ' service(s)?',
        }[e.submitter?.value];
        if (n === 0) { e.preventDefault(); window.alert('Tick at least one service first.'); } else if (ask && !window.confirm(ask)) { e.preventDefault(); }
    });
    show();
})();
</script>
@endpush
