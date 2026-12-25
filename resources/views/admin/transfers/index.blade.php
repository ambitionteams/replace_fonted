@extends('layouts.admin', ['title' => 'Transfers'])

@section('admin')
<x-ui.page-header title="Service & domain transfers" icon="arrow-right-left" description="Every transfer between client accounts: who sent what to whom, when, from which IP, and what happened. Kept for good, never deleted." />

<div class="mb-5 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
    @foreach (['awaiting_admin' => ['Needs staff', 'user-cog', 'var(--color-cobalt)'], 'pending' => ['Waiting', 'hourglass', 'var(--color-amber-strong)'], 'accepted' => ['Accepted', 'circle-check', 'var(--color-emerald-strong)'], 'declined' => ['Declined', 'circle-x', 'var(--color-rose)'], 'cancelled' => ['Cancelled', 'ban', 'var(--color-violet)'], 'expired' => ['Expired', 'clock', 'var(--color-cyan)']] as $key => [$label, $icon, $tone])
        <a href="{{ route('admin.transfers', ['status' => $status === $key ? null : $key, 'q' => $q ?: null]) }}" @class(['tile flex items-center gap-3 p-4', 'ring-2 ring-cobalt' => $status === $key]) style="--tile: {{ $tone }}" @if ($status === $key) aria-current="true" @endif>
            <span class="tile-chip"><x-lucide :name="$icon" class="size-5" /></span>
            <span><span class="block price font-display text-2xl font-bold text-ink">{{ $counts[$key] ?? 0 }}</span><span class="text-sm">{{ $label }}</span></span>
        </a>
    @endforeach
</div>

<form method="GET" class="mb-4 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
    <div class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-0 flex-1 basis-56 gap-1.5 sm:max-w-md">
            <x-ui.label for="t-q">Email, domain or service</x-ui.label>
            <x-ui.input id="t-q" name="q" icon="search" :value="$q" placeholder="client@example.com, example.com" />
        </div>
        <x-ui.button variant="outline" icon="list-filter">Search</x-ui.button>
        @if (filled($q) || $status)<x-ui.button variant="ghost" :href="route('admin.transfers')">Reset</x-ui.button>@endif
    </div>
</form>

<x-ui.table label="Transfers" :empty="$transfers->isEmpty()" empty-title="No transfers found" empty-icon="arrow-right-left">
    <x-slot:head><th scope="col">Requested</th><th scope="col">Item</th><th scope="col">From</th><th scope="col">To</th><th scope="col">Status</th><th scope="col">Decided</th><th scope="col">IP</th></x-slot:head>
    @foreach ($transfers as $t)
        <tr>
            <td class="whitespace-nowrap">{{ $t->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</td>
            <td class="min-w-48"><a href="{{ route('admin.transfers.show', $t) }}" class="block font-semibold text-cobalt hover:underline">{{ $t->item_label }}</a>@if ($t->needs_admin)<span class="block text-xs font-semibold text-amber-strong">{{ $t->old_currency }} → {{ $t->new_currency }} · staff completes</span>@endif<span class="text-xs">{{ \App\Models\ServiceTransfer::TYPES[$t->item_type] ?? $t->item_type }} #{{ $t->item_id }}</span>@if ($t->note)<span class="block text-xs italic">“{{ $t->note }}”</span>@endif</td>
            <td class="min-w-44">
                @if ($t->fromUser)<a href="{{ route('admin.clients.show', $t->fromUser) }}" class="font-semibold text-cobalt hover:underline">{{ $t->fromUser->name }}</a>@endif
                <span class="block break-all text-xs">{{ $t->from_email }}</span>
            </td>
            <td class="min-w-44">
                @if ($t->toUser)<a href="{{ route('admin.clients.show', $t->toUser) }}" class="font-semibold text-cobalt hover:underline">{{ $t->toUser->name }}</a>@endif
                <span class="block break-all text-xs">{{ $t->to_email }}</span>
            </td>
            <td><x-status :status="$t->displayStatus()" /></td>
            <td class="whitespace-nowrap">{{ $t->decided_at?->timezone('Asia/Kolkata')?->format('j M Y, H:i') ?? '—' }}@if ($t->decidedBy)<span class="block text-xs">by {{ $t->decidedBy->name }}</span>@endif</td>
            <td class="whitespace-nowrap font-mono text-xs">{{ $t->requested_ip ?? '—' }}@if ($t->decided_ip)<span class="block">{{ $t->decided_ip }}</span>@endif</td>
        </tr>
    @endforeach
</x-ui.table>
<div class="mt-4">{{ $transfers->links('admin.partials.pager') }}</div>
@endsection
