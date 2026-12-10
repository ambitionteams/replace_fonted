{{--
    Radio (native input, shadcn/ui radio-group item). Group them in a <fieldset> with a <legend>.
    variant="card" renders a selectable tile (border turns cobalt when checked).
    <x-ui.radio name="cycle" value="annually" label="Yearly" description="Save 20%" :checked="true" variant="card" />
--}}
@props(['label' => null, 'description' => null, 'id' => null, 'checked' => false, 'variant' => 'default'])
@php $id ??= 'rd-'.\Illuminate\Support\Str::random(6); @endphp
@if ($label)
    <label for="{{ $id }}" {{ $attributes->only('class')->class([
        'flex cursor-pointer items-start gap-3',
        'rounded-xl border border-line-strong bg-paper p-4 shadow-xs transition-colors hover:border-cobalt/50 has-checked:border-cobalt has-checked:bg-cobalt-tint/50 has-checked:ring-1 has-checked:ring-cobalt has-focus-visible:ring-[3px] has-focus-visible:ring-ring/25' => $variant === 'card',
    ]) }}>
        <input id="{{ $id }}" type="radio" class="ui-radio peer mt-0.5" @checked($checked) {{ $attributes->except('class') }}>
        <span class="grid gap-1">
            <span class="text-sm font-semibold leading-snug text-ink">{{ $label }}</span>
            @if ($description)<span class="text-sm text-ink-soft">{{ $description }}</span>@endif
            {{ $slot }}
        </span>
    </label>
@else
    <input id="{{ $id }}" type="radio" @checked($checked) {{ $attributes->class('ui-radio') }}>
@endif
