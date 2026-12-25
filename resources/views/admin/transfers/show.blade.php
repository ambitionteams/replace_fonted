@extends('layouts.admin', ['title' => 'Transfer #'.$transfer->id])

@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $canEdit = auth()->user()->hasPermission('clients.edit');
@endphp

@section('admin')
<x-ui.page-header icon="arrow-right-left" tone="violet" :title="'Transfer #'.$transfer->id" :breadcrumb="[['Transfers', route('admin.transfers')], ['#'.$transfer->id]]"
    :description="$transfer->item_label">
    <div class="mt-2 flex flex-wrap items-center gap-2">
        <x-status :status="$transfer->displayStatus()" />
        @if ($transfer->needs_admin)<x-ui.badge variant="warning" dot>Currency change {{ $transfer->old_currency }} → {{ $transfer->new_currency }}</x-ui.badge>@endif
        @if ($transfer->ticket)<x-ui.badge variant="outline">Ticket #{{ $transfer->ticket->number }}</x-ui.badge>@endif
    </div>
    @if ($transfer->ticket && Route::has('admin.tickets.show'))
        <x-slot:actions><x-ui.button variant="outline" icon="life-buoy" :href="route('admin.tickets.show', $transfer->ticket)">Open ticket</x-ui.button></x-slot:actions>
    @endif
</x-ui.page-header>

<div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
    <x-ui.card as="section" title="Details" :padding="false">
        <dl class="divide-y divide-line-sky text-sm">
            @foreach (array_filter([
                'Item' => (\App\Models\ServiceTransfer::TYPES[$transfer->item_type] ?? $transfer->item_type).' #'.$transfer->item_id.' · '.$transfer->item_label,
                'From' => ($transfer->fromUser?->name ? $transfer->fromUser->name.' · ' : '').$transfer->from_email,
                'To' => ($transfer->toUser?->name ? $transfer->toUser->name.' · ' : '').$transfer->to_email,
                'Requested' => $transfer->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i').' from IP '.($transfer->requested_ip ?? '—'),
                'Current renewal' => $transfer->old_recurring_amount !== null ? $pricing->format((float) $transfer->old_recurring_amount, $transfer->old_currency).' ('.$transfer->old_currency.')' : null,
                'New renewal' => $transfer->new_recurring_amount !== null ? $pricing->format((float) $transfer->new_recurring_amount, $transfer->new_currency).' ('.$transfer->new_currency.')' : null,
                'Note from client' => $transfer->note,
                'Decided' => $transfer->decided_at ? $transfer->decided_at->timezone('Asia/Kolkata')->format('j M Y, H:i').($transfer->decidedBy ? ' by '.$transfer->decidedBy->name : '') : null,
                'Staff note' => $transfer->admin_note,
            ]) as $label => $value)
                <div class="grid grid-cols-[9rem_minmax(0,1fr)] gap-3 px-6 py-2.5"><dt>{{ $label }}</dt><dd class="break-words font-semibold text-ink">{{ $value }}</dd></div>
            @endforeach
        </dl>
        <div class="flex flex-wrap gap-2 px-6 py-4">
            @if ($transfer->fromUser)<x-ui.button size="sm" variant="outline" icon="user-round" :href="route('admin.clients.show', $transfer->fromUser)">Sender</x-ui.button>@endif
            @if ($transfer->toUser)<x-ui.button size="sm" variant="outline" icon="user-round" :href="route('admin.clients.show', $transfer->toUser)">Recipient</x-ui.button>@endif
        </div>
    </x-ui.card>

    <div class="space-y-6">
        @if ($canEdit && $transfer->status === 'awaiting_admin')
            <x-ui.card as="section" title="Complete the transfer" description="The recipient accepted. Set the renewal price in their currency; the service moves and both clients are emailed.">
                <form method="POST" action="{{ route('admin.transfers.approve', $transfer) }}" class="grid gap-4" novalidate>
                    @csrf
                    <div class="grid grid-cols-[6.5rem_minmax(0,1fr)] gap-3">
                        <x-ui.field name="currency" id="t-currency" label="Currency" type="select" :options="collect($currencies)->mapWithKeys(fn ($c) => [$c => $c])->all()" :value="$currency" />
                        <x-ui.field name="amount" id="t-amount" label="Renewal amount" type="number" step="0.01" min="0" inputmode="decimal" :value="$suggested !== null ? number_format($suggested, 2, '.', '') : null" required
                            :hint="$suggested !== null ? 'Catalogue price in '.$currency.': '.$pricing->format($suggested, $currency).' per renewal.' : 'No catalogue price found: enter it by hand.'" />
                    </div>
                    <x-ui.field name="note" id="t-note" label="Note (optional)" maxlength="500" />
                    <x-ui.button variant="primary" icon="check" class="w-full">Complete transfer</x-ui.button>
                </form>
            </x-ui.card>
        @elseif ($transfer->needs_admin && $transfer->isOpen())
            <x-ui.alert variant="info" icon="hourglass" title="Waiting for the recipient">{{ $transfer->to_email }} must accept it first. Then you can set the price and complete it here.</x-ui.alert>
        @endif

        @if ($canEdit && $transfer->needs_admin && ($transfer->status === 'awaiting_admin' || $transfer->isOpen()))
            <x-ui.card as="section" title="Reject" description="Nothing moves. Both clients are emailed with your reason and the ticket is closed.">
                <form method="POST" action="{{ route('admin.transfers.reject', $transfer) }}" class="grid gap-4" novalidate>
                    @csrf
                    <x-ui.field name="reason" id="t-reason" label="Reason" bag="reject" required maxlength="500" />
                    <x-ui.button variant="destructive-outline" icon="x" class="w-fit">Reject transfer</x-ui.button>
                </form>
            </x-ui.card>
        @endif
    </div>
</div>
@endsection
