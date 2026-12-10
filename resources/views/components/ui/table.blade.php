{{--
    Data table (shadcn/ui table). Wraps a <table class="ui-table"> in a bordered, horizontally scrolling card.
    Slots: `head` (the <tr> of <th>s), default (tbody rows), optional `foot`. Right-align numbers with class="num".
    empty: when true, the body shows the `emptyState` slot (or a default x-ui.empty-state with emptyTitle/emptyText).
    sticky: header sticks while the wrapper scrolls (give the wrapper a max height with `maxHeight`, e.g. "32rem").
    flush: no outer border/radius (when the table already sits inside a card).
    <x-ui.table :empty="$invoices->isEmpty()" empty-title="No invoices yet">
        <x-slot:head><th>Number</th><th class="num">Total</th></x-slot:head>
        @foreach ($invoices as $i)<tr><td>{{ $i->number }}</td><td class="num"><x-money … /></td></tr>@endforeach
    </x-ui.table>
--}}
@props(['empty' => false, 'emptyTitle' => 'Nothing here yet', 'emptyText' => null, 'emptyIcon' => 'inbox', 'sticky' => false, 'maxHeight' => null, 'flush' => false, 'caption' => null, 'label' => null])
<div data-slot="table" @if ($maxHeight) style="max-height: {{ $maxHeight }}" @endif {{ $attributes->class(['relative w-full overflow-x-auto', 'overflow-y-auto' => $maxHeight, 'rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]' => ! $flush]) }} @if ($label) role="region" aria-label="{{ $label }}" tabindex="0" @endif>
    <table class="ui-table" @if ($sticky) data-sticky @endif>
        @if ($caption)<caption>{{ $caption }}</caption>@endif
        @isset($head)<thead><tr>{{ $head }}</tr></thead>@endisset
        <tbody>
            @if ($empty)
                <tr class="hover:bg-transparent"><td colspan="99" class="p-0">
                    @isset($emptyState){{ $emptyState }}@else<x-ui.empty-state :icon="$emptyIcon" :title="$emptyTitle" :description="$emptyText" class="border-0 shadow-none" />@endisset
                </td></tr>
            @else
                {{ $slot }}
            @endif
        </tbody>
        @isset($foot)<tfoot>{{ $foot }}</tfoot>@endisset
    </table>
</div>
