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
                        @php
                            $groups = [
                                'service' => ['Hosting and services', 'server', $items->filter(fn ($n, $k) => str_starts_with($k, 'service:'))],
                                'domain' => ['Domains', 'globe', $items->filter(fn ($n, $k) => str_starts_with($k, 'domain:'))->map(fn ($n) => \Illuminate\Support\Str::after($n, 'Domain — '))],
                            ];
                        @endphp
                        {{-- Built for long lists (owner 2026-12-19): search, filter by type or "Selected", select what is shown, grouped, scrolls inside. --}}
                        <fieldset class="grid gap-3" data-transfer-items>
                            <legend class="text-sm font-semibold text-ink">What to transfer <span class="text-danger" aria-hidden="true">*</span></legend>
                            <p class="-mt-1 text-sm">Tick one or more. They all go to the same account with one code.</p>

                            <div class="overflow-hidden rounded-lg border border-line-sky">
                                <div class="grid gap-3 border-b border-line-sky bg-ice/70 p-3">
                                    <div class="relative">
                                        <x-lucide name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-soft" />
                                        <input type="search" data-transfer-search placeholder="Search by domain or plan name" aria-label="Search services and domains"
                                               class="h-10 w-full rounded-[var(--radius-control)] border border-line-strong bg-paper pl-9 pr-3 text-sm text-ink focus:border-cobalt focus:outline-none focus:ring-2 focus:ring-cobalt/20">
                                    </div>
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="inline-flex flex-wrap gap-1 rounded-lg bg-paper p-1 ring-1 ring-inset ring-line-sky" role="group" aria-label="Show">
                                            @foreach (['all' => ['All', $items->count()], 'service' => ['Hosting', $groups['service'][2]->count()], 'domain' => ['Domains', $groups['domain'][2]->count()], 'selected' => ['Selected', null]] as $value => [$text, $n])
                                                <button type="button" data-transfer-filter="{{ $value }}" aria-pressed="{{ $value === 'all' ? 'true' : 'false' }}"
                                                        class="rounded-md px-3 py-1.5 text-sm font-semibold text-ink-soft hover:text-ink aria-pressed:bg-cobalt aria-pressed:text-white">
                                                    {{ $text }} <span class="font-normal" @if ($value === 'selected') data-transfer-selected-n @endif>({{ $n ?? 0 }})</span>
                                                </button>
                                            @endforeach
                                        </div>
                                        <div class="flex items-center gap-3 text-sm">
                                            <label class="inline-flex cursor-pointer items-center gap-2 font-semibold text-cobalt"><input type="checkbox" class="ui-checkbox" data-transfer-all><span data-transfer-all-label>Select all shown</span></label>
                                            <button type="button" data-transfer-clear class="font-semibold text-ink-soft hover:text-danger hover:underline">Clear</button>
                                        </div>
                                    </div>
                                </div>

                                <div class="max-h-[26rem] overflow-y-auto" data-transfer-list>
                                    @foreach ($groups as $type => [$heading, $icon, $list])
                                        @continue($list->isEmpty())
                                        <section data-transfer-group="{{ $type }}">
                                            <h3 class="sticky top-0 z-10 flex items-center gap-2 border-b border-line-sky bg-paper/95 px-4 py-2 text-xs font-semibold text-ink-strong backdrop-blur">
                                                <x-lucide :name="$icon" class="size-4 text-cobalt" />{{ $heading }} <span class="font-normal text-ink-soft">({{ $list->count() }})</span>
                                            </h3>
                                            <ul class="divide-y divide-line-sky">
                                                @foreach ($list as $key => $name)
                                                    <li data-transfer-row data-type="{{ $type }}" data-name="{{ strtolower($name) }}">
                                                        <label class="flex cursor-pointer items-center gap-3 px-4 py-2 text-sm hover:bg-ice has-[:checked]:bg-cobalt-tint">
                                                            <input type="checkbox" name="items[]" value="{{ $key }}" class="ui-checkbox transfer-item" @checked(in_array($key, $ticked, true))>
                                                            <span class="min-w-0 flex-1 truncate text-ink" title="{{ $name }}">{{ $name }}</span>
                                                        </label>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </section>
                                    @endforeach
                                    <p class="px-4 py-6 text-center text-sm" data-transfer-empty hidden>Nothing matches. Clear the search or pick another filter.</p>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line-sky bg-ice/70 px-4 py-2.5 text-sm">
                                    <span aria-live="polite"><strong class="text-ink" data-transfer-count>0</strong> of {{ $items->count() }} selected</span>
                                    <span data-transfer-shown></span>
                                </div>
                            </div>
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

        <x-ui.card as="section" id="history" class="scroll-mt-24" aria-labelledby="h-history" :padding="false">
            <x-ui.card.header border><x-ui.card.title id="h-history">Transfer history</x-ui.card.title></x-ui.card.header>
            @if ($history->total() > 0 || $q !== '')
                <x-ui.list-search label="Search your transfers" placeholder="Domain, service or email" anchor="history" :count="$history->total()" class="px-5 pt-4" />
            @endif
            <x-ui.table flush label="Transfer history" :empty="$history->isEmpty()" :empty-title="$q !== '' ? 'No transfer matches' : 'No transfers yet'" empty-icon="arrow-right-left">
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
            <x-ui.pagination :paginator="$history" class="px-5 pb-5" />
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
    const rows = [...box.querySelectorAll('[data-transfer-row]')];
    const boxOf = (row) => row.querySelector('.transfer-item');
    const search = box.querySelector('[data-transfer-search]');
    const filters = [...box.querySelectorAll('[data-transfer-filter]')];
    const all = box.querySelector('[data-transfer-all]');
    let filter = 'all';

    const shown = () => rows.filter((r) => !r.hidden);
    const update = () => {
        const q = (search.value || '').trim().toLowerCase();
        rows.forEach((r) => {
            const okType = filter === 'all' || (filter === 'selected' ? boxOf(r).checked : r.dataset.type === filter);
            r.hidden = !(okType && (!q || r.dataset.name.includes(q)));
        });
        box.querySelectorAll('[data-transfer-group]').forEach((g) => { g.hidden = !g.querySelector('[data-transfer-row]:not([hidden])'); });
        const visible = shown();
        const picked = rows.filter((r) => boxOf(r).checked).length;
        const pickedVisible = visible.filter((r) => boxOf(r).checked).length;
        box.querySelector('[data-transfer-empty]').hidden = visible.length > 0;
        box.querySelector('[data-transfer-count]').textContent = picked;
        box.querySelector('[data-transfer-selected-n]').textContent = '(' + picked + ')';
        box.querySelector('[data-transfer-shown]').textContent = visible.length === rows.length ? '' : 'Showing ' + visible.length;
        all.checked = visible.length > 0 && pickedVisible === visible.length;
        all.indeterminate = pickedVisible > 0 && pickedVisible < visible.length;
        all.disabled = visible.length === 0;
        box.querySelector('[data-transfer-all-label]').textContent = 'Select all shown (' + visible.length + ')';
    };

    search.addEventListener('input', update);
    search.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    filters.forEach((b) => b.addEventListener('click', () => {
        filter = b.dataset.transferFilter;
        filters.forEach((x) => x.setAttribute('aria-pressed', x === b ? 'true' : 'false'));
        update();
    }));
    all.addEventListener('change', () => { shown().forEach((r) => { boxOf(r).checked = all.checked; }); update(); });
    box.querySelector('[data-transfer-clear]').addEventListener('click', () => { rows.forEach((r) => { boxOf(r).checked = false; }); update(); });
    rows.forEach((r) => boxOf(r).addEventListener('change', () => { if (filter !== 'selected') update(); else {
        // In "Selected" keep an unticked row until the filter changes, so it does not jump away under the pointer.
        const picked = rows.filter((x) => boxOf(x).checked).length;
        box.querySelector('[data-transfer-count]').textContent = picked;
        box.querySelector('[data-transfer-selected-n]').textContent = '(' + picked + ')';
    } }));
    update();
})();
</script>
@endpush
@endsection
