{{-- Labelled input with its validation error (kept for older views). Delegates to x-ui.field; extra attributes go on the <input>. --}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'id' => null, 'bag' => 'default'])
<x-ui.field :name="$name" :label="$label" :type="$type" :value="$value" :hint="$hint" :id="$id" :bag="$bag" :attributes="$attributes" />
