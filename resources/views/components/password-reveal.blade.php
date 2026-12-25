{{-- The eye inside a password box: shows / hides what is typed (resources/js/ui.js, data-reveal). Put it in a `relative` wrapper with the input. --}}
@props(['for'])
<button type="button" data-reveal="{{ $for }}" aria-label="Show password" aria-pressed="false"
        class="group/eye absolute right-1 top-1/2 grid size-8 -translate-y-1/2 place-items-center rounded-md text-ink-soft hover:bg-ice hover:text-ink focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30">
    <x-icon.eye class="size-5 group-aria-pressed/eye:hidden" /><x-icon.eye off class="hidden size-5 group-aria-pressed/eye:block" />
</button>
