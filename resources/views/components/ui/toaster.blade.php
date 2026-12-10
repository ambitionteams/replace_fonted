{{--
    Toaster (shadcn/ui sonner): one fixed stack bottom-right for session messages (status, success, warning, error) and
    for toasts raised from JS: window.uiToast('Copied', { tone: 'good' | 'warn' | 'bad' | 'info', title }).
    Success toasts dismiss themselves after 6 s (paused on hover); errors stay until closed. Readable without JS.
    Placed once per shell (admin, client). Do not also print x-flash in the same page.
--}}
@php
    $messages = array_filter([
        ['good', 'circle-check', 'Done', session('status') ?? session('success')],
        ['warn', 'triangle-alert', 'Heads up', session('warning')],
        ['bad', 'circle-alert', 'Something went wrong', session('error')],
    ], fn ($m) => filled($m[3]) && is_string($m[3]));
@endphp
<div data-toaster aria-live="polite" {{ $attributes->class('pointer-events-none fixed bottom-4 right-4 z-[80] flex w-[min(24rem,calc(100vw-2rem))] flex-col gap-3 print:hidden') }}>
    @foreach ($messages as [$tone, $icon, $heading, $text])
        @include('components.ui.partials.toast', compact('tone', 'icon', 'heading', 'text'))
    @endforeach
    @foreach (['good' => 'circle-check', 'warn' => 'triangle-alert', 'bad' => 'circle-alert', 'info' => 'info'] as $tone => $icon)
        <template data-toast-template="{{ $tone }}">@include('components.ui.partials.toast', ['tone' => $tone, 'icon' => $icon, 'heading' => '', 'text' => ''])</template>
    @endforeach
</div>
