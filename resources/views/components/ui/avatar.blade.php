{{--
    Avatar (shadcn/ui avatar): image when `src` is set, otherwise up to two initials from `name`.
    size: sm | default | lg. variant: gradient (cobalt→indigo, white text; staff) | soft (cobalt tint; clients).
    <x-ui.avatar :name="$user->name" variant="soft" />
--}}
@props(['name' => '', 'src' => null, 'size' => 'default', 'variant' => 'gradient'])
@php
    $initials = collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    $sizes = ['sm' => 'size-7 text-[0.6875rem]', 'default' => 'size-9 text-sm', 'lg' => 'size-12 text-base'];
@endphp
<span data-slot="avatar" {{ $attributes->class(['relative inline-grid shrink-0 place-items-center overflow-hidden rounded-full font-bold', $sizes[$size] ?? $sizes['default'],
    'bg-linear-to-br from-cobalt to-indigo text-paper' => $variant === 'gradient' && ! $src,
    'bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/15' => $variant === 'soft' && ! $src]) }}>
    @if ($src)<img src="{{ $src }}" alt="{{ $name }}" class="size-full object-cover">@else<span aria-hidden="true">{{ $initials }}</span><span class="sr-only">{{ $name }}</span>@endif
</span>
