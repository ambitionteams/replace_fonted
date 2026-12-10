{{--
    Checkbox (native input, shadcn/ui look). With `label` (and optional `description`) it renders the whole row;
    without, just the box. Attributes go on the <input>. Pair with a hidden input if the unchecked value must post.
    <x-ui.checkbox name="terms" value="1" label="I agree to the terms" :checked="old('terms')" />
--}}
@props(['label' => null, 'description' => null, 'id' => null, 'checked' => false])
@php $id ??= 'cb-'.\Illuminate\Support\Str::random(6); @endphp
@if ($label)
    <div {{ $attributes->only('class')->class('flex items-start gap-3') }}>
        <input id="{{ $id }}" type="checkbox" class="ui-checkbox peer mt-0.5" @checked($checked) @if ($description) aria-describedby="{{ $id }}-desc" @endif {{ $attributes->except('class') }}>
        <div class="grid gap-1">
            <label for="{{ $id }}" class="cursor-pointer text-sm font-semibold leading-snug text-ink peer-disabled:cursor-not-allowed">{{ $label }}</label>
            @if ($description)<p id="{{ $id }}-desc" class="text-sm text-ink-soft">{{ $description }}</p>@endif
        </div>
    </div>
@else
    <input id="{{ $id }}" type="checkbox" @checked($checked) {{ $attributes->class('ui-checkbox') }}>
@endif
