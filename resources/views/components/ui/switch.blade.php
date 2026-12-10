{{--
    Switch (shadcn/ui switch) as a native checkbox with role="switch": posts like a checkbox, Space toggles it.
    With `label` it renders a row (label left, description below, switch right).
    <x-ui.switch name="auto_renew" value="1" label="Auto-renew" description="Renew 7 days before expiry" :checked="$service->auto_renew" />
--}}
@props(['label' => null, 'description' => null, 'id' => null, 'checked' => false])
@php $id ??= 'sw-'.\Illuminate\Support\Str::random(6); @endphp
@if ($label)
    <div {{ $attributes->only('class')->class('flex items-center justify-between gap-4') }}>
        <div class="grid gap-0.5">
            <label for="{{ $id }}" class="cursor-pointer text-sm font-semibold text-ink">{{ $label }}</label>
            @if ($description)<p id="{{ $id }}-desc" class="text-sm text-ink-soft">{{ $description }}</p>@endif
        </div>
        <input id="{{ $id }}" type="checkbox" role="switch" class="ui-switch" @checked($checked) @if ($description) aria-describedby="{{ $id }}-desc" @endif {{ $attributes->except('class') }}>
    </div>
@else
    <input id="{{ $id }}" type="checkbox" role="switch" @checked($checked) {{ $attributes->class('ui-switch') }}>
@endif
