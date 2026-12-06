{{-- Nameservers the domain must use, with copy buttons and the live lookup result (DnsManager::nameserverStatus). --}}
@props(['domain', 'status', 'checkUrl' => null])
<div {{ $attributes->class('rounded-[var(--radius-panel)] border border-line-sky bg-cloud p-5') }}>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h3 class="font-display text-lg font-semibold text-ink">Nameservers</h3>
            <p class="mt-0.5 text-sm">Set these at the registrar so this zone answers for {{ $domain->name }}.</p>
        </div>
        @php
            [$pill, $label, $icon] = match ($status['state']) {
                'ok' => ['pill-good', 'Pointing to this zone', 'circle-check'],
                'other' => ['pill-warn', 'Not pointing here yet', 'triangle-alert'],
                default => ['pill-muted', 'Could not check right now', 'circle-help'],
            };
        @endphp
        <span class="{{ $pill }}"><x-lucide :name="$icon" class="size-3.5" />{{ $label }}</span>
    </div>
    <ul class="mt-4 grid gap-2 sm:grid-cols-2">
        @foreach ($status['expected'] as $i => $ns)
            <li class="flex items-center gap-2 rounded-[var(--radius-control)] border border-line-sky bg-paper px-3 py-2">
                <span class="text-xs font-semibold text-ink-soft">NS{{ $i + 1 }}</span>
                <code class="min-w-0 flex-1 truncate font-mono text-sm text-ink">{{ $ns }}</code>
                <button type="button" data-copy="{{ $ns }}" class="grid size-8 shrink-0 place-items-center rounded-lg text-ink-soft transition-colors hover:bg-cloud hover:text-cobalt" aria-label="Copy {{ $ns }}"><x-lucide name="copy" class="size-4" /></button>
            </li>
        @endforeach
    </ul>
    @if ($status['state'] === 'other')
        <p class="mt-3 text-sm">The domain currently answers from <span class="font-mono text-ink-strong">{{ implode(', ', $status['current']) }}</span>. Changes at the registry can take up to 24 hours to show.</p>
    @endif
    @if ($checkUrl)
        <a href="{{ $checkUrl }}" class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-cobalt hover:underline"><x-lucide name="refresh-cw" class="size-4" />Check again</a>
    @endif
</div>
