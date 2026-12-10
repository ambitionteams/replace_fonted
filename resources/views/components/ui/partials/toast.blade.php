{{-- One toast (x-ui.toaster). $tone good | warn | bad | info. --}}
<div data-toast data-tone="{{ $tone }}" role="{{ $tone === 'bad' ? 'alert' : 'status' }}" class="toast pointer-events-auto">
    <span data-toast-icon @class(['grid size-8 shrink-0 place-items-center rounded-full',
        'bg-emerald-tint text-emerald-strong' => $tone === 'good', 'bg-amber-tint text-amber-strong' => $tone === 'warn',
        'bg-danger-tint text-danger' => $tone === 'bad', 'bg-cobalt-tint text-cobalt' => $tone === 'info'])><x-lucide :name="$icon" class="size-4.5" /></span>
    <span class="min-w-0 flex-1 pt-0.5"><span data-toast-title class="block font-semibold text-ink">{{ $heading }}</span><span data-toast-text class="block text-sm">{{ $text }}</span></span>
    <button type="button" data-toast-close class="-mr-1 -mt-1 grid size-8 shrink-0 place-items-center rounded-lg hover:bg-ice hover:text-ink" aria-label="Dismiss"><x-lucide name="x" class="size-4" /></button>
    @if ($tone === 'good')<span class="toast-timer" aria-hidden="true"></span>@endif
</div>
