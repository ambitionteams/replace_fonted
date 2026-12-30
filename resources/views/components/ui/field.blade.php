{{--
    Form field: label + control + hint + validation error, wired with aria-invalid / aria-describedby.
    With an empty slot it renders the control from `type`: any input type, "textarea" or "select" (with :options).
    With a slot, the slot is the control (give it id="{{ $id }}"); the label, hint and error still come from here.
    Errors come from the `bag` error bag for `name` (dot or bracket names). Old input is restored (never for passwords).
    Extra attributes go on the control; `class` goes on the wrapper. x-form.field delegates here.
    <x-ui.field name="email" label="Email" type="email" hint="We send the invoice here." required autocomplete="email" />
--}}
@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'hint' => null, 'id' => null, 'bag' => 'default', 'options' => null, 'placeholder' => null, 'required' => false, 'inputClass' => null])
@php
    $id ??= 'f-'.trim(str_replace(['[', ']', '.'], '-', $name), '-');
    $key = str_replace(['[', ']'], ['.', ''], $name);
    $key = rtrim($key, '.');
    $error = $errors->getBag($bag)->first($key);
    $described = $error ? $id.'-error' : ($hint ? $id.'-hint' : null);
    $current = $type === 'password' ? null : old($key, $value);
    $current = is_array($current) ? (is_array($value) ? null : $value) : $current; // a tampered form sent a list: show the saved value
    // An aria-describedby from the page (e.g. the password rules) is kept next to our own hint or error.
    $described = trim($attributes->get('aria-describedby', '').' '.$described) ?: null;
    $control = $attributes->except(['class', 'aria-describedby'])->merge(array_filter([
        'id' => $id, 'name' => $name, 'aria-invalid' => $error ? 'true' : null, 'aria-describedby' => $described,
        'required' => $required ?: null, 'placeholder' => $placeholder,
    ], fn ($v) => $v !== null))->class($inputClass);
@endphp
<div data-slot="field" {{ $attributes->only('class')->class('grid gap-2') }}>
    @if ($label)<x-ui.label :for="$id" :required="$required">{{ $label }}</x-ui.label>@endif
    @if ($slot->isNotEmpty())
        {{ $slot }}
    @elseif ($type === 'textarea')
        <x-ui.textarea :attributes="$control" :value="$current" />
    @elseif ($type === 'select')
        <x-ui.select :attributes="$control" :options="$options ?? []" :selected="$current" />
    @else
        <x-ui.input :type="$type" :attributes="$control->merge($type === 'password' ? [] : ['value' => $current])" />
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $error }}</p>
    @elseif ($hint)
        <p id="{{ $id }}-hint" class="text-sm text-ink-soft">{{ $hint }}</p>
    @endif
</div>
