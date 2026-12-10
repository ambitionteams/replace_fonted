{{--
    Confirm dialog (shadcn/ui alert-dialog) for destructive or irreversible actions: posts a form when confirmed.
    Props: id, title, action (URL), method (POST | PUT | PATCH | DELETE | GET), confirm (button label), variant (destructive | primary),
    cancel (label). Slot = the message; extra form fields can go in the `fields` slot. Esc / Cancel keeps everything as is.
    <x-ui.button type="button" variant="destructive-outline" icon="trash-2" data-dialog-open="del-coupon-{{ $c->id }}">Delete</x-ui.button>
    <x-ui.dialog.confirm id="del-coupon-{{ $c->id }}" title="Delete this coupon?" :action="route('admin.coupons.destroy', $c)" method="DELETE" confirm="Delete coupon">
        Clients can no longer use {{ $c->code }}. Orders that used it keep their discount.
    </x-ui.dialog.confirm>
--}}
@props(['id', 'title', 'action', 'method' => 'POST', 'confirm' => 'Confirm', 'cancel' => 'Cancel', 'variant' => 'destructive', 'icon' => null])
@php $icon ??= $variant === 'destructive' ? 'triangle-alert' : 'circle-help'; @endphp
<dialog id="{{ $id }}" data-dialog data-size="sm" role="alertdialog" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-desc" {{ $attributes->class('ui-dialog') }}>
    <form method="{{ strtoupper($method) === 'GET' ? 'GET' : 'POST' }}" action="{{ $action }}">
        @unless (strtoupper($method) === 'GET')
            @csrf
            @if (strtoupper($method) !== 'POST') @method($method) @endif
        @endunless
        {{ $fields ?? '' }}
        <div class="flex items-start gap-4 p-6">
            <span @class(['grid size-10 shrink-0 place-items-center rounded-full', 'bg-danger-tint text-danger' => $variant === 'destructive', 'bg-cobalt-tint text-cobalt' => $variant !== 'destructive'])><x-lucide :name="$icon" class="size-5" /></span>
            <div class="grid gap-1.5 pt-1">
                <h2 id="{{ $id }}-title" class="font-display text-lg font-semibold leading-tight text-ink">{{ $title }}</h2>
                <div id="{{ $id }}-desc" class="text-sm text-ink-soft">{{ $slot }}</div>
            </div>
        </div>
        <div class="flex flex-col-reverse gap-2 rounded-b-xl border-t border-line-sky bg-ice/50 px-6 py-4 sm:flex-row sm:justify-end">
            <x-ui.button type="button" variant="outline" data-dialog-close autofocus>{{ $cancel }}</x-ui.button>
            <x-ui.button type="submit" :variant="$variant === 'destructive' ? 'destructive' : 'primary'">{{ $confirm }}</x-ui.button>
        </div>
    </form>
</dialog>
