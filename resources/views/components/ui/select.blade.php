{{--
    Native <select> styled like shadcn/ui select (keeps native keyboard, mobile pickers and form posting).
    Either pass :options (value => label, or value => [group label => [value => label]]) + :selected + placeholder,
    or write <option>s in the slot. size: sm | default.
    <x-ui.select name="status" :options="['' => 'All', 'paid' => 'Paid']" :selected="request('status')" />
--}}
@props(['options' => null, 'selected' => null, 'placeholder' => null, 'invalid' => false, 'size' => 'default'])
@php $selected = is_array($selected) ? null : $selected; @endphp
<div class="relative min-w-0" data-slot="select">
    <select data-slot="select-trigger" @if ($invalid) aria-invalid="true" @endif {{ $attributes->class([
        'w-full min-w-0 cursor-pointer appearance-none rounded-lg border border-input bg-paper pl-3 pr-9 text-sm text-ink shadow-xs transition-[color,box-shadow,border-color] outline-none focus-visible:border-ring focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/25 disabled:cursor-not-allowed disabled:bg-ice disabled:opacity-70 aria-invalid:border-danger aria-invalid:ring-[3px] aria-invalid:ring-danger/15',
        'h-9.5 py-1.5' => $size !== 'sm',
        'h-8 py-1' => $size === 'sm',
    ]) }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @if ($options !== null)
            @foreach ($options as $value => $label)
                @if (is_array($label))
                    <optgroup label="{{ $value }}">
                        @foreach ($label as $v => $l)<option value="{{ $v }}" @selected((string) $selected === (string) $v)>{{ $l }}</option>@endforeach
                    </optgroup>
                @else
                    <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $label }}</option>
                @endif
            @endforeach
        @endif
        {{ $slot }}
    </select>
    <x-lucide name="chevron-down" class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-ink-soft" />
</div>
