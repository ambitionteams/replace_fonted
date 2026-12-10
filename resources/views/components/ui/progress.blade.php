{{--
    Progress / usage meter (shadcn/ui progress). value of max; level auto turns amber at 80% and red at 95%
    (pass level="good|warn|bad" to force it, auto=false to keep cobalt). label + showValue render a caption row.
    <x-ui.progress :value="$used" :max="$quota" label="Disk" show-value="{{ $used }} of {{ $quota }} GB" />
--}}
@props(['value' => 0, 'max' => 100, 'label' => null, 'showValue' => null, 'level' => null, 'auto' => true])
@php
    $pct = $max > 0 ? max(0, min(100, $value / $max * 100)) : 0;
    $level ??= $auto ? ($pct >= 95 ? 'bad' : ($pct >= 80 ? 'warn' : 'good')) : 'good';
@endphp
<div {{ $attributes->class('grid gap-1.5') }}>
    @if ($label || $showValue)
        <div class="flex items-baseline justify-between gap-3 text-sm">
            @if ($label)<span class="font-semibold text-ink">{{ $label }}</span>@endif
            @if ($showValue)<span class="price text-ink-soft">{{ $showValue }}</span>@endif
        </div>
    @endif
    <div class="meter h-2" data-level="{{ $level }}" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $max }}" aria-valuenow="{{ $value }}" @if ($label) aria-label="{{ $label }}" @endif>
        <span style="width: {{ round($pct, 1) }}%"></span>
    </div>
</div>
