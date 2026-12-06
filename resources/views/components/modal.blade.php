{{--
    Modal dialog on the native popover API (opens and closes without JS, Esc and light-dismiss built in).
    Open it with <button type="button" popovertarget="{{ $id }}">. Light theme: white card on a frosted pale backdrop.
--}}
@props(['id', 'title'])
<div id="{{ $id }}" popover {{ $attributes->class('modal') }} role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title">
    <div class="flex items-start justify-between gap-4">
        <h2 id="{{ $id }}-title" class="text-xl font-bold">{{ $title }}</h2>
        <button type="button" popovertarget="{{ $id }}" popovertargetaction="hide" class="icon-btn size-9" aria-label="Close"><x-lucide name="x" class="size-4.5" /></button>
    </div>
    <div class="mt-3">{{ $slot }}</div>
</div>
