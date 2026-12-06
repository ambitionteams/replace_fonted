{{-- Labelled input with its validation error. Extra attributes go on the <input>. --}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'id' => null, 'bag' => 'default'])
@php
    $id ??= 'f-'.str_replace(['[', ']', '.'], '-', $name);
    $key = str_replace(['[', ']'], ['.', ''], $name);
    $error = $errors->getBag($bag)->first($key);
@endphp
<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" class="field-label">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
           @if ($type !== 'password') value="{{ old($key, $value) }}" @endif
           @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @elseif ($hint) aria-describedby="{{ $id }}-hint" @endif
           {{ $attributes->except('class')->class('field') }}>
    @if ($error)
        <p id="{{ $id }}-error" class="field-error">{{ $error }}</p>
    @elseif ($hint)
        <p id="{{ $id }}-hint" class="field-hint">{{ $hint }}</p>
    @endif
</div>
