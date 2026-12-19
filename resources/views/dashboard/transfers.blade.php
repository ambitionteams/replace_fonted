@extends('layouts.client', ['title' => 'Transfers'])

@section('client')
<x-ui.page-header title="Transfers" icon="arrow-right-left" :description="'Move a service or domain from your account to another '.config('ambition.brand').' account.'" />

<x-ui.alert variant="info" icon="info" class="mb-6" :title="config('ambition.brand').' to '.config('ambition.brand').' account transfer'">
    This moves a service or domain into another client account here at {{ config('ambition.brand') }}. It does not move a domain to another company or registrar. To move a domain away from us, request its EPP code from the domain page.
</x-ui.alert>

@if ($incoming->isNotEmpty())
    <section aria-labelledby="h-incoming" class="mb-6">
        <h2 id="h-incoming" class="mb-3 flex items-center gap-2 font-display text-lg font-semibold text-ink"><x-lucide name="inbox" class="size-5 text-emerald" />Waiting for you to accept</h2>
        <ul class="grid gap-3">
            @foreach ($incoming as $t)
                <li class="tile flex flex-col gap-4 p-5 md:flex-row md:items-center" style="--tile: var(--color-emerald-strong)">
                    <span class="tile-chip"><x-lucide :name="$t->item_type === 'domain' ? 'globe' : 'server'" class="size-5" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-ink">{{ $t->item_label }}</p>
                        <p class="text-sm">From <strong class="text-ink-strong">{{ $t->from_email }}</strong> · expires {{ $t->expires_at->format('j M Y') }}</p>
                        @if ($t->note)<p class="mt-1 text-sm italic">“{{ $t->note }}”</p>@endif
                        <p class="mt-1 text-sm">After you accept, the next renewal invoices for it come to you.@if ($t->needs_admin) It is billed in {{ $t->old_currency }}, so our team then sets the {{ $t->new_currency }} renewal price and completes it.@endif</p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <form method="POST" action="{{ route('dashboard.transfers.decline', $t) }}">@csrf<x-ui.button variant="outline" icon="x">Decline</x-ui.button></form>
                        <form method="POST" action="{{ route('dashboard.transfers.accept', $t) }}">@csrf<x-ui.button variant="primary" icon="check">Accept</x-ui.button></form>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif

@foreach ($awaiting as $t)
    <x-ui.alert variant="info" icon="hourglass" class="mb-4" :title="'Accepted: '.$t->item_label">
        You accepted this from {{ $t->from_email }}. Our team is setting the {{ $t->new_currency }} renewal price and will complete the move; we will email you.
    </x-ui.alert>
@endforeach

