{{--
    Text input (shadcn/ui input). Every attribute goes on the <input>. `icon` puts a Lucide icon inside on the left,
    `invalid` (or aria-invalid) turns the border and focus ring red. Use x-ui.field for label + hint + error.
    <x-ui.input name="q" type="search" icon="search" placeholder="Search clients" />
--}}
@props(['type' => 'text', 'icon' => null, 'invalid' => false])
@php
    $classes = 'h-9.5 w-full min-w-0 rounded-lg border border-input bg-paper px-3 py-1.5 text-sm text-ink shadow-xs transition-[color,box-shadow,border-color] outline-none placeholder:text-ink-soft/70 file:mr-3 file:inline-flex file:h-7 file:rounded-md file:border-0 file:bg-cobalt-tint file:px-2.5 file:text-sm file:font-semibold file:text-cobalt focus-visible:border-ring focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/25 disabled:cursor-not-allowed disabled:bg-ice disabled:opacity-70 read-only:bg-ice/60 aria-invalid:border-danger aria-invalid:ring-[3px] aria-invalid:ring-danger/15'.($icon ? ' pl-9' : '').($type === 'file' ? ' py-1 h-auto' : '');
@endphp
@if ($type === 'password' && ! $icon && $attributes->get('id'))
    {{-- Password box with the show / hide eye on the right. --}}
    <div class="relative min-w-0" data-slot="input-group">
        <input {{ $attributes->only('id') }} type="password" data-slot="input" @if ($invalid) aria-invalid="true" @endif {{ $attributes->except('id')->class($classes.' pr-10') }}>
        <x-password-reveal :for="$attributes->get('id')" />
    </div>
@elseif ($icon)
    <div class="relative min-w-0" data-slot="input-group">
        <x-lucide :name="$icon" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-soft" />
        <input {{ $attributes->only('id') }} type="{{ $type }}" data-slot="input" @if ($invalid) aria-invalid="true" @endif {{ $attributes->except('id')->class($classes) }}>
    </div>
@else
    <input {{ $attributes->only('id') }} type="{{ $type }}" data-slot="input" @if ($invalid) aria-invalid="true" @endif {{ $attributes->except('id')->class($classes) }}>
@endif
