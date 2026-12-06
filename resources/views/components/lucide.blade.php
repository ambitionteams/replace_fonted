{{-- Lucide icon: <x-lucide name="server" class="size-5 text-cobalt" />. Decorative unless a label is given. --}}
@props(['name', 'label' => null, 'stroke' => 1.75])
<svg {{ $attributes->class(['shrink-0'])->merge(['class' => 'size-5']) }} xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $stroke }}" stroke-linecap="round" stroke-linejoin="round" @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" focusable="false" @endif>{!! \App\Support\Icons::paths($name) !!}</svg>
