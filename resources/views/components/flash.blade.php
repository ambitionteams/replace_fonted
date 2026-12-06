{{-- Session messages after a form post: green success, red error. --}}
@if (session('status'))
    <p role="status" {{ $attributes->class('flex items-start gap-2 rounded-[var(--radius-control)] border border-emerald/30 bg-emerald-tint px-4 py-3 font-medium text-emerald-strong') }}><x-lucide name="circle-check" class="mt-0.5 size-5 shrink-0" />{{ session('status') }}</p>
@endif
@if (session('error'))
    <p role="alert" {{ $attributes->class('flex items-start gap-2 rounded-[var(--radius-control)] border border-danger/30 bg-danger-tint px-4 py-3 font-medium text-danger') }}><x-lucide name="circle-alert" class="mt-0.5 size-5 shrink-0" />{{ session('error') }}</p>
@endif
