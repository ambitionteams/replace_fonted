{{--
    The password rules with a live tick or cross while the person types (resources/js/ui.js, initPasswordChecklists).
    Same rules as App\Support\PasswordRules; `mixed` adds upper + lower case (hosting panel passwords).
    <x-password-checklist for="f-password" /> next to <x-ui.field name="password" aria-describedby="f-password-rules" />
--}}
@props(['for', 'mixed' => false])
@php
    $rules = $mixed
        ? ['lower' => 'A small letter', 'upper' => 'A capital letter', 'number' => 'A number', 'length' => \App\Support\PasswordRules::MIN.' characters or more']
        : ['letter' => 'A letter', 'number' => 'A number', 'length' => \App\Support\PasswordRules::MIN.' characters or more'];
@endphp
<div id="{{ $for }}-rules" {{ $attributes->class('text-sm') }} data-password-checklist="{{ $for }}" data-min="{{ \App\Support\PasswordRules::MIN }}">
    <p class="sr-only">Your password needs:</p>
    <ul class="flex flex-wrap gap-x-5 gap-y-1.5">
        @foreach ($rules as $rule => $text)
            <li data-rule="{{ $rule }}" class="group inline-flex items-center gap-1.5 font-medium text-danger data-ok:text-emerald-strong">
                <x-lucide name="circle-x" class="size-4 group-data-ok:hidden" /><x-lucide name="circle-check" class="hidden size-4 group-data-ok:block" />
                <span>{{ $text }}</span><span class="sr-only" data-rule-state>, not yet</span>
            </li>
        @endforeach
    </ul>
</div>
