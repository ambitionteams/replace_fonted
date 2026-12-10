{{--
    Dialog (shadcn/ui dialog) on native <dialog>: modal top layer, focus trapped, Esc closes, focus returns to the opener.
    Open with any element carrying data-dialog-open="{id}" (ui-kit.js); close with data-dialog-close, Esc or a backdrop click.
    Props: id, title, description, size (sm | md | lg | xl), open (show on load, e.g. after a validation error).
    Slots: default (body), `footer` (right-aligned actions).
    <x-ui.button type="button" variant="outline" data-dialog-open="edit-ns">Change nameservers</x-ui.button>
    <x-ui.dialog id="edit-ns" title="Nameservers" description="Changes reach the registry within minutes.">…</x-ui.dialog>
--}}
@props(['id', 'title' => null, 'description' => null, 'size' => 'md', 'open' => false])
<dialog id="{{ $id }}" data-dialog data-size="{{ $size }}" @if ($open) data-open-on-load @endif @if ($title) aria-labelledby="{{ $id }}-title" @endif @if ($description) aria-describedby="{{ $id }}-desc" @endif {{ $attributes->class('ui-dialog') }}>
    <div class="flex items-start justify-between gap-4 px-6 pt-6">
        <div class="grid gap-1.5">
            @if ($title)<h2 id="{{ $id }}-title" class="font-display text-lg font-semibold leading-tight text-ink">{{ $title }}</h2>@endif
            @if ($description)<p id="{{ $id }}-desc" class="text-sm text-ink-soft">{{ $description }}</p>@endif
        </div>
        <button type="button" data-dialog-close class="-mr-2 -mt-2 grid size-8 shrink-0 place-items-center rounded-md text-ink-soft transition-colors hover:bg-cloud hover:text-ink focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30" aria-label="Close"><x-lucide name="x" class="size-4" /></button>
    </div>
    <div class="px-6 pb-6 pt-4">{{ $slot }}</div>
    @isset($footer)
        <div class="flex flex-col-reverse gap-2 rounded-b-xl border-t border-line-sky bg-ice/50 px-6 py-4 sm:flex-row sm:justify-end">{{ $footer }}</div>
    @endisset
</dialog>