<div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <div class="min-w-0 space-y-6">
        @if ($confirm)
            <x-ui.card as="section" id="confirm" aria-labelledby="h-confirm" class="scroll-mt-24">
                <x-ui.card.header border>
                    <x-ui.card.title id="h-confirm" class="flex items-center gap-3"><span class="tile-chip" style="--tile: var(--color-violet)"><x-lucide name="mail-check" class="size-5" /></span>Enter the code we emailed to {{ $confirm['email'] }}</x-ui.card.title>
                    <x-ui.card.description>We sent a 6-digit code to the registered email {{ $confirm['email'] }}. Ask them for it: when you enter it, the transfer is done. It works for {{ \App\Services\Auth\OneTimeCode::TTL_MINUTES }} minutes.</x-ui.card.description>
                </x-ui.card.header>
                <x-ui.card.content class="space-y-5 pt-6">
                    <dl class="grid gap-3 rounded-xl border border-line-sky bg-ice/60 p-4 text-sm sm:grid-cols-2">
                        <div><dt class="font-semibold text-ink">Transfer</dt><dd>{{ $confirm['label'] }}</dd></div>
                        <div><dt class="font-semibold text-ink">To account</dt><dd>{{ $confirm['email'] }}</dd></div>
                    </dl>
                    <form method="POST" action="{{ route('dashboard.transfers.confirm') }}" class="flex flex-wrap items-end gap-3" novalidate>
                        @csrf
                        <x-ui.field class="w-48" name="code" label="6-digit code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus input-class="price text-center text-lg tracking-[0.35em]" />
                        <x-ui.button variant="primary" icon="check">Complete transfer</x-ui.button>
                    </form>
                    <div class="flex flex-wrap gap-4 text-sm">
                        <form method="POST" action="{{ route('dashboard.transfers.resend') }}">@csrf
                            <button class="font-semibold text-cobalt hover:underline disabled:cursor-not-allowed disabled:text-ink-soft disabled:no-underline" @disabled($wait > 0)>{{ $wait > 0 ? "Send a new code in {$wait}s" : 'Send a new code' }}</button>
                        </form>
                        <form method="POST" action="{{ route('dashboard.transfers.discard') }}">@csrf<button class="font-semibold text-ink-soft hover:text-danger hover:underline">Cancel this request</button></form>
                    </div>
                </x-ui.card.content>
            </x-ui.card>
        @endif

        @if ($needsAdmin)
            <section id="needs-admin" class="tile tile-wash scroll-mt-24 p-5" style="--tile: var(--color-amber-strong)" aria-labelledby="h-needs-admin">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                    <span class="tile-chip"><x-lucide name="arrow-left-right" class="size-5" /></span>
                    <div class="min-w-0 flex-1">
                        <h2 id="h-needs-admin" class="font-display text-lg font-semibold text-ink">This transfer needs our team</h2>
                        <p class="mt-1 text-sm"><strong class="text-ink-strong">{{ $needsAdmin['label'] }}</strong> is billed in <strong class="text-ink-strong">{{ $needsAdmin['from'] }}</strong>, but {{ $needsAdmin['email'] }} is billed in <strong class="text-ink-strong">{{ $needsAdmin['to'] }}</strong>. Transfers between currencies are done by our team: send it as a request, the other person confirms it with the code we email them, then our team sets the {{ $needsAdmin['to'] }} renewal price and completes it. A billing ticket is opened for you.</p>
                        <form method="POST" action="{{ route('dashboard.transfers.store') }}" class="mt-4 flex flex-wrap gap-2">
                            @csrf
                            @foreach ($needsAdmin['items'] ?? [$needsAdmin['item'] ?? ''] as $key)<input type="hidden" name="items[]" value="{{ $key }}">@endforeach
                            <input type="hidden" name="email" value="{{ $needsAdmin['email'] }}">
                            <input type="hidden" name="note" value="{{ $needsAdmin['note'] }}">
                            <input type="hidden" name="admin_review" value="1">
                            <x-ui.button variant="primary" icon="send">Send request to our team</x-ui.button>
                            <x-ui.button variant="outline" :href="route('dashboard.transfers')">Cancel</x-ui.button>
                        </form>
                    </div>
                </div>
            </section>
        @endif

        <form method="POST" action="{{ route('dashboard.transfers.store') }}" novalidate>
            @csrf
            <x-ui.card as="section" aria-labelledby="h-new">
                <x-ui.card.header border>
                    <x-ui.card.title id="h-new" class="flex items-center gap-3"><span class="tile-chip" style="--tile: var(--color-cobalt)"><x-lucide name="send" class="size-5" /></span>Send services or domains</x-ui.card.title>
                    <x-ui.card.description>Enter the email the other person uses to log in to {{ config('ambition.brand') }}. We email them a 6-digit code; you enter it here to complete the transfer.</x-ui.card.description>
                </x-ui.card.header>
                <x-ui.card.content class="space-y-5 pt-6">
                    @if ($items->isEmpty())
                        <x-ui.empty-state icon="package" title="Nothing to transfer yet" description="Only active services and domains can be transferred." />
                    @else
                        @php $ticked = (array) old('items', []); @endphp
                        <fieldset class="grid gap-2" data-transfer-items>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <legend class="text-sm font-semibold text-ink">What to transfer <span class="text-danger" aria-hidden="true">*</span></legend>
                                @if ($items->count() > 1)
                                    <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-semibold text-cobalt"><input type="checkbox" class="ui-checkbox" data-select-all="transfer-item">Select all ({{ $items->count() }})</label>
                                @endif
                            </div>
                            <p class="text-sm">Tick one or more. They all go to the same account with one code.</p>
                            <ul class="max-h-80 divide-y divide-line-sky overflow-y-auto rounded-lg border border-line-sky">
                                @foreach ($items as $key => $name)
                                    <li><label class="flex cursor-pointer items-center gap-3 px-4 py-2.5 text-sm hover:bg-ice">
                                        <input type="checkbox" name="items[]" value="{{ $key }}" class="ui-checkbox transfer-item" @checked(in_array($key, $ticked, true))>
                                        <x-lucide :name="str_starts_with($key, 'domain:') ? 'globe' : 'server'" class="size-4 shrink-0 text-cobalt" />
                                        <span class="min-w-0 break-words text-ink">{{ $name }}</span>
                                    </label></li>
                                @endforeach
                            </ul>
                            <p class="text-sm" data-transfer-count aria-live="polite"></p>
                            @foreach (array_merge($errors->get('item'), $errors->get('items'), $errors->get('items.*') ? collect($errors->get('items.*'))->flatten()->all() : []) as $message)
                                <p class="text-sm font-medium text-danger">{{ $message }}</p>
                            @endforeach
                        </fieldset>
                        <div class="grid gap-2">
                            <x-ui.field name="email" label="Their registered email" type="email" autocomplete="off" placeholder="name@example.com" required :hint="'They must already have a '.config('ambition.brand').' account with this email.'" data-transfer-lookup="transfer-lookup" :data-lookup-url="route('dashboard.transfers.lookup')" />
                            <p id="transfer-lookup" class="text-sm font-medium" role="status" aria-live="polite" hidden></p>
                        </div>
                        <x-ui.field name="note" label="Note for them (optional)" type="textarea" rows="2" maxlength="500" />
                    @endif
                </x-ui.card.content>
                @if ($items->isNotEmpty())
                    <x-ui.card.footer class="justify-end"><x-ui.button variant="primary" icon="mail" data-transfer-submit>Email them a code</x-ui.button></x-ui.card.footer>
                @endif
            </x-ui.card>
        </form>

        @if ($outgoing->isNotEmpty())
            <x-ui.card as="section" aria-labelledby="h-out" :padding="false">
                <x-ui.card.header border><x-ui.card.title id="h-out">Sent, waiting for the other person</x-ui.card.title></x-ui.card.header>
                <x-ui.table flush label="Sent transfers">
                    <x-slot:head><th>Item</th><th>To</th><th>Status</th><th>Expires</th><th class="num"><span class="sr-only">Action</span></th></x-slot:head>
                    @foreach ($outgoing as $t)
                        <tr>
                            <td class="font-medium text-ink">{{ $t->item_label }}@if ($t->needs_admin)<span class="block text-xs">{{ $t->old_currency }} → {{ $t->new_currency }}, completed by our team</span>@endif</td>
                            <td>{{ $t->to_email }}</td>
                            <td><x-status :status="$t->displayStatus()" /></td>
                            <td>{{ $t->status === 'pending' ? $t->expires_at->format('j M Y') : '—' }}</td>
                            <td class="num">@if ($t->isOpen())<form method="POST" action="{{ route('dashboard.transfers.cancel', $t) }}">@csrf<x-ui.button size="sm" variant="outline" icon="x">Cancel</x-ui.button></form>@endif</td>
                        </tr>
                    @endforeach
                </x-ui.table>
            </x-ui.card>
        @endif

        <x-ui.card as="section" aria-labelledby="h-history" :padding="false">
            <x-ui.card.header border><x-ui.card.title id="h-history">Transfer history</x-ui.card.title></x-ui.card.header>
            <x-ui.table flush label="Transfer history" :empty="$history->isEmpty()" empty-title="No transfers yet" empty-icon="arrow-right-left">
                <x-slot:head><th>Date</th><th>Item</th><th>From</th><th>To</th><th>Status</th></x-slot:head>
                @foreach ($history as $t)
                    <tr>
                        <td class="whitespace-nowrap">{{ ($t->decided_at ?? $t->created_at)->format('j M Y') }}</td>
                        <td class="font-medium text-ink">{{ $t->item_label }}</td>
                        <td>{{ $t->from_email }}</td>
                        <td>{{ $t->to_email }}</td>
                        <td><x-status :status="$t->displayStatus()" /></td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>
    </div>

    <aside class="space-y-4" aria-label="How transfers work">
        @foreach ([
            ['user-check', 'Registered email only', 'The service or domain can only go to an account that already exists with '.config('ambition.brand').'. Not to another company or registrar.', 'var(--color-cobalt)'],
            ['mail-check', 'Code to their email', 'We email a 6-digit code to the other account\'s registered email. Nothing is sent to anyone without it.', 'var(--color-violet)'],
            ['check-check', 'Done when you enter it', 'Enter the code they give you and the service or domain moves to their account at once.', 'var(--color-emerald-strong)'],
            ['receipt-indian-rupee', 'Invoices', 'Invoices already issued stay with you. Pay any unpaid invoice before you transfer.', 'var(--color-amber-strong)'],
        ] as [$icon, $title, $text, $tone])
            <div class="tile flex gap-3 p-4" style="--tile: {{ $tone }}">
                <span class="tile-chip"><x-lucide :name="$icon" class="size-5" /></span>
                <div><p class="font-semibold text-ink">{{ $title }}</p><p class="mt-0.5 text-sm">{{ $text }}</p></div>
            </div>
        @endforeach
    </aside>
</div>
@push('scripts')
<script>
(() => {
    const box = document.querySelector('[data-transfer-items]');
    if (!box) return;
    const items = [...box.querySelectorAll('.transfer-item')];
    const all = box.querySelector('[data-select-all]');
    const count = box.querySelector('[data-transfer-count]');
    const update = () => {
        const n = items.filter((i) => i.checked).length;
        count.textContent = n ? n + (n === 1 ? ' item' : ' items') + ' selected.' : '';
        if (all) { all.checked = n === items.length; all.indeterminate = n > 0 && n < items.length; }
    };
    all?.addEventListener('change', () => { items.forEach((i) => { i.checked = all.checked; }); update(); });
    items.forEach((i) => i.addEventListener('change', update));
    update();
})();
</script>
@endpush
@endsection
