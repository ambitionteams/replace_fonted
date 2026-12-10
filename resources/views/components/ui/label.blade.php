{{--
    Form label (shadcn/ui label). `for` links it to a control; `required` adds a red asterisk (screen readers rely on the
    control's `required`). <x-ui.label for="email" required>Email</x-ui.label>
--}}
@props(['required' => false])
<label data-slot="label" {{ $attributes->class('flex select-none items-center gap-1.5 text-sm font-semibold leading-snug text-ink peer-disabled:cursor-not-allowed peer-disabled:opacity-60') }}>{{ $slot }}@if ($required)<span class="text-danger" aria-hidden="true">*</span>@endif</label>
