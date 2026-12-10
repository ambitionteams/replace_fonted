{{--
    Tabs (shadcn/ui tabs, WAI-ARIA tablist). :tabs = [name => label] or [name => [label, icon, count]]; panels are
    x-ui.tabs.panel with the same `name`. Arrow keys / Home / End move between tabs (resources/js/ui.js initTabs).
    `id` prefixes the element ids. variant: pill (segmented, default) | line (underline). hash: open the tab named in the
    URL hash (#billing) and update it on click. Without JS every panel shows.
    <x-ui.tabs id="client" :tabs="['overview' => 'Overview', 'billing' => ['Billing', 'receipt-indian-rupee']]" hash>
        <x-ui.tabs.panel name="overview">…</x-ui.tabs.panel>
    </x-ui.tabs>
--}}
@props(['tabs' => [], 'id' => 'tabs', 'active' => null, 'variant' => 'pill', 'hash' => false, 'label' => null])
@php $active ??= array_key_first($tabs); @endphp
<div data-tabs data-ui-tabs @if ($hash) data-tabs-hash @endif {{ $attributes->class('flex min-w-0 flex-col gap-4') }}>
    <div role="tablist" @if ($label) aria-label="{{ $label }}" @endif @class([
        'flex max-w-full overflow-x-auto',
        'w-fit gap-1 rounded-xl bg-ice p-1 ring-1 ring-inset ring-line' => $variant === 'pill',
        'gap-1 border-b border-line' => $variant === 'line',
    ])>
        @foreach ($tabs as $name => $tab)
            @php [$tabLabel, $tabIcon, $tabCount] = array_pad((array) $tab, 3, null); @endphp
            <button type="button" role="tab" id="{{ $id }}-tab-{{ $name }}" data-tab="{{ $name }}" aria-controls="{{ $id }}-panel-{{ $name }}"
                    aria-selected="{{ $name === $active ? 'true' : 'false' }}" tabindex="{{ $name === $active ? 0 : -1 }}" @class([
                'inline-flex shrink-0 items-center gap-2 whitespace-nowrap text-sm font-semibold text-ink-soft outline-none transition-colors hover:text-ink focus-visible:ring-[3px] focus-visible:ring-ring/30 [&_svg]:size-4',
                'h-8 rounded-lg px-3 aria-selected:bg-paper aria-selected:text-ink aria-selected:shadow-sm' => $variant === 'pill',
                '-mb-px h-10 border-b-2 border-transparent px-3 aria-selected:border-cobalt aria-selected:text-cobalt' => $variant === 'line',
            ])>
                @if ($tabIcon)<x-lucide :name="$tabIcon" />@endif{{ $tabLabel }}
                @if ($tabCount !== null)<span class="rounded-full bg-cobalt-tint px-1.5 text-xs font-bold text-cobalt">{{ $tabCount }}</span>@endif
            </button>
        @endforeach
    </div>
    {{ $slot }}
</div>
