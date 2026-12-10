{{--
    Multi-line text (shadcn/ui textarea). Slot = initial value (or pass :value). Attributes go on the <textarea>.
    <x-ui.textarea name="message" rows="5">{{ old('message') }}</x-ui.textarea>
--}}
@props(['invalid' => false, 'value' => null])
<textarea data-slot="textarea" @if ($invalid) aria-invalid="true" @endif {{ $attributes->class('flex min-h-20 w-full rounded-lg border border-input bg-paper px-3 py-2 text-sm text-ink shadow-xs transition-[color,box-shadow,border-color] outline-none placeholder:text-ink-soft/70 focus-visible:border-ring focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/25 disabled:cursor-not-allowed disabled:bg-ice disabled:opacity-70 aria-invalid:border-danger aria-invalid:ring-[3px] aria-invalid:ring-danger/15') }}>{{ $value ?? $slot }}</textarea>
